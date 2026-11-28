<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\AddIncidentPage;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Adding an empty sub-page to an incident hub (INC-03; D-08, D-09; PD-4): any of the six types, as many of one type as
 * wanted, a title prefilled from the type when none is given, never an automatic Report, and nothing on an archived hub.
 * Every title is fictional. Helpers carry the prefix `addIncidentPage`, because Pest loads every test file into one
 * namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function addIncidentPageSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The stored article row, archived ones included.
 */
function addIncidentPageRow(string $id): KnowledgeArticle
{
    return addIncidentPageSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of article rows and version rows, to prove that a refused call wrote nothing.
 *
 * @return array{articles: int, versions: int}
 */
function addIncidentPageCounts(): array
{
    return addIncidentPageSystem(static fn (): array => [
        'articles' => KnowledgeArticle::query()->withTrashed()->count(),
        'versions' => KnowledgeArticleVersion::query()->count(),
    ]);
}

/**
 * The sub-pages of a hub, archived ones included, oldest first.
 *
 * @return list<KnowledgeArticle>
 */
function addIncidentPagePages(string $hubId): array
{
    return addIncidentPageSystem(static fn (): array => KnowledgeArticle::query()
        ->withTrashed()
        ->where('parent_id', $hubId)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The field errors of a call that is expected to be refused as a validation error.
 *
 * @param  Closure(): mixed  $call
 * @return array<string, list<string>>
 */
function addIncidentPageErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->add = app(AddIncidentPage::class);
    $this->hub = KnowledgeFixtures::incident(['title' => 'Example incident hub']);
});

it('adds a runbook page without a title with the label of the type, an empty body and version 1', function (): void {
    $page = $this->add->handle($this->admin, $this->hub, 'runbook');

    $row = addIncidentPageRow($page->id);
    $versions = addIncidentPageSystem(static fn (): array => KnowledgeArticleVersion::query()->where('article_id', $page->id)->get()->all());

    expect($row->kind)->toBe(ArticleKind::IncidentPage)
        ->and($row->page_type)->toBe(IncidentPageType::Runbook)
        ->and($row->parent_id)->toBe($this->hub->id)
        ->and($row->parent_kind)->toBe('incident')
        ->and($row->title)->toBe(IncidentPageType::Runbook->getLabel())
        ->and($row->body_md)->toBe('')
        ->and($row->version_no)->toBe(1)
        ->and($row->client_id)->toBeNull()
        ->and($row->project_id)->toBeNull()
        ->and($row->incident_number)->toBeNull()
        ->and($versions)->toHaveCount(1)
        ->and($versions[0]->version_no)->toBe(1)
        ->and($versions[0]->title)->toBe(IncidentPageType::Runbook->getLabel())
        ->and($versions[0]->body_md)->toBe('');
});

it('prefills the title from the type for a null, an empty and a blank title, and keeps a given title trimmed', function (): void {
    $fromNull = $this->add->handle($this->admin, $this->hub, IncidentPageType::Monitoring);
    $fromEmpty = $this->add->handle($this->admin, $this->hub, 'changes', '');
    $fromBlank = $this->add->handle($this->admin, $this->hub, 'tasks', "  \t ");
    $given = $this->add->handle($this->admin, $this->hub, 'overview', '  Example custom title  ');

    expect(addIncidentPageRow($fromNull->id)->title)->toBe(IncidentPageType::Monitoring->getLabel())
        ->and(addIncidentPageRow($fromEmpty->id)->title)->toBe(IncidentPageType::Changes->getLabel())
        ->and(addIncidentPageRow($fromBlank->id)->title)->toBe(IncidentPageType::Tasks->getLabel())
        ->and(addIncidentPageRow($given->id)->title)->toBe('Example custom title');
});

it('adds every one of the six types', function (): void {
    foreach (IncidentPageType::ordered() as $type) {
        $this->add->handle($this->admin, $this->hub, $type->value);
    }

    $types = array_map(static fn (KnowledgeArticle $page): string => $page->page_type->value, addIncidentPagePages($this->hub->id));
    sort($types);

    $expected = array_map(static fn (IncidentPageType $type): string => $type->value, IncidentPageType::ordered());
    sort($expected);

    expect($types)->toBe($expected);
});

it('keeps two pages of the same type and creates nothing else on the hub, no automatic Report', function (): void {
    $before = addIncidentPageRow($this->hub->id)->getAttributes();

    $first = $this->add->handle($this->admin, $this->hub, 'report', 'Example first report');
    $second = $this->add->handle($this->admin, $this->hub, 'report', 'Example second report');

    $pages = addIncidentPageSystem(static fn (): array => KnowledgeArticle::query()->where('parent_id', $first->parent_id)->orderBy('title')->get()->all());

    expect($first->id)->not->toBe($second->id)
        ->and($pages)->toHaveCount(2)
        ->and(array_map(static fn (KnowledgeArticle $page): string => $page->title, $pages))->toBe(['Example first report', 'Example second report'])
        ->and(array_map(static fn (KnowledgeArticle $page): string => $page->page_type->value, $pages))->toBe(['report', 'report'])
        ->and(addIncidentPageRow($this->hub->id)->getAttributes())->toBe($before);
});

it('creates no page of any type but the one asked for', function (): void {
    $this->add->handle($this->admin, $this->hub, 'runbook');

    $types = array_map(static fn (KnowledgeArticle $page): string => $page->page_type->value, addIncidentPagePages($this->hub->id));

    expect($types)->toBe(['runbook']);
});

it('records the kind and the page type of the new page in its own history row and nothing of the title', function (): void {
    $page = $this->add->handle($this->admin, $this->hub, 'monitoring', 'Example probe title zq7');

    $rows = addIncidentPageSystem(static fn (): array => Activity::query()->where('subject_id', $page->id)->get()->all());
    $created = array_values(array_filter($rows, static fn (Activity $row): bool => $row->event === 'created'));
    $attributes = (array) collect($created[0]->attribute_changes)->get('attributes');

    expect($created)->toHaveCount(1)
        ->and($attributes['kind'] ?? null)->toBe('incident_page')
        ->and($attributes['page_type'] ?? null)->toBe('monitoring')
        ->and((string) json_encode(array_map(static fn (Activity $row): array => $row->getAttributes(), $rows)))->not->toContain('Example probe title zq7');
});

it('refuses a type that is no page type with a field error on type and writes nothing', function (): void {
    $before = addIncidentPageCounts();

    foreach (['summary', '', 'RUNBOOK', null, 5, ['runbook']] as $type) {
        $errors = addIncidentPageErrors(fn () => $this->add->handle($this->admin, $this->hub, $type));

        expect($errors)->toBe(['type' => ['Zvolte typ ze seznamu.']]);
    }

    expect(addIncidentPageCounts())->toBe($before);
});

it('refuses a title that breaks the title rules with a field error on title and writes nothing', function (): void {
    $before = addIncidentPageCounts();

    $tooLong = addIncidentPageErrors(fn () => $this->add->handle($this->admin, $this->hub, 'report', str_repeat('x', KnowledgeArticle::MAX_TITLE_LENGTH + 1)));
    $withNul = addIncidentPageErrors(fn () => $this->add->handle($this->admin, $this->hub, 'report', "Example\0title"));

    expect(array_keys($tooLong))->toBe(['title'])
        ->and(array_keys($withNul))->toBe(['title'])
        ->and(addIncidentPageCounts())->toBe($before);
});

it('refuses an archived hub, a general article and a sub-page with a field error on type and writes nothing', function (): void {
    $archived = KnowledgeFixtures::incident(['title' => 'Example archived incident']);
    addIncidentPageSystem(static function () use ($archived): void {
        $archived->delete();
    });

    $general = KnowledgeFixtures::article(['title' => 'Example general article']);
    $page = KnowledgeFixtures::incidentPage($this->hub, IncidentPageType::Report);
    $before = addIncidentPageCounts();

    foreach ([$archived, $general, $page] as $notAHub) {
        $errors = addIncidentPageErrors(fn () => $this->add->handle($this->admin, $notAHub, 'runbook'));

        expect($errors)->toBe(['type' => ['K archivovanému incidentu nejde přidat podstránku.']]);
    }

    expect(addIncidentPageCounts())->toBe($before)
        ->and(addIncidentPagePages($archived->id))->toBe([]);
});

it('refuses a Partner and a user without a role and writes nothing', function (): void {
    $before = addIncidentPageCounts();

    foreach ([Canary::partnerFor(null), Canary::userWithoutRole(null)] as $actor) {
        expect(fn () => $this->add->handle($actor, $this->hub, 'runbook'))->toThrow(AuthorizationException::class);
    }

    expect(addIncidentPageCounts())->toBe($before);
});
