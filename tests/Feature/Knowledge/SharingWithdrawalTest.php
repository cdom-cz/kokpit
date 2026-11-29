<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\SaveOutcome;
use App\Domain\Knowledge\Actions\SharingWithdrawal;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewArticleVersion;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\SecretFixtures;

/*
 * The automatic withdrawal of sharing (SHARE-01, SEC-04, D-04, D-06, PD-23-14): a shared article that becomes sensitive
 * or loses or changes its client stops being shared in the same write, whichever writer does it, the Admin is told once
 * and why, and every save that changes neither keeps the sharing. There is no kind cause (PD-23-1). Every name is
 * fictional. Helpers carry the prefix `sharingWithdrawal`, because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read or change what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function sharingWithdrawalSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A client with a fictional name.
 */
function sharingWithdrawalClient(string $name = 'Example Client s.r.o.'): Client
{
    return sharingWithdrawalSystem(static fn (): Client => Client::factory()->create(['name' => $name]));
}

/**
 * The stored article row, archived ones included.
 */
function sharingWithdrawalRow(string $id): KnowledgeArticle
{
    return sharingWithdrawalSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * Every activity row of the article, oldest first.
 *
 * @return list<Activity>
 */
function sharingWithdrawalActivity(string $id): array
{
    return sharingWithdrawalSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The edit screen of an article.
 */
function sharingWithdrawalPage(KnowledgeArticle $article): Testable
{
    return Livewire::test(EditKnowledgeArticle::class, ['record' => $article->getRouteKey()]);
}

/**
 * The notifications waiting for the browser, as title, body and status, read once (the mailbox is flushed).
 *
 * @return list<array{title: string, body: string, status: string, persistent: bool}>
 */
function sharingWithdrawalNotifications(): array
{
    app(NotificationMailbox::class)->flush();

    $component = new Notifications;
    $component->mount();
    $component->pullNotifications();

    return array_values(array_map(
        static fn ($notification): array => [
            'title' => (string) $notification->getTitle(),
            'body' => (string) $notification->getBody(),
            'status' => (string) $notification->getStatus(),
            'persistent' => $notification->getDuration() === 'persistent',
        ],
        $component->notifications->all(),
    ));
}

/**
 * The notifications that are withdrawal warnings.
 *
 * @param  list<array{title: string, body: string, status: string, persistent: bool}>  $all
 * @return list<array{title: string, body: string, status: string, persistent: bool}>
 */
function sharingWithdrawalWarnings(array $all): array
{
    return array_values(array_filter($all, static fn (array $row): bool => $row['title'] === 'Sdílení článku bylo ukončeno'));
}

/**
 * The text a body is stored as: the normalised form, which is what the editor and the save path compare with.
 */
function sharingWithdrawalBody(string $text): string
{
    return app(MarkdownNormaliser::class)->normalise($text);
}

/**
 * A classification of the given client and project with no folder and no tag.
 */
function sharingWithdrawalClassification(?string $clientId, ?string $projectId = null): ArticleClassification
{
    return ArticleClassification::from(null, $clientId, $projectId, []);
}

/**
 * A project of a client, written without the Partner scope.
 */
function sharingWithdrawalProject(Client $client): Project
{
    return sharingWithdrawalSystem(static fn (): Project => Project::factory()->create(['client_id' => $client->getKey()]));
}

/**
 * Whether the article is readable through the scoped query for the signed-in account.
 */
function sharingWithdrawalVisible(string $id): bool
{
    return KnowledgeArticle::query()->whereKey($id)->exists();
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->save = app(SaveArticle::class);
    $this->client = sharingWithdrawalClient();
});

it('withdraws the sharing when a shared article is saved as sensitive, in the same write and without a database error', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title zq7', 'body_md' => 'Example probe body zq7']);
    $known = count(sharingWithdrawalActivity($article->getKey()));

    $result = $this->save->update($this->admin, $article, ArticleInput::from('Example probe title zq7', 'Example probe body zq7', true), 1, (int) $article->redaction_no);

    $row = sharingWithdrawalRow($article->getKey());
    $rows = array_slice(sharingWithdrawalActivity($article->getKey()), $known);
    $json = (string) json_encode(array_map(static fn (Activity $activity): array => $activity->getAttributes(), $rows));

    expect($result->outcome)->toBe(SaveOutcome::SensitivityChanged)
        ->and($result->withdrawn)->toBe(SharingWithdrawal::Sensitive)
        ->and($row->sensitive)->toBeTrue()
        ->and($row->client_visible)->toBeFalse()
        ->and($row->client_id)->toBe($this->client->getKey())
        ->and($row->version_no)->toBe(1)
        ->and($rows)->toHaveCount(1)
        ->and($json)->toContain('client_visible')
        ->and($json)->toContain('sensitive')
        ->and($json)->not->toContain('Example probe title zq7')
        ->and($json)->not->toContain('Example probe body zq7');
});

it('warns once on the edit screen with the sensitive reason when a shared article is saved as sensitive', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example shared article', 'body_md' => 'Example shared body']);

    sharingWithdrawalPage($article)
        ->fillForm(['sensitive' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    $all = sharingWithdrawalNotifications();
    $warnings = sharingWithdrawalWarnings($all);
    $row = sharingWithdrawalRow($article->getKey());

    expect($row->sensitive)->toBeTrue()
        ->and($row->client_visible)->toBeFalse()
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0]['status'])->toBe('warning')
        ->and($warnings[0]['persistent'])->toBeTrue()
        ->and($warnings[0]['body'])->toBe('Článek je označený jako citlivý, citlivý článek nejde sdílet s klientem.')
        ->and($warnings[0]['body'])->not->toContain($this->client->name)
        ->and($warnings[0]['body'])->not->toContain('Example shared article')
        ->and($all)->toHaveCount(2)
        ->and(array_map(static fn (array $notice): string => $notice['title'], $all))->toContain('Sdílení článku bylo ukončeno');
});

it('sends no withdrawal warning for a save that keeps the article shared', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example shared article', 'body_md' => 'Example shared body']);

    sharingWithdrawalPage($article)
        ->fillForm(['body' => 'Example changed shared body'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(sharingWithdrawalWarnings(sharingWithdrawalNotifications()))->toBe([])
        ->and(sharingWithdrawalRow($article->getKey())->client_visible)->toBeTrue();
});

it('withdraws the sharing when the client link of a shared article is removed, with the project link', function (): void {
    $project = sharingWithdrawalProject($this->client);
    $body = sharingWithdrawalBody('Example probe body');
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'body_md' => $body, 'project_id' => $project->getKey()]);

    $result = $this->save->update(
        $this->admin,
        $article,
        ArticleInput::from('Example probe title', $body, false, false, sharingWithdrawalClassification(null)),
        1,
        (int) $article->redaction_no,
    );

    $row = sharingWithdrawalRow($article->getKey());

    expect($result->outcome)->toBe(SaveOutcome::ClassificationChanged)
        ->and($result->withdrawn)->toBe(SharingWithdrawal::ClientChanged)
        ->and($row->client_id)->toBeNull()
        ->and($row->project_id)->toBeNull()
        ->and($row->client_visible)->toBeFalse()
        ->and($row->version_no)->toBe(1);
});

it('never carries the sharing over to another client, and the Partner of the new client does not see the article', function (): void {
    $other = sharingWithdrawalClient('Example Other s.r.o.');
    $body = sharingWithdrawalBody('Example probe body');
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'body_md' => $body]);

    $result = $this->save->update(
        $this->admin,
        $article,
        ArticleInput::from('Example probe title', $body, false, false, sharingWithdrawalClassification($other->getKey())),
        1,
        (int) $article->redaction_no,
    );

    $row = sharingWithdrawalRow($article->getKey());

    expect($result->withdrawn)->toBe(SharingWithdrawal::ClientChanged)
        ->and($row->client_id)->toBe($other->getKey())
        ->and($row->client_visible)->toBeFalse();

    $this->actingAs(Canary::partnerFor($other->getKey()));

    expect(sharingWithdrawalVisible($article->getKey()))->toBeFalse();
});

it('keeps a shared article shared when only the project, the folder or the tags change', function (): void {
    $project = sharingWithdrawalProject($this->client);
    $folder = KnowledgeFixtures::folder('Example folder');
    $body = sharingWithdrawalBody('Example probe body');
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'body_md' => $body]);

    $result = $this->save->update(
        $this->admin,
        $article,
        ArticleInput::from('Example probe title', $body, false, false, ArticleClassification::from($folder->getKey(), $this->client->getKey(), $project->getKey(), ['Example tag'])),
        1,
        (int) $article->redaction_no,
    );

    $row = sharingWithdrawalRow($article->getKey());

    expect($result->outcome)->toBe(SaveOutcome::ClassificationChanged)
        ->and($result->withdrawn)->toBeNull()
        ->and($row->client_visible)->toBeTrue()
        ->and($row->project_id)->toBe($project->getKey())
        ->and($row->folder_id)->toBe($folder->getKey());
});

it('keeps a shared article shared through a new body and shows the Partner the new body at once', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'body_md' => sharingWithdrawalBody('Example old body')]);

    $result = $this->save->update($this->admin, $article, ArticleInput::from('Example probe title', 'Example new body', false), 1, (int) $article->redaction_no);

    expect($result->outcome)->toBe(SaveOutcome::Updated)
        ->and($result->withdrawn)->toBeNull()
        ->and(sharingWithdrawalRow($article->getKey())->client_visible)->toBeTrue();

    $this->actingAs(Canary::partnerFor($this->client->getKey()));

    $seen = KnowledgeArticle::query()->whereKey($article->getKey())->first();

    expect($seen)->not->toBeNull()
        ->and($seen->body_md)->toBe('Example new body');
});

it('withdraws the sharing when an acknowledged ambiguous finding marks a shared article sensitive', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'body_md' => sharingWithdrawalBody('Example plain body')]);
    $body = SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2);

    $result = $this->save->update($this->admin, $article, ArticleInput::from('Example probe title', $body, false), 1, (int) $article->redaction_no, true);

    $row = sharingWithdrawalRow($article->getKey());

    expect($result->outcome)->toBe(SaveOutcome::Updated)
        ->and($result->markedSensitive)->toBeTrue()
        ->and($result->withdrawn)->toBe(SharingWithdrawal::Sensitive)
        ->and($row->sensitive)->toBeTrue()
        ->and($row->client_visible)->toBeFalse()
        ->and($row->version_no)->toBe(2);
});

it('reports the sensitive reason when one save marks the article sensitive and removes its client', function (): void {
    $body = sharingWithdrawalBody('Example probe body');
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'body_md' => $body]);

    $result = $this->save->update(
        $this->admin,
        $article,
        ArticleInput::from('Example probe title', $body, true, false, sharingWithdrawalClassification(null)),
        1,
        (int) $article->redaction_no,
    );

    $row = sharingWithdrawalRow($article->getKey());

    expect($result->withdrawn)->toBe(SharingWithdrawal::Sensitive)
        ->and($row->sensitive)->toBeTrue()
        ->and($row->client_id)->toBeNull()
        ->and($row->client_visible)->toBeFalse();
});

it('reports no withdrawal for an article that was not shared or for a save that changes nothing', function (): void {
    $body = sharingWithdrawalBody('Example probe body');
    $unshared = KnowledgeFixtures::article(['title' => 'Example probe title', 'body_md' => $body, 'client_id' => $this->client->getKey()]);
    $shared = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'body_md' => $body]);

    $marked = $this->save->update($this->admin, $unshared, ArticleInput::from('Example probe title', $body, true), 1, (int) $unshared->redaction_no);
    $same = $this->save->update($this->admin, $shared, ArticleInput::from('Example probe title', $body, false), 1, (int) $shared->redaction_no);

    expect($marked->outcome)->toBe(SaveOutcome::SensitivityChanged)
        ->and($marked->withdrawn)->toBeNull()
        ->and($same->outcome)->toBe(SaveOutcome::Unchanged)
        ->and($same->withdrawn)->toBeNull()
        ->and(sharingWithdrawalRow($shared->getKey())->client_visible)->toBeTrue();
});

it('withdraws the sharing for a writer outside SaveArticle and keeps a row that is written shared', function (): void {
    $other = sharingWithdrawalClient('Example Other s.r.o.');
    $sensitive = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title']);
    $moved = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title']);
    $fresh = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title', 'sensitive' => false]);

    sharingWithdrawalSystem(static function () use ($sensitive, $moved, $other): void {
        KnowledgeArticle::query()->findOrFail($sensitive->getKey())->forceFill(['sensitive' => true])->save();
        KnowledgeArticle::query()->findOrFail($moved->getKey())->forceFill(['client_id' => $other->getKey()])->save();
    });

    expect(sharingWithdrawalRow($sensitive->getKey())->client_visible)->toBeFalse()
        ->and(sharingWithdrawalRow($sensitive->getKey())->sensitive)->toBeTrue()
        ->and(sharingWithdrawalRow($moved->getKey())->client_visible)->toBeFalse()
        ->and(sharingWithdrawalRow($moved->getKey())->client_id)->toBe($other->getKey())
        ->and(sharingWithdrawalRow($fresh->getKey())->client_visible)->toBeTrue();
});

it('warns with the client reason when the client of a shared article is removed on the edit screen', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example shared article', 'body_md' => 'Example shared body']);

    sharingWithdrawalPage($article)
        ->set('data.client_id', null)
        ->call('save')
        ->assertHasNoFormErrors();

    $warnings = sharingWithdrawalWarnings(sharingWithdrawalNotifications());
    $row = sharingWithdrawalRow($article->getKey());

    expect($row->client_id)->toBeNull()
        ->and($row->client_visible)->toBeFalse()
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0]['persistent'])->toBeTrue()
        ->and($warnings[0]['body'])->toBe('Článek už není propojený s tímto klientem. Sdílení se nepřenáší na jiného klienta.')
        ->and($warnings[0]['body'])->not->toContain($this->client->name);
});

it('withdraws the sharing and warns once when a restore ends sensitive on a shared article', function (): void {
    $secret = SecretFixtures::passwordAssignment();
    $article = KnowledgeFixtures::articleWithVersions([
        ['title' => 'Example old title', 'body' => SecretFixtures::bodyWith($secret, 2)],
        ['title' => 'Example new title', 'body' => 'Example clean body'],
    ], ['client_id' => $this->client->getKey(), 'client_visible' => true]);

    $page = Livewire::test(ViewArticleVersion::class, ['record' => $article->getKey(), 'version' => '1'])
        ->mountAction('restoreVersion')
        ->callMountedAction()
        ->assertNoRedirect();

    expect(sharingWithdrawalRow($article->getKey())->client_visible)->toBeTrue();

    $page->callMountedAction();

    $warnings = sharingWithdrawalWarnings(sharingWithdrawalNotifications());
    $row = sharingWithdrawalRow($article->getKey());

    expect($row->version_no)->toBe(3)
        ->and($row->sensitive)->toBeTrue()
        ->and($row->client_visible)->toBeFalse()
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0]['body'])->toBe('Článek je označený jako citlivý, citlivý článek nejde sdílet s klientem.');
});
