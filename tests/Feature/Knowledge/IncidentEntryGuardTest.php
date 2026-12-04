<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ChangeIncidentActions;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use App\Domain\Knowledge\Actions\IncidentEntryGuard;
use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use Illuminate\Database\Eloquent\Model;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\SecretFixtures;

/*
 * The secret guard on the texts of the rows of an incident (SEC-01; planning decision PD-1, R-21-08-2, R-21-08-3): the
 * texts are scanned like the article body. A Blocking finding refuses the save whatever the acknowledgment, an
 * Ambiguous one refuses it unless this one call acknowledges it, which marks the incident sensitive and writes one
 * `secret_acknowledged` row with rule keys only. Every secret-shaped value is assembled at runtime by SecretFixtures,
 * never written as a literal. Helpers carry the prefix `incidentEntryGuard`, because Pest loads every test file into
 * one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function incidentEntryGuardSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The stored hub row.
 */
function incidentEntryGuardHubRow(string $id): KnowledgeArticle
{
    return incidentEntryGuardSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * Every activity row of the hub, oldest first.
 *
 * @return list<Activity>
 */
function incidentEntryGuardActivity(string $id): array
{
    return incidentEntryGuardSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The activity rows of the hub with the given event.
 *
 * @return list<Activity>
 */
function incidentEntryGuardEvents(string $id, string $event): array
{
    return array_values(array_filter(
        incidentEntryGuardActivity($id),
        static fn (Activity $row): bool => $row->event === $event,
    ));
}

/**
 * The stored activity rows as one JSON text, to search for content that must never be logged.
 */
function incidentEntryGuardActivityJson(string $id): string
{
    return (string) json_encode(array_map(static fn (Activity $row): array => $row->getAttributes(), incidentEntryGuardActivity($id)));
}

/**
 * The number of rows of a model of the entry tables that belong to an incident.
 *
 * @param  class-string<Model>  $model
 */
function incidentEntryGuardCount(string $model, string $incidentId): int
{
    return incidentEntryGuardSystem(static fn (): int => $model::query()->where('incident_id', $incidentId)->count());
}

/**
 * The stored row of a model of the entry tables.
 *
 * @template T of \Illuminate\Database\Eloquent\Model
 *
 * @param  class-string<T>  $model
 * @return T
 */
function incidentEntryGuardRow(string $model, string $id): mixed
{
    return incidentEntryGuardSystem(static fn (): mixed => $model::query()->findOrFail($id));
}

/**
 * The exception the callback raises, or null when it raises none.
 */
function incidentEntryGuardRefusal(Closure $callback): ?IncidentEntryGuardRefused
{
    try {
        $callback();
    } catch (IncidentEntryGuardRefused $e) {
        return $e;
    }

    return null;
}

/**
 * Whether none of the needles of the secret appears in the text.
 *
 * @param  list<string>  $needles
 */
function incidentEntryGuardFree(string $text, array $needles): bool
{
    foreach ($needles as $needle) {
        if (str_contains($text, $needle)) {
            return false;
        }
    }

    return true;
}

/**
 * A short multi-line text with the secret on its second line.
 */
function incidentEntryGuardText(string $secret): string
{
    return "Example note about the incident\n".$secret."\nExample closing line";
}

/**
 * A cause row written straight into the table as the system, whatever its text holds.
 */
function incidentEntryGuardStoredCause(string $incidentId, string $text): IncidentCause
{
    return incidentEntryGuardSystem(static function () use ($incidentId, $text): IncidentCause {
        $row = new IncidentCause;
        $row->forceFill(['incident_id' => $incidentId, 'state' => CauseState::Hypothesis->value, 'text' => $text])->save();

        return $row;
    });
}

/**
 * A follow-up row written straight into the table as the system, whatever its title and details hold.
 */
function incidentEntryGuardStoredFollowUp(string $incidentId, string $title, ?string $details): IncidentFollowUp
{
    return incidentEntryGuardSystem(static function () use ($incidentId, $title, $details): IncidentFollowUp {
        $row = new IncidentFollowUp;
        $row->forceFill(['incident_id' => $incidentId, 'title' => $title, 'details' => $details, 'status' => 'open'])->save();

        return $row;
    });
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->causes = app(ChangeIncidentCauses::class);
    $this->timeline = app(ChangeIncidentTimeline::class);
    $this->actions = app(ChangeIncidentActions::class);
    $this->followUps = app(ChangeIncidentFollowUps::class);
    $this->hub = KnowledgeFixtures::incident(['title' => 'Entry guard probe title zq7']);
});

it('refuses a cause text with a Blocking secret of any shape even when acknowledged, and leaks no part of it', function (): void {
    $secrets = [
        'private key' => SecretFixtures::pemPrivateKey(),
        'aws access key' => SecretFixtures::awsAccessKey(),
        'stripe live secret' => SecretFixtures::stripeLiveSecret(),
        'github token' => SecretFixtures::githubToken(),
        'url with credentials' => SecretFixtures::urlWithCredentials(),
        'jwt' => SecretFixtures::jwt(),
    ];
    $existing = $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example stored cause');

    foreach ($secrets as $name => $secret) {
        $needles = SecretFixtures::needles($secret);

        foreach ([false, true] as $acknowledge) {
            $added = incidentEntryGuardRefusal(fn () => $this->causes->add($this->admin, $this->hub, 'hypothesis', incidentEntryGuardText($secret), $acknowledge));
            $changed = incidentEntryGuardRefusal(fn () => $this->causes->update($this->admin, $this->hub, $existing->id, 'confirmed', incidentEntryGuardText($secret), $acknowledge));

            foreach ([$added, $changed] as $refusal) {
                expect($refusal instanceof IncidentEntryGuardRefused)->toBeTrue($name)
                    ->and($refusal->isAcknowledgeable())->toBeFalse($name)
                    ->and(array_keys($refusal->findings))->toBe(['text'], $name)
                    ->and($refusal->textHash)->toBe(IncidentEntryGuard::hash(['text' => incidentEntryGuardText($secret)]), $name)
                    ->and(incidentEntryGuardFree($refusal->getMessage().print_r($refusal->findings, true).serialize($refusal->findings), $needles))->toBeTrue($name);
            }
        }

        expect(incidentEntryGuardFree(incidentEntryGuardActivityJson($this->hub->id), $needles))->toBeTrue($name);
    }

    $stored = incidentEntryGuardRow(IncidentCause::class, $existing->id);

    expect(incidentEntryGuardCount(IncidentCause::class, $this->hub->id))->toBe(1)
        ->and($stored->text)->toBe('Example stored cause')
        ->and($stored->state)->toBe(CauseState::Hypothesis)
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeFalse()
        ->and(incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged'))->toBe([]);
});

it('refuses an ambiguous timeline text without the acknowledgment and names the field', function (): void {
    $secret = SecretFixtures::passwordAssignment();
    $text = incidentEntryGuardText($secret);

    $refusal = incidentEntryGuardRefusal(fn () => $this->timeline->add($this->admin, $this->hub, '2026-11-27 13:05', $text));

    expect($refusal)->toBeInstanceOf(IncidentEntryGuardRefused::class)
        ->and($refusal->isAcknowledgeable())->toBeTrue()
        ->and(array_keys($refusal->findings))->toBe(['text'])
        ->and($refusal->findings['text'][0]->rule->value)->toBe('password_assignment')
        ->and($refusal->findings['text'][0]->line)->toBe(2)
        ->and(incidentEntryGuardFree($refusal->getMessage().print_r($refusal->findings, true), SecretFixtures::needles($secret)))->toBeTrue()
        ->and(incidentEntryGuardCount(IncidentTimelineEntry::class, $this->hub->id))->toBe(0)
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeFalse()
        ->and(incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged'))->toBe([])
        ->and(incidentEntryGuardEvents($this->hub->id, 'incident_entry_added'))->toBe([]);
});

it('saves an acknowledged ambiguous timeline text, marks the incident sensitive and logs rule keys without text', function (): void {
    $secret = SecretFixtures::passwordAssignment();
    $text = incidentEntryGuardText($secret);

    $entry = $this->timeline->add($this->admin, $this->hub, '2026-11-27 13:05', $text, true);

    $acknowledged = incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged');
    $added = incidentEntryGuardEvents($this->hub->id, 'incident_entry_added');

    expect(incidentEntryGuardRow(IncidentTimelineEntry::class, $entry->id)->text)->toBe($text)
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeTrue()
        ->and($acknowledged)->toHaveCount(1)
        ->and($acknowledged[0]->causer_id)->toBe($this->admin->getKey())
        ->and(collect($acknowledged[0]->properties)->all())->toEqual(['rules' => ['password_assignment'], 'entry' => 'timeline', 'entry_id' => $entry->id])
        ->and($added)->toHaveCount(1)
        ->and(collect($added[0]->properties)->all())->toEqual(['entry' => 'timeline', 'entry_id' => $entry->id])
        ->and(incidentEntryGuardFree(incidentEntryGuardActivityJson($this->hub->id), SecretFixtures::needles($secret)))->toBeTrue()
        ->and(incidentEntryGuardActivityJson($this->hub->id))->not->toContain('closing line');
});

it('acknowledges an ambiguous text of every row type with its own entry key', function (): void {
    $secret = SecretFixtures::bodyWith(SecretFixtures::highEntropyString(), 2);

    $cause = $this->causes->add($this->admin, $this->hub, 'hypothesis', $secret, true);
    $action = $this->actions->add($this->admin, $this->hub, $secret, null, true);
    $followUp = $this->followUps->add($this->admin, $this->hub, 'Example title', $secret, null, 'open', true);

    $acknowledged = incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged');
    $properties = array_map(static fn (Activity $row): array => collect($row->properties)->all(), $acknowledged);

    expect($acknowledged)->toHaveCount(3)
        ->and($properties[0])->toEqual(['rules' => ['high_entropy_string'], 'entry' => 'cause', 'entry_id' => $cause->id])
        ->and($properties[1])->toEqual(['rules' => ['high_entropy_string'], 'entry' => 'action', 'entry_id' => $action->id])
        ->and($properties[2])->toEqual(['rules' => ['high_entropy_string'], 'entry' => 'follow_up', 'entry_id' => $followUp->id])
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeTrue()
        ->and(incidentEntryGuardFree(incidentEntryGuardActivityJson($this->hub->id), SecretFixtures::needles(SecretFixtures::highEntropyString())))->toBeTrue();
});

it('keys a follow-up finding under the field that holds it', function (): void {
    $blocking = SecretFixtures::stripeLiveSecret();
    $other = SecretFixtures::githubToken();

    $inDetails = incidentEntryGuardRefusal(fn () => $this->followUps->add($this->admin, $this->hub, 'Example title', incidentEntryGuardText($blocking), null, 'open', true));
    $inTitle = incidentEntryGuardRefusal(fn () => $this->followUps->add($this->admin, $this->hub, 'Example '.$blocking, 'Example clean details', null, 'open', true));
    $inBoth = incidentEntryGuardRefusal(fn () => $this->followUps->add($this->admin, $this->hub, 'Example '.$blocking, incidentEntryGuardText($other), null, 'open', true));

    expect($inDetails)->toBeInstanceOf(IncidentEntryGuardRefused::class)
        ->and(array_keys($inDetails->findings))->toBe(['details'])
        ->and($inDetails->isAcknowledgeable())->toBeFalse()
        ->and($inTitle)->toBeInstanceOf(IncidentEntryGuardRefused::class)
        ->and(array_keys($inTitle->findings))->toBe(['title'])
        ->and($inBoth)->toBeInstanceOf(IncidentEntryGuardRefused::class)
        ->and(array_keys($inBoth->findings))->toBe(['title', 'details'])
        ->and(incidentEntryGuardCount(IncidentFollowUp::class, $this->hub->id))->toBe(0);
});

it('refuses a text with a Blocking and an Ambiguous finding even when acknowledged', function (): void {
    $text = "Example intro\n".SecretFixtures::stripeLiveSecret()."\n".SecretFixtures::passwordAssignment();

    $refusal = incidentEntryGuardRefusal(fn () => $this->actions->add($this->admin, $this->hub, $text, null, true));

    expect($refusal)->toBeInstanceOf(IncidentEntryGuardRefused::class)
        ->and($refusal->isAcknowledgeable())->toBeFalse()
        ->and(incidentEntryGuardCount(IncidentAction::class, $this->hub->id))->toBe(0)
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeFalse()
        ->and(incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged'))->toBe([]);
});

it('ignores the acknowledgment when there is nothing to acknowledge', function (): void {
    $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example clean cause', true);
    $this->followUps->add($this->admin, $this->hub, 'Example clean title', 'Example clean details', null, 'open', true);

    expect(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeFalse()
        ->and(incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged'))->toBe([]);
});

it('does not scan a change of the state or the status alone, whatever the stored text holds', function (): void {
    $text = incidentEntryGuardText(SecretFixtures::passwordAssignment());
    $cause = incidentEntryGuardStoredCause($this->hub->id, $text);
    $followUp = incidentEntryGuardStoredFollowUp($this->hub->id, 'Example title', $text);

    $this->causes->update($this->admin, $this->hub, $cause->id, 'confirmed', $text);
    $this->followUps->update($this->admin, $this->hub, $followUp->id, 'Example title', $text, null, 'done');

    expect(incidentEntryGuardRow(IncidentCause::class, $cause->id)->state)->toBe(CauseState::Confirmed)
        ->and(incidentEntryGuardRow(IncidentCause::class, $cause->id)->text)->toBe($text)
        ->and(incidentEntryGuardRow(IncidentFollowUp::class, $followUp->id)->status->value)->toBe('done')
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeFalse()
        ->and(incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged'))->toBe([])
        ->and(incidentEntryGuardEvents($this->hub->id, 'incident_entry_changed'))->toHaveCount(2);
});

it('scans only the text field that changed on a follow-up', function (): void {
    $ambiguous = incidentEntryGuardText(SecretFixtures::passwordAssignment());
    $followUp = incidentEntryGuardStoredFollowUp($this->hub->id, 'Example title', $ambiguous);

    // The title changes, the details with the stored finding stay as they are: nothing to scan in them.
    $this->followUps->update($this->admin, $this->hub, $followUp->id, 'Example new title', $ambiguous, null, 'open');

    expect(incidentEntryGuardRow(IncidentFollowUp::class, $followUp->id)->title)->toBe('Example new title');

    // The details change to another text with a finding: refused, then acknowledged.
    $another = incidentEntryGuardText(SecretFixtures::quotedPasswordAssignment());

    $refusal = incidentEntryGuardRefusal(fn () => $this->followUps->update($this->admin, $this->hub, $followUp->id, 'Example new title', $another, null, 'open'));

    expect($refusal)->toBeInstanceOf(IncidentEntryGuardRefused::class)
        ->and($refusal->isAcknowledgeable())->toBeTrue()
        ->and(array_keys($refusal->findings))->toBe(['details'])
        ->and(incidentEntryGuardRow(IncidentFollowUp::class, $followUp->id)->details)->toBe($ambiguous)
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeFalse();

    $this->followUps->update($this->admin, $this->hub, $followUp->id, 'Example new title', $another, null, 'open', true);

    $acknowledged = incidentEntryGuardEvents($this->hub->id, 'secret_acknowledged');

    expect(incidentEntryGuardRow(IncidentFollowUp::class, $followUp->id)->details)->toBe($another)
        ->and(incidentEntryGuardHubRow($this->hub->id)->sensitive)->toBeTrue()
        ->and($acknowledged)->toHaveCount(1)
        ->and(collect($acknowledged[0]->properties)->all())->toEqual(['rules' => ['password_assignment'], 'entry' => 'follow_up', 'entry_id' => $followUp->id]);
});

it('computes a stable hash of the field values that changes with one character', function (): void {
    $fields = ['title' => 'Example title', 'details' => incidentEntryGuardText(SecretFixtures::passwordAssignment())];
    $changed = ['title' => 'Example title', 'details' => str_replace('Example closing', 'Example closinG', $fields['details'])];

    expect(IncidentEntryGuard::hash($fields))->toBe(IncidentEntryGuard::hash($fields))
        ->and(IncidentEntryGuard::hash($fields))->toMatch('/\A[0-9a-f]{64}\z/')
        ->and(IncidentEntryGuard::hash($changed))->not->toBe(IncidentEntryGuard::hash($fields))
        ->and(IncidentEntryGuard::hash(['title' => 'Example title', 'details' => null]))->not->toBe(IncidentEntryGuard::hash(['title' => 'Example title', 'details' => '']));
});

it('returns the sorted unique rule keys of an acknowledged check and nothing for clean fields', function (): void {
    $guard = app(IncidentEntryGuard::class);
    $text = "Example intro\n".SecretFixtures::passwordAssignment()."\n".SecretFixtures::highEntropyString()."\n".SecretFixtures::passwordAssignment();

    expect($guard->check(['text' => 'Example clean text', 'details' => null, 'other' => ''], false))->toBe([])
        ->and($guard->check(['text' => $text], true))->toBe(['high_entropy_string', 'password_assignment'])
        ->and(incidentEntryGuardRefusal(fn () => $guard->check(['text' => $text], false)))->toBeInstanceOf(IncidentEntryGuardRefused::class);
});

it('holds nothing on the refusal but the findings, the text hash and whether an acknowledgment is allowed', function (): void {
    $own = array_filter(
        (new ReflectionClass(IncidentEntryGuardRefused::class))->getProperties(),
        static fn (ReflectionProperty $property): bool => $property->getDeclaringClass()->getName() === IncidentEntryGuardRefused::class,
    );

    expect(array_values(array_map(static fn (ReflectionProperty $property): string => $property->getName(), $own)))->toBe(['findings', 'textHash', 'allowsAcknowledgment']);
});
