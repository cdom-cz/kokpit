<?php

declare(strict_types=1);

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages\ListPartnerKnowledge;
use App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages\ViewPartnerKnowledge;
use App\Http\Controllers\KnowledgeAttachmentController;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\KnowledgeHostileCorpus;
use Tests\Support\PartnerMatrix;

/*
 * The Znalosti screens of a Partner (Phase 23, SHARE-02, SHARE-03, SHARE-04, D-07 to D-11, D-18): the navigation item,
 * the flat read-only list with its one title filter and the read-only detail with the rendered body and its images,
 * all on the one scoped model query. Every title, body and name is fictional. Helpers carry the prefix
 * `partnerKnowledgeScreens`, because Pest loads every test file into one namespace.
 */

/**
 * A moment as it is stored: UTC, so that the Prague wall clock of the screens is one hour later in winter.
 */
function partnerKnowledgeScreensMoment(string $utc): CarbonImmutable
{
    return CarbonImmutable::parse($utc, 'UTC');
}

/**
 * A project of the client, written in a system run.
 *
 * @param  array<string, mixed>  $attributes
 */
function partnerKnowledgeScreensProject(string $clientId, array $attributes = []): Project
{
    return app(PartnerContext::class)->runAsSystem(static fn (): Project => Project::factory()->create([
        'client_id' => $clientId,
        'key' => Canary::projectKey(),
        'client_visible' => true,
        ...$attributes,
    ]));
}

/**
 * The navigation items of the signed-in user in menu order, with the group label of each ('' for no group).
 *
 * @return list<array{group: string, item: NavigationItem}>
 */
function partnerKnowledgeScreensNavigation(): array
{
    $items = [];

    foreach (Filament::getNavigation() as $group) {
        $label = $group->getLabel();

        foreach ($group->getItems() as $item) {
            $items[] = ['group' => (string) ($label ?? ''), 'item' => $item];
        }
    }

    return $items;
}

/**
 * The labels of the navigation items of the signed-in user in menu order.
 *
 * @return list<string>
 */
function partnerKnowledgeScreensNavigationLabels(): array
{
    return array_map(static fn (array $entry): string => (string) $entry['item']->getLabel(), partnerKnowledgeScreensNavigation());
}

/**
 * The URL of the Partner detail of an article.
 */
function partnerKnowledgeScreensViewUrl(string $id): string
{
    return route('filament.admin.resources.my-knowledge.view', ['record' => $id]);
}

/**
 * The inner HTML of the rendered body on a page ('' when the page has no body block).
 */
function partnerKnowledgeScreensProse(string $html): string
{
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

    return $document->querySelector('.kokpit-prose')?->innerHTML ?? '';
}

/**
 * Runs a Livewire update and expects the 404 of the page: either the exception reaches the test or the test response
 * carries the status. Returns the response text when there is one.
 *
 * @param  Closure(): Testable  $update
 */
function partnerKnowledgeScreensExpectNotFound(Closure $update): string
{
    try {
        $test = $update()->assertStatus(404);

        return $test->html();
    } catch (NotFoundHttpException|ModelNotFoundException) {
        return '';
    }
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake('local');

    [$this->clientA, $this->clientB] = Canary::twoClients();
    $this->admin = Canary::admin();
    $this->listUrl = route('filament.admin.resources.my-knowledge.index');
});

it('shows a Partner of the client the shared article in the list and its rendered body, date and image in the detail', function (): void {
    $project = partnerKnowledgeScreensProject($this->clientA, ['name' => 'Example launch project']);
    $article = KnowledgeFixtures::shared($this->clientA, [
        'title' => 'Example setup guide',
        'project_id' => $project->getKey(),
        'edited_at' => partnerKnowledgeScreensMoment('2026-11-20 10:00:00'),
    ]);
    $image = KnowledgeFixtures::shownImage($article, $this->admin);
    $article->forceFill(['body_md' => "Example paragraph of the guide.\n\n![example screenshot](kokpit-attachment:{$image->getKey()})"]);
    app(PartnerContext::class)->runAsSystem(static fn (): bool => $article->save());

    $this->actingAs(Canary::partnerFor($this->clientA));

    $this->get($this->listUrl)->assertOk()->assertSee('Example setup guide');

    $html = (string) $this->get(route('filament.admin.resources.my-knowledge.view', ['record' => $article->getKey()]))
        ->assertOk()
        ->assertSee('Example setup guide')
        ->assertSee('Example paragraph of the guide.')
        ->assertSee('Změněno 20. 11. 2026')
        ->assertSee('Projekt: Example launch project')
        ->getContent();

    expect($html)->toContain('src="'.KnowledgeAttachmentController::path($image->getKey()).'"');
});

it('puts Znalosti after Faktury outside every group, always present and without a badge', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $labels = partnerKnowledgeScreensNavigationLabels();
    $position = static fn (string $label): int|false => array_search($label, $labels, true);
    $entry = collect(partnerKnowledgeScreensNavigation())->first(static fn (array $row): bool => (string) $row['item']->getLabel() === 'Znalosti');

    expect($position('Znalosti'))->toBeInt()
        ->and($position('Znalosti'))->toBeGreaterThan($position('Moje projekty'))
        ->and($position('Znalosti'))->toBeGreaterThan($position('Moje úkoly'))
        ->and($position('Znalosti'))->toBeGreaterThan($position(__('invoices.partner.navigation')))
        ->and($entry['group'])->toBe('')
        ->and($entry['item']->getBadge())->toBeNull()
        ->and(PartnerKnowledgeResource::getNavigationIcon()->name)->toBe('OutlinedBookOpen');
});

it('gives the Admin no Partner Znalosti item and a 403 on the list URL', function (): void {
    $this->actingAs($this->admin);

    $urls = array_map(static fn (array $entry): string => (string) $entry['item']->getUrl(), partnerKnowledgeScreensNavigation());

    expect(PartnerKnowledgeResource::canAccess())->toBeFalse()
        ->and(array_filter($urls, static fn (string $url): bool => str_contains($url, '/my-knowledge')))->toBe([]);

    $this->get($this->listUrl)->assertForbidden();
});

it('declares the four field surfaces of the resource exactly as the runtime shows them', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $declared = PartnerMatrix::partnerFields();
    $table = Livewire::test(ListPartnerKnowledge::class)->instance()->getTable();

    expect(array_map('strval', array_keys($table->getColumns())))->toBe($declared['PartnerKnowledgeResource.table'])
        ->and(array_map('strval', array_keys($table->getFilters(withHidden: true))))->toBe($declared['PartnerKnowledgeResource.filters'])
        ->and($declared['PartnerKnowledgeResource.infolist'])->toBe([])
        ->and($declared['PartnerKnowledgeResource.form'])->toBe([]);
});

it('lists the shared articles newest change first and, for an equal change, by title', function (): void {
    $oldest = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example oldest article', 'edited_at' => partnerKnowledgeScreensMoment('2026-11-18 09:00:00')]);
    $newest = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example newest article', 'edited_at' => partnerKnowledgeScreensMoment('2026-11-24 09:00:00')]);
    $middle = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example middle article', 'edited_at' => partnerKnowledgeScreensMoment('2026-11-21 09:00:00')]);
    $this->actingAs(Canary::partnerFor($this->clientA));

    Livewire::test(ListPartnerKnowledge::class)->assertCanSeeTableRecords([$newest, $middle, $oldest], inOrder: true);

    $moment = partnerKnowledgeScreensMoment('2026-12-01 09:00:00');
    $beta = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example beta tie', 'edited_at' => $moment]);
    $alpha = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example alpha tie', 'edited_at' => $moment]);

    Livewire::test(ListPartnerKnowledge::class)->assertCanSeeTableRecords([$alpha, $beta, $newest, $middle, $oldest], inOrder: true);
});

it('filters by part of the title regardless of letter case and accents', function (): void {
    $match = KnowledgeFixtures::shared($this->clientA, ['title' => 'Příklad Konfigurace serveru']);
    $other = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example backup routine']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    Livewire::test(ListPartnerKnowledge::class)
        ->filterTable('title', ['title' => 'konfig'])
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$other])
        ->filterTable('title', ['title' => 'PRIKLAD'])
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$other]);
});

it('takes a typed percent sign and underscore literally', function (): void {
    $percent = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example 100% coverage']);
    $plain = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example 1000 coverage']);
    $underscore = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example a_b token']);
    $lookalike = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example axb token']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    Livewire::test(ListPartnerKnowledge::class)
        ->filterTable('title', ['title' => '100%'])
        ->assertCanSeeTableRecords([$percent])
        ->assertCanNotSeeTableRecords([$plain])
        ->filterTable('title', ['title' => 'a_b'])
        ->assertCanSeeTableRecords([$underscore])
        ->assertCanNotSeeTableRecords([$lookalike]);
});

it('keeps the title filter in the query string and accepts at most 200 characters', function (): void {
    $match = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example konfigurace guide']);
    $other = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example backup routine']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $fresh = Livewire::withQueryParams(['filters' => ['title' => ['title' => 'konfig']]])->test(ListPartnerKnowledge::class);
    $table = $fresh->instance()->getTable();

    $fresh->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other]);

    expect($table->getFilter('title')->getSchemaComponents()[0]->getMaxLength())->toBe(200)
        ->and($table->getFiltersLayout())->toBe(FiltersLayout::AboveContent);
});

it('tells no shared article from a filter without a match and clears only the title filter', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $empty = Livewire::test(ListPartnerKnowledge::class)
        ->assertSee('Zatím tu nejsou žádné sdílené znalosti')
        ->assertSee('Články, které pro vás správce zpřístupní, se objeví tady.')
        ->assertDontSee('Zrušit filtr');

    expect($empty->html())->not->toContain('Žádný článek neodpovídá filtru');

    $article = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example visible article']);

    Livewire::test(ListPartnerKnowledge::class)
        ->filterTable('title', ['title' => 'nothing matches this'])
        ->assertSee('Žádný článek neodpovídá filtru')
        ->assertSee('Zkuste kratší část názvu.')
        ->assertSee('Zrušit filtr')
        ->assertCanNotSeeTableRecords([$article])
        ->call('resetTableFiltersForm')
        ->assertCanSeeTableRecords([$article])
        ->assertDontSee('Zrušit filtr');
});

it('paginates by 25 with the options 10, 25 and 50', function (): void {
    for ($index = 1; $index <= 30; $index++) {
        KnowledgeFixtures::shared($this->clientA, [
            'title' => 'Example paged article '.$index,
            'edited_at' => partnerKnowledgeScreensMoment('2026-11-01 09:00:00')->addMinutes($index),
        ]);
    }

    $this->actingAs(Canary::partnerFor($this->clientA));

    $list = Livewire::test(ListPartnerKnowledge::class);
    $table = $list->instance()->getTable();

    expect($list->instance()->getTableRecords())->toHaveCount(25);

    expect($table->getPaginationPageOptions())->toBe([10, 25, 50])
        ->and($table->getDefaultPaginationPageOption())->toBe(25);

    expect($list->call('gotoPage', 2)->instance()->getTableRecords())->toHaveCount(5);
});

it('renders one shared article as a one-row table without any count text or badge', function (): void {
    KnowledgeFixtures::shared($this->clientA, ['title' => 'Example only article']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $html = Livewire::test(ListPartnerKnowledge::class)
        ->assertCountTableRecords(1)
        ->assertSee('Example only article')
        ->html();

    expect($html)->not->toContain('Zobrazuji')
        // Filament prints the record count only inside a screen-reader-only element (fi-sr-only); no visible count.
        ->and(preg_replace('/<div[^>]*fi-sr-only[^>]*>.*?<\/div>/su', '', $html))->not->toContain('výsledek')
        ->and(PartnerKnowledgeResource::getNavigationBadge())->toBeNull();
});

it('selects no body column for the list and offers no row, bulk or header action, no checkbox, search or sort', function (): void {
    KnowledgeFixtures::shared($this->clientA, ['title' => 'Example listed article', 'body_md' => 'Example body text']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $queries = [];
    DB::listen(static function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $list = Livewire::test(ListPartnerKnowledge::class)->assertSee('Example listed article');
    $table = $list->instance()->getTable();
    $record = $list->instance()->getTableRecords()->first();

    $listQueries = array_filter($queries, static fn (string $sql): bool => str_contains($sql, '"knowledge_articles"') && str_starts_with(strtolower(ltrim($sql)), 'select'));

    expect($listQueries)->not->toBe([])
        ->and(array_filter($listQueries, static fn (string $sql): bool => str_contains($sql, 'body_md')))->toBe([])
        ->and(array_keys($record->getAttributes()))->toEqualCanonicalizing(['id', 'title', 'edited_at', 'project_id'])
        ->and(array_keys($table->getFlatActions()))->toBe(['clearTitleFilter'])
        ->and($table->getFlatBulkActions())->toBe([])
        ->and($list->instance()->getCachedHeaderActions())->toBe([])
        ->and($table->isSearchable())->toBeFalse()
        ->and(array_filter($table->getColumns(), static fn ($column): bool => $column->isSortable() || $column->isSearchable() || $column->isToggleable()))->toBe([]);
});

it('shows a dash for an article without a project and clamps a long title with the full title in its tooltip', function (): void {
    $title = 'Example '.str_repeat('very long title words ', 8).'end';
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => $title]);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $list = Livewire::test(ListPartnerKnowledge::class)
        ->assertTableColumnStateSet('project.name', null, $article)
        ->assertSee('—');
    $column = $list->instance()->getTable()->getColumn('title');

    expect($column->getLineClamp())->toBe(2)
        ->and($list->html())->toContain(e($title));
});

it('shows nothing internal on the detail, no project part without a project and the empty body text without a link', function (): void {
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example guide without a project', 'body_md' => '']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $html = (string) $this->get(partnerKnowledgeScreensViewUrl($article->getKey()))
        ->assertOk()
        ->assertSee('Example guide without a project')
        ->assertSee('Změněno')
        ->assertSee('Článek zatím nemá žádný text.')
        ->assertDontSee('Projekt:')
        ->getContent();

    $prose = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $emptyText = null;

    foreach ($prose->querySelectorAll('p') as $paragraph) {
        if (str_contains($paragraph->textContent, 'Článek zatím nemá žádný text.')) {
            $emptyText = $paragraph;
        }
    }

    expect($emptyText)->not->toBeNull()
        ->and($emptyText->querySelectorAll('a')->length)->toBe(0);

    foreach (['Verze', 'Složka', 'Citlivý'] as $internal) {
        expect($html)->not->toContain($internal);
    }

    $page = Livewire::test(ViewPartnerKnowledge::class, ['record' => $article->getKey()]);

    expect($page->instance()->getCachedHeaderActions())->toBe([]);
});

it('wraps a long unbroken title in the detail heading and escapes it', function (): void {
    $long = str_repeat('A', 190);
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => $long]);
    $markup = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example <b>bold</b> title']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $this->get(partnerKnowledgeScreensViewUrl($article->getKey()))
        ->assertOk()
        ->assertSee('<span style="overflow-wrap:anywhere">'.$long.'</span>', escape: false);

    $this->get(partnerKnowledgeScreensViewUrl($markup->getKey()))
        ->assertOk()
        ->assertSee('<span style="overflow-wrap:anywhere">Example &lt;b&gt;bold&lt;/b&gt; title</span>', escape: false)
        ->assertDontSee('<b>bold</b>', escape: false);
});

it('renders a hostile body on the Partner detail exactly as on the Admin view', function (string $markdown): void {
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example hostile article', 'body_md' => $markdown]);

    $this->actingAs($this->admin);
    $adminProse = partnerKnowledgeScreensProse((string) $this->get(route('filament.admin.resources.knowledge-articles.view', ['record' => $article->getKey()]))->assertOk()->getContent());

    $this->actingAs(Canary::partnerFor($this->clientA));
    $html = (string) $this->get(partnerKnowledgeScreensViewUrl($article->getKey()))->assertOk()->getContent();
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $body = $document->querySelector('.kokpit-prose');

    expect(partnerKnowledgeScreensProse($html))->toBe($adminProse);

    if ($body !== null) {
        expect($body->querySelectorAll('script, iframe, style, img, object, embed, form, link, meta')->length)->toBe(0);

        foreach ($body->querySelectorAll('*') as $element) {
            foreach ($element->attributes as $attribute) {
                expect($attribute->name)->not->toStartWith('on')->not->toBe('style')->not->toBe('target');
            }
        }

        foreach ($body->querySelectorAll('a') as $anchor) {
            expect($anchor->getAttribute('href'))->toMatch('#^(https://|http://|mailto:)#');
        }
    }
})->with(KnowledgeHostileCorpus::cases());

it('loads the images of the shared article and shows the image of another article as its alt text', function (): void {
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example illustrated guide']);
    $other = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example other guide']);
    $own = KnowledgeFixtures::shownImage($article, $this->admin);
    $foreign = KnowledgeFixtures::shownImage($other, $this->admin);

    app(PartnerContext::class)->runAsSystem(static fn (): bool => $article->forceFill([
        'body_md' => "![own file](kokpit-attachment:{$own->getKey()})\n\n![foreign file](kokpit-attachment:{$foreign->getKey()})",
    ])->save());

    $partner = Canary::partnerFor($this->clientA);
    $this->actingAs($partner);

    $html = (string) $this->get(partnerKnowledgeScreensViewUrl($article->getKey()))->assertOk()->getContent();

    expect($html)->toContain('src="'.KnowledgeAttachmentController::path($own->getKey()).'"')
        ->and($html)->not->toContain(KnowledgeAttachmentController::path($foreign->getKey()))
        ->and($html)->toContain('foreign file');

    $this->get(KnowledgeAttachmentController::path($own->getKey()))->assertOk();
});

it('answers every not-visible article with the same 404 that names none of them', function (): void {
    $hiddenProject = partnerKnowledgeScreensProject($this->clientA, ['client_visible' => false]);
    $visibleProject = partnerKnowledgeScreensProject($this->clientA);
    $hub = KnowledgeFixtures::incident(['title' => Canary::canary('incident'), 'client_id' => $this->clientA]);

    $hidden = [
        'unshared' => KnowledgeFixtures::article(['title' => Canary::canary('unshared'), 'client_id' => $this->clientA]),
        'sensitive' => KnowledgeFixtures::article(['title' => Canary::canary('sensitive'), 'client_id' => $this->clientA, 'sensitive' => true]),
        'archived' => KnowledgeFixtures::archived(['title' => Canary::canary('archived'), 'client_id' => $this->clientA, 'client_visible' => true]),
        'incident' => $hub,
        'incident page' => KnowledgeFixtures::incidentPage($hub, attributes: ['title' => Canary::canary('page')]),
        'retrospective' => KnowledgeFixtures::retrospective($visibleProject, ['title' => Canary::canary('retrospective')]),
        'hidden project' => KnowledgeFixtures::shared($this->clientA, ['title' => Canary::canary('hidden_project'), 'project_id' => $hiddenProject->getKey()]),
        'other client' => KnowledgeFixtures::shared($this->clientB, ['title' => Canary::canary('other_client')]),
    ];
    $visible = KnowledgeFixtures::shared($this->clientA, ['title' => Canary::canary('visible'), 'project_id' => $visibleProject->getKey()]);

    $this->actingAs(Canary::partnerFor($this->clientA));

    $this->get(partnerKnowledgeScreensViewUrl($visible->getKey()))->assertOk();

    $ids = array_map(static fn (KnowledgeArticle $article): string => (string) $article->getKey(), $hidden);
    $ids['unknown'] = '0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';
    $titles = array_map(static fn (KnowledgeArticle $article): string => $article->title, $hidden);

    foreach ($ids as $label => $id) {
        $response = $this->get(partnerKnowledgeScreensViewUrl($id));
        $body = (string) $response->getContent();

        expect($response->getStatusCode())->toBe(404, "{$label} must answer 404");

        foreach ($titles as $title) {
            expect($body)->not->toContain($title);
        }
    }
});

it('answers 404 on a Livewire update of an open detail once the sharing is withdrawn, without the body', function (): void {
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example withdrawn guide', 'body_md' => 'Example body that must not leak']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $page = Livewire::test(ViewPartnerKnowledge::class, ['record' => $article->getKey()])->assertSee('Example body that must not leak');

    app(PartnerContext::class)->runAsSystem(static fn (): bool => KnowledgeArticle::query()->whereKey($article->getKey())->firstOrFail()->forceFill(['client_visible' => false])->save());

    $leaked = partnerKnowledgeScreensExpectNotFound(static fn (): Testable => $page->call('$refresh'));

    expect($leaked)->not->toContain('Example body that must not leak');
});

it('puts no column of the article into the Livewire snapshot of an open detail', function (): void {
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example snapshot guide', 'body_md' => 'Example snapshot body text']);
    $this->actingAs(Canary::partnerFor($this->clientA));

    $html = (string) $this->get(partnerKnowledgeScreensViewUrl($article->getKey()))->assertOk()->getContent();

    preg_match_all('/wire:snapshot="([^"]*)"/', $html, $matches);

    $snapshots = '';

    foreach ($matches[1] as $snapshot) {
        $snapshots .= json_encode(json_decode(html_entity_decode($snapshot, ENT_QUOTES), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    expect($snapshots)->not->toBe('')
        ->and($snapshots)->not->toContain('Example snapshot body text')
        ->and($snapshots)->not->toContain('body_md')
        ->and($snapshots)->not->toContain('version_no')
        ->and($snapshots)->not->toContain('folder_id')
        ->and($snapshots)->not->toContain('client_visible')
        ->and($snapshots)->not->toContain('sensitive');
});

it('refuses a Partner without a client and a user without a role on both screens, and sends a guest to the login', function (): void {
    $article = KnowledgeFixtures::shared($this->clientA, ['title' => 'Example guarded guide']);

    foreach ([Canary::partnerFor(null), Canary::userWithoutRole($this->clientA)] as $user) {
        $this->actingAs($user);

        $this->get($this->listUrl)->assertForbidden();
        $this->get(partnerKnowledgeScreensViewUrl($article->getKey()))->assertForbidden();

        expect(partnerKnowledgeScreensNavigationLabels())->not->toContain('Znalosti');
    }

    auth()->logout();

    $this->get($this->listUrl)->assertRedirectToRoute('filament.admin.auth.login');
});
