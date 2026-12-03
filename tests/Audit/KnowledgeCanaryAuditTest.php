<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ShareArticle;
use App\Domain\Knowledge\Actions\StopSharingArticle;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\SensitiveArticleNotExportable;
use App\Domain\Knowledge\Export\ArticleMarkdownExport;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeArticleVersionImage;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Models\KnowledgeVersionRedaction;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Pages\KnowledgeSearchPage;
use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages\ListPartnerKnowledge;
use App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages\ViewPartnerKnowledge;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPage;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use App\Http\Controllers\KnowledgeAttachmentController;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResults;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\Canary;
use Tests\Support\CanaryRegistry;
use Tests\Support\ChannelMatrix;
use Tests\Support\PartnerMatrix;

/*
 * SHARE-04, SEC-04, D-18, D-19, PD-23-6, PD-23-7, PD-23-12, PD-23-17: the knowledge canaries of every visibility state.
 *
 * CanaryRegistry seeds, for each client, eight knowledge canaries (the shared general article, an unshared one, a
 * sensitive one, an archived shared one, a shared one on a project hidden from the Partner, an incident hub, its
 * sub-page and a retrospective) and one image bound to each. Exactly one article and one image per client are
 * Partner-visible: the shared general canary and its image. This file walks every Partner surface as Partner A (the
 * model queries with and without trashed rows, the Znalosti list and its Livewire table with every needle as filter,
 * the detail URL of every state of both clients, the image route, the panel's global search, the knowledge search page,
 * every Admin knowledge screen and its components, the version routes, forged share, stop and export calls, the
 * Gate) and shows that only the shared general canary of client A and its image are ever reached. Everything else
 * answers the same 404 on the Partner screens, the image route and the four Admin view screens of the export path
 * (D-18, PD-23-17), and 403 on the other Admin knowledge screens. The Admin sees every canary of both clients, so each
 * refusal is the Partner's alone.
 *
 * A Partner without a client and a user without a role are refused by the panel with 403 before any page runs, and a
 * guest is redirected to the login, so those actors are asserted separately and never with 404 (owner resolution of
 * 2026-11-29). Every text is a runtime canary; helpers carry the prefix `knowledgeCanaryAudit`, because Pest loads
 * every test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    CanaryRegistry::prepare();

    [$this->clientA, $this->clientB] = Canary::twoClients();
    $this->canaryA = Canary::canary('knowledge_a');
    $this->canaryB = Canary::canary('knowledge_b');

    CanaryRegistry::seedAll($this->clientA, $this->canaryA);
    CanaryRegistry::seedAll($this->clientB, $this->canaryB);

    $this->admin = CanaryRegistry::plannerOwner();
    $this->partnerA = Canary::partnerFor($this->clientA);
});

afterEach(function (): void {
    CanaryRegistry::cleanup();
});

/**
 * Makes the user the signed-in one, with the guards forgotten first so a guard that was resolved for the previous user
 * cannot answer for this one.
 */
function knowledgeCanaryAuditActAs(User $user): void
{
    Auth::forgetGuards();
    test()->actingAs($user);
}

/**
 * The titles of the eight knowledge canaries of one side, by label. The shared general article keeps the bare canary.
 *
 * @return array<string, string>
 */
function knowledgeCanaryAuditTitles(string $canary): array
{
    return [
        'shared' => $canary,
        'unshared' => CanaryRegistry::articleStateTitle('unshared', $canary),
        'sensitive' => CanaryRegistry::articleStateTitle('sensitive', $canary),
        'archived' => CanaryRegistry::articleStateTitle('archived', $canary),
        'hidden_project' => CanaryRegistry::articleStateTitle('hidden_project', $canary),
        'incident' => CanaryRegistry::articleTitle(ArticleKind::Incident, $canary),
        'page' => CanaryRegistry::articleTitle(ArticleKind::IncidentPage, $canary),
        'retrospective' => CanaryRegistry::articleTitle(ArticleKind::Retrospective, $canary),
    ];
}

/**
 * The file names of the eight knowledge canary images of one side, by label.
 *
 * @return array<string, string>
 */
function knowledgeCanaryAuditFiles(string $canary): array
{
    $files = ['shared' => $canary.'.png'];

    foreach (['unshared', 'sensitive', 'archived', 'hidden_project', 'incident', 'page', 'retrospective'] as $label) {
        $files[$label] = CanaryRegistry::stateImageName($label, $canary);
    }

    return $files;
}

/**
 * The needle sets of one side, built once per call site: the titles and file names by label, `hidden` (every needle
 * except the two of the shared canary, so a Partner of that side must see none of them) and `all` (every needle).
 * The body of each state article equals its title, and the bodies of the incident hub, the sub-page and the
 * retrospective equal the bare canary, so the titles and file names are the whole needle set.
 *
 * @return array{titles: array<string, string>, files: array<string, string>, hidden: list<string>, all: list<string>}
 */
function knowledgeCanaryAuditNeedles(string $canary): array
{
    $titles = knowledgeCanaryAuditTitles($canary);
    $files = knowledgeCanaryAuditFiles($canary);

    $hidden = [
        ...array_values(array_diff_key($titles, ['shared' => true])),
        ...array_values(array_diff_key($files, ['shared' => true])),
    ];

    return [
        'titles' => $titles,
        'files' => $files,
        'hidden' => $hidden,
        'all' => [...array_values($titles), ...array_values($files)],
    ];
}

/**
 * What Partner A must never see in any response: every hidden needle of the own side and every needle of the other.
 *
 * @return list<string>
 */
function knowledgeCanaryAuditForbidden(): array
{
    return [
        ...knowledgeCanaryAuditNeedles(test()->canaryA)['hidden'],
        ...knowledgeCanaryAuditNeedles(test()->canaryB)['all'],
    ];
}

/**
 * Fails when the content holds a forbidden needle. A strict check also refuses the two needles of the shared canary of
 * Partner A, for a response that must hold nothing of any canary (a refusal, an Admin screen).
 */
function knowledgeCanaryAuditAssertNoLeak(string $content, string $where, bool $strict = true): void
{
    $needles = knowledgeCanaryAuditForbidden();

    if ($strict) {
        $needles = [...$needles, test()->canaryA, test()->canaryA.'.png'];
    }

    foreach ($needles as $needle) {
        expect(str_contains($content, $needle))->toBeFalse("{$where} must not contain [{$needle}]");
    }
}

/**
 * The ids of the eight knowledge canary articles of one side, by label (found as system, archived row included).
 *
 * @return array<string, string>
 */
function knowledgeCanaryAuditArticleIds(string $canary): array
{
    return app(PartnerContext::class)->runAsSystem(static function () use ($canary): array {
        $ids = [];

        foreach (knowledgeCanaryAuditTitles($canary) as $label => $title) {
            $ids[$label] = (string) KnowledgeArticle::query()->withTrashed()->where('title', $title)->firstOrFail()->getKey();
        }

        return $ids;
    });
}

/**
 * The eight knowledge canary articles of one side as models, by label (found as system, so a scope cannot hide one).
 *
 * @return array<string, KnowledgeArticle>
 */
function knowledgeCanaryAuditArticles(string $canary): array
{
    return app(PartnerContext::class)->runAsSystem(static function () use ($canary): array {
        $articles = [];

        foreach (knowledgeCanaryAuditTitles($canary) as $label => $title) {
            $articles[$label] = KnowledgeArticle::query()->withTrashed()->where('title', $title)->firstOrFail();
        }

        return $articles;
    });
}

/**
 * The eight knowledge canary images of one side as models, by label (found as system).
 *
 * @return array<string, KnowledgeArticleImage>
 */
function knowledgeCanaryAuditImages(string $canary): array
{
    return app(PartnerContext::class)->runAsSystem(static function () use ($canary): array {
        $images = [];

        foreach (knowledgeCanaryAuditFiles($canary) as $label => $fileName) {
            $images[$label] = KnowledgeArticleImage::query()->where('file_name', $fileName)->firstOrFail();
        }

        return $images;
    });
}

/**
 * Puts a one-byte object under every canary image of both sides, so a refusal can only come from the scope and never
 * from a missing object. Returns the images by side and label.
 *
 * @return array{a: array<string, KnowledgeArticleImage>, b: array<string, KnowledgeArticleImage>}
 */
function knowledgeCanaryAuditStoreImages(): array
{
    $images = ['a' => knowledgeCanaryAuditImages(test()->canaryA), 'b' => knowledgeCanaryAuditImages(test()->canaryB)];

    foreach ($images as $side) {
        foreach ($side as $image) {
            Storage::disk()->put($image->storagePath(), 'x');
        }
    }

    return $images;
}

/**
 * The titles a Livewire table lists, in order.
 *
 * @return list<string>
 */
function knowledgeCanaryAuditListed(Testable $list): array
{
    $titles = [];

    foreach ($list->instance()->getTableRecords() as $record) {
        $titles[] = (string) $record->title;
    }

    return $titles;
}

/**
 * Runs a Livewire call and expects the 404 of the page: either the exception reaches the test or the test response
 * carries the status. Returns the response text when there is one.
 *
 * @param  Closure(): Testable  $update
 */
function knowledgeCanaryAuditExpectNotFound(Closure $update): string
{
    try {
        return $update()->assertStatus(404)->html();
    } catch (NotFoundHttpException|ModelNotFoundException) {
        return '';
    }
}

/**
 * Everything the panel's global search shows a user for one term, as one string: the category, the title, the URL and
 * the details of every result.
 */
function knowledgeCanaryAuditSearchText(User $user, string $term): string
{
    knowledgeCanaryAuditActAs($user);

    $lines = [];
    $results = Filament::getGlobalSearchProvider()?->getResults($term);

    if ($results instanceof GlobalSearchResults) {
        foreach ($results->getCategories() as $category => $items) {
            $lines[] = (string) $category;

            foreach ($items as $item) {
                $lines[] = $item->title instanceof Htmlable ? $item->title->toHtml() : (string) $item->title;
                $lines[] = (string) $item->url;

                foreach ($item->details as $label => $value) {
                    $lines[] = $label.' '.$value;
                }
            }
        }
    }

    return implode("\n", $lines);
}

/**
 * The Admin knowledge screens that are not a view screen of the export path, for the canaries of both sides, as
 * label => URL. Each answers a non-Admin with 403 before any lookup (PD-23-17): the lists and the create screens, and
 * the edit, versions, compare and version screens of every canary of the kind the resource serves.
 *
 * @return array<string, string>
 */
function knowledgeCanaryAuditOtherAdminUrls(): array
{
    $urls = [
        'article list' => KnowledgeArticleResource::getUrl('index'),
        'article create' => KnowledgeArticleResource::getUrl('create'),
        'incident list' => IncidentResource::getUrl('index'),
        'incident create' => IncidentResource::getUrl('create'),
        'retrospective list' => RetrospectiveResource::getUrl('index'),
    ];

    $served = [
        KnowledgeArticleResource::class => ['shared', 'unshared', 'sensitive', 'archived', 'hidden_project'],
        IncidentResource::class => ['incident'],
        IncidentPageResource::class => ['page'],
        RetrospectiveResource::class => ['retrospective'],
    ];

    foreach (['a' => test()->canaryA, 'b' => test()->canaryB] as $side => $canary) {
        $ids = knowledgeCanaryAuditArticleIds($canary);

        foreach ($served as $resource => $labels) {
            foreach ($labels as $label) {
                $record = ['record' => $ids[$label]];

                $urls["{$side} {$label} edit"] = $resource::getUrl('edit', $record);
                $urls["{$side} {$label} versions"] = $resource::getUrl('versions', $record);
                $urls["{$side} {$label} compare"] = $resource::getUrl('compare', $record);
                $urls["{$side} {$label} version 1"] = $resource::getUrl('version', [...$record, 'version' => 1]);
            }
        }
    }

    return $urls;
}

it('lets the Admin read all eight knowledge canaries and all eight images of both clients, so the refusals below are not vacuous', function (): void {
    $this->actingAs($this->admin);

    $titles = KnowledgeArticle::query()->withTrashed()->pluck('title')->all();
    $files = KnowledgeArticleImage::query()->pluck('file_name')->all();

    foreach ([['A', $this->canaryA], ['B', $this->canaryB]] as [$side, $canary]) {
        $needles = knowledgeCanaryAuditNeedles($canary);

        expect($needles['titles'])->toHaveCount(8)->and($needles['files'])->toHaveCount(8);

        foreach ($needles['titles'] as $label => $title) {
            expect(in_array($title, $titles, true))->toBeTrue("Admin must read the {$label} article of client {$side}");
        }

        foreach ($needles['files'] as $label => $fileName) {
            expect(in_array($fileName, $files, true))->toBeTrue("Admin must read the {$label} image of client {$side}");
        }
    }
});

it('shows Partner A only the shared general canary of client A and its image in every model query, with and without trashed rows', function (): void {
    $this->actingAs($this->partnerA);

    expect(KnowledgeArticle::query()->pluck('title')->all())->toBe([$this->canaryA])
        ->and(KnowledgeArticle::query()->withTrashed()->pluck('title')->all())->toBe([$this->canaryA])
        ->and(KnowledgeArticle::query()->onlyTrashed()->count())->toBe(0)
        ->and(KnowledgeArticleImage::query()->pluck('file_name')->all())->toBe([$this->canaryA.'.png'])
        ->and(KnowledgeArticleVersion::query()->count())->toBe(0)
        ->and(KnowledgeFolder::query()->count())->toBe(0)
        ->and(KnowledgeVersionRedaction::query()->count())->toBe(0)
        ->and(KnowledgeArticleVersionImage::query()->count())->toBe(0);
});

it('shows Partner A the shared canary and none of the other needles of either client on the Znalosti list page', function (): void {
    $this->actingAs($this->partnerA);

    $response = $this->get(PartnerKnowledgeResource::getUrl())->assertOk();
    $content = (string) $response->getContent();

    expect(str_contains($content, $this->canaryA))->toBeTrue('the list must show the shared canary of client A');

    knowledgeCanaryAuditAssertNoLeak($content, 'the Znalosti list page', strict: false);
});

it('answers 404 with no needle on the Partner detail URL of every state but the shared one of client A, and every canary of client B, and shows the shared one without internals', function (): void {
    $idsA = knowledgeCanaryAuditArticleIds($this->canaryA);
    $idsB = knowledgeCanaryAuditArticleIds($this->canaryB);

    $this->actingAs($this->partnerA);

    $content = (string) $this->get(PartnerKnowledgeResource::getUrl('view', ['record' => $idsA['shared']]))->assertOk()->getContent();

    expect(str_contains($content, $this->canaryA))->toBeTrue('the detail must show the shared canary of client A');

    knowledgeCanaryAuditAssertNoLeak($content, 'the detail of the shared canary', strict: false);

    // The Partner detail names no version, folder or sensitivity, and links no history route.
    foreach (['Verze', 'Složka', 'Citlivý', '/versions'] as $internal) {
        expect(str_contains($content, $internal))->toBeFalse("the Partner detail must not contain [{$internal}]");
    }

    foreach ([['A', $idsA], ['B', $idsB]] as [$side, $ids]) {
        foreach ($ids as $label => $id) {
            if ($side === 'A' && $label === 'shared') {
                continue;
            }

            $response = $this->get(PartnerKnowledgeResource::getUrl('view', ['record' => $id]))->assertNotFound();

            knowledgeCanaryAuditAssertNoLeak((string) $response->getContent(), "the 404 of the {$label} article of client {$side}");
        }
    }
});

it('serves Partner A the image of the shared canary and answers every other image of both clients with the same 404 and no needle', function (): void {
    $images = knowledgeCanaryAuditStoreImages();

    $this->actingAs($this->partnerA);

    $this->get(KnowledgeAttachmentController::path((string) $images['a']['shared']->getKey()))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    foreach (['a', 'b'] as $side) {
        foreach ($images[$side] as $label => $image) {
            if ($side === 'a' && $label === 'shared') {
                continue;
            }

            $response = $this->get(KnowledgeAttachmentController::path((string) $image->getKey()))->assertNotFound();

            knowledgeCanaryAuditAssertNoLeak((string) $response->getContent(), "the 404 of the {$label} image of client {$side}");
        }
    }
});

it('lists only the shared canary in the Livewire table of Partner A, whichever needle of either client is typed into the title filter', function (): void {
    $this->actingAs($this->partnerA);

    $list = Livewire::test(ListPartnerKnowledge::class);

    expect(knowledgeCanaryAuditListed($list))->toBe([$this->canaryA]);

    knowledgeCanaryAuditAssertNoLeak($list->html(), 'the list component', strict: false);

    foreach ([...knowledgeCanaryAuditNeedles($this->canaryA)['all'], ...knowledgeCanaryAuditNeedles($this->canaryB)['all']] as $needle) {
        $list->filterTable('title', ['title' => $needle]);

        // Only a needle that is part of the shared title can match a row, and the one row it matches is the shared one.
        $expected = str_contains(strtolower($this->canaryA), strtolower($needle)) ? [$this->canaryA] : [];

        expect(knowledgeCanaryAuditListed($list))->toBe($expected, "the title filter [{$needle}]");
    }
});

it('answers a Livewire mount of the Partner detail with 404 for every state but the shared one of client A and every canary of client B', function (): void {
    $idsA = knowledgeCanaryAuditArticleIds($this->canaryA);
    $idsB = knowledgeCanaryAuditArticleIds($this->canaryB);

    $this->actingAs($this->partnerA);

    $page = Livewire::test(ViewPartnerKnowledge::class, ['record' => $idsA['shared']])->assertSee($this->canaryA);

    knowledgeCanaryAuditAssertNoLeak($page->html(), 'the detail component of the shared canary', strict: false);

    $unknown = '0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    foreach ([['A', $idsA], ['B', $idsB]] as [$side, $ids]) {
        foreach ($ids as $label => $id) {
            if ($side === 'A' && $label === 'shared') {
                continue;
            }

            $content = knowledgeCanaryAuditExpectNotFound(static fn (): Testable => Livewire::test(ViewPartnerKnowledge::class, ['record' => $id]));

            knowledgeCanaryAuditAssertNoLeak($content, "the detail component of the {$label} article of client {$side}");
        }
    }

    knowledgeCanaryAuditExpectNotFound(static fn (): Testable => Livewire::test(ViewPartnerKnowledge::class, ['record' => $unknown]));
});

it('answers 404 on the four Admin view screens of the export path for every canary of both clients, the shared one of client A included, and the Admin opens them', function (): void {
    $idsA = knowledgeCanaryAuditArticleIds($this->canaryA);
    $idsB = knowledgeCanaryAuditArticleIds($this->canaryB);
    $resources = [KnowledgeArticleResource::class, IncidentResource::class, IncidentPageResource::class, RetrospectiveResource::class];

    // The control: the Admin opens the view screen of the canary of each kind that the resource serves.
    $this->actingAs($this->admin);

    $this->get(KnowledgeArticleResource::getUrl('view', ['record' => $idsA['shared']]))->assertOk();
    $this->get(IncidentResource::getUrl('view', ['record' => $idsA['incident']]))->assertOk();
    $this->get(IncidentPageResource::getUrl('view', ['record' => $idsA['page']]))->assertOk();
    $this->get(RetrospectiveResource::getUrl('view', ['record' => $idsA['retrospective']]))->assertOk();

    knowledgeCanaryAuditActAs($this->partnerA);

    foreach ($resources as $resource) {
        foreach ([...array_values($idsA), ...array_values($idsB)] as $id) {
            $response = $this->get($resource::getUrl('view', ['record' => $id]))->assertNotFound();

            knowledgeCanaryAuditAssertNoLeak((string) $response->getContent(), "the 404 of {$resource} for {$id}");
        }
    }
});

it('refuses Partner A every other Admin knowledge screen with 403 and no needle, the version, compare and history routes included', function (): void {
    $urls = knowledgeCanaryAuditOtherAdminUrls();

    // The control: the Admin opens the list and the version history of the shared canary of client A.
    $this->actingAs($this->admin);

    $this->get(KnowledgeArticleResource::getUrl('index'))->assertOk();
    $this->get(KnowledgeArticleResource::getUrl('versions', ['record' => knowledgeCanaryAuditArticleIds($this->canaryA)['shared']]))->assertOk();

    knowledgeCanaryAuditActAs($this->partnerA);

    foreach ($urls as $label => $url) {
        $response = $this->get($url)->assertForbidden();

        knowledgeCanaryAuditAssertNoLeak((string) $response->getContent(), "the 403 of {$label}");
    }
});

it('refuses the knowledge search page and its component to Partner A for every needle in the query string, and lets the Admin search', function (): void {
    $needles = [...array_values(knowledgeCanaryAuditNeedles($this->canaryA)['titles']), ...array_values(knowledgeCanaryAuditNeedles($this->canaryB)['titles'])];

    // The control: the Admin opens the page with the title of the shared canary of client A and finds it.
    $this->actingAs($this->admin);

    $this->get(KnowledgeSearchPage::getUrl(['q' => $this->canaryA]))->assertOk()->assertSee($this->canaryA);

    knowledgeCanaryAuditActAs($this->partnerA);

    foreach ($needles as $needle) {
        $response = $this->get(KnowledgeSearchPage::getUrl(['q' => $needle]))->assertForbidden();

        knowledgeCanaryAuditAssertNoLeak((string) $response->getContent(), "the knowledge search page for [{$needle}]");

        Livewire::withQueryParams(['q' => $needle])->test(KnowledgeSearchPage::class)->assertForbidden();
    }
});

it('shows Partner A no knowledge result in the global search for any needle of either client, the panel opting no knowledge resource in', function (): void {
    $resources = [KnowledgeArticleResource::class, IncidentResource::class, IncidentPageResource::class, RetrospectiveResource::class, PartnerKnowledgeResource::class];

    foreach ($resources as $resource) {
        expect($resource::canGloballySearch())->toBeFalse("{$resource} must not be globally searchable");
    }

    // The control: the search reaches real data, since the Admin finds the project of the canary by its name.
    expect(str_contains(knowledgeCanaryAuditSearchText($this->admin, $this->canaryA), $this->canaryA))->toBeTrue('the Admin must find the canary project by its name');

    $knowledgeLabels = [];

    foreach (Filament::getResources() as $resource) {
        if ($resource::getModel() === KnowledgeArticle::class) {
            $knowledgeLabels[] = (string) $resource::getPluralModelLabel();
        }
    }

    $terms = [...knowledgeCanaryAuditNeedles($this->canaryA)['all'], ...knowledgeCanaryAuditNeedles($this->canaryB)['all'], 'CANARY'];

    foreach ($terms as $term) {
        $text = knowledgeCanaryAuditSearchText($this->partnerA, $term);

        knowledgeCanaryAuditAssertNoLeak($text, "the global search of Partner A for [{$term}]", strict: false);

        foreach ($knowledgeLabels as $label) {
            expect(str_contains($text, $label))->toBeFalse("the global search for [{$term}] must show no [{$label}] category");
        }
    }
});

it('answers a snapshot the Admin rendered, replayed by Partner A to mount the share, stop sharing or copy action, with 404 and no text', function (): void {
    $ids = knowledgeCanaryAuditArticleIds($this->canaryA);
    $screens = [
        'shared' => [ViewKnowledgeArticle::class, ['stopSharing', 'copyMarkdownForAi', 'copyMarkdownForAiConfirmed']],
        'unshared' => [ViewKnowledgeArticle::class, ['shareWithClient', 'copyMarkdownForAi', 'copyMarkdownForAiConfirmed']],
        'sensitive' => [ViewKnowledgeArticle::class, ['copyMarkdownForAi', 'copyMarkdownForAiConfirmed']],
        'incident' => [ViewIncident::class, ['copyMarkdownForAi', 'copyMarkdownForAiConfirmed']],
        'page' => [ViewIncidentPage::class, ['copyMarkdownForAi', 'copyMarkdownForAiConfirmed']],
        'retrospective' => [ViewRetrospective::class, ['copyMarkdownForAi', 'copyMarkdownForAiConfirmed']],
    ];

    foreach ($screens as $label => [$component, $actions]) {
        foreach ($actions as $action) {
            knowledgeCanaryAuditActAs($this->admin);

            $page = Livewire::test($component, ['record' => $ids[$label]]);

            knowledgeCanaryAuditActAs($this->partnerA);

            // A refused request carries no rendered html, so nothing of the article can reach the response.
            $page->mountAction($action)->assertNotFound()->assertDontSee('article_id:')->assertDontSee($this->canaryA);
        }
    }
});

it('refuses a forged share, stop sharing and export call of Partner A for every canary of both clients and changes nothing', function (): void {
    $articles = [...array_values(knowledgeCanaryAuditArticles($this->canaryA)), ...array_values(knowledgeCanaryAuditArticles($this->canaryB))];
    $ids = array_map(static fn (KnowledgeArticle $article): string => (string) $article->getKey(), $articles);
    $flags = static fn (): array => app(PartnerContext::class)->runAsSystem(
        static fn (): array => KnowledgeArticle::query()->withTrashed()->orderBy('id')->pluck('client_visible', 'id')->all(),
    );
    $activity = static fn (): int => app(PartnerContext::class)->runAsSystem(static fn (): int => Activity::query()->count());

    $before = $flags();
    $activityBefore = $activity();

    knowledgeCanaryAuditActAs($this->partnerA);

    foreach ([ShareArticle::class, StopSharingArticle::class] as $action) {
        foreach ($articles as $article) {
            expect(static fn () => app($action)->handle(test()->partnerA, $article))->toThrow(AuthorizationException::class);
        }
    }

    $export = app(ArticleMarkdownExport::class);

    foreach ([...$ids, '0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b', 'not-a-uuid'] as $id) {
        expect(static fn () => $export->handle(test()->partnerA, $id))->toThrow(ModelNotFoundException::class)
            ->and(static fn () => $export->handleAfterSensitiveWarning(test()->partnerA, $id))->toThrow(ModelNotFoundException::class);
    }

    expect($flags())->toBe($before)->and($activity())->toBe($activityBefore);

    // The control: the Admin exports the shared canary and an archived one; the sensitive one is refused by default and
    // exported only through the opt-in.
    $byLabel = knowledgeCanaryAuditArticles($this->canaryA);

    knowledgeCanaryAuditActAs($this->admin);

    expect($export->handle($this->admin, (string) $byLabel['shared']->getKey()))->toContain($this->canaryA)
        ->and($export->handle($this->admin, (string) $byLabel['archived']->getKey()))->toContain(CanaryRegistry::articleStateTitle('archived', $this->canaryA))
        ->and(static fn () => $export->handle(test()->admin, (string) $byLabel['sensitive']->getKey()))->toThrow(SensitiveArticleNotExportable::class)
        ->and($export->handleAfterSensitiveWarning($this->admin, (string) $byLabel['sensitive']->getKey()))->toContain(CanaryRegistry::articleStateTitle('sensitive', $this->canaryA));
});

it('denies Partner A the share and export abilities on every canary and lets it view only the shared one of client A', function (): void {
    $byLabelA = knowledgeCanaryAuditArticles($this->canaryA);
    $byLabelB = knowledgeCanaryAuditArticles($this->canaryB);

    // The control: the Admin may share and export, so every denial below is the Partner's alone.
    knowledgeCanaryAuditActAs($this->admin);

    foreach (['share', 'export', 'view'] as $ability) {
        expect(Gate::forUser($this->admin)->allows($ability, $byLabelA['shared']))->toBeTrue("the Admin must be allowed to {$ability}");
    }

    // The scoped query behind the view ability reads the signed-in user, so Partner A is signed in as well.
    knowledgeCanaryAuditActAs($this->partnerA);

    $gate = Gate::forUser($this->partnerA);

    foreach ([['A', $byLabelA], ['B', $byLabelB]] as [$side, $articles]) {
        foreach ($articles as $label => $article) {
            expect($gate->denies('share', $article))->toBeTrue("share, {$label} of client {$side}")
                ->and($gate->denies('export', $article))->toBeTrue("export, {$label} of client {$side}")
                ->and($gate->allows('view', $article))->toBe($side === 'A' && $label === 'shared', "view, {$label} of client {$side}");
        }
    }
});

it('refuses a Partner without a client and a user without a role with 403 on every knowledge surface, and sends a guest to the login', function (): void {
    $idsA = knowledgeCanaryAuditArticleIds($this->canaryA);
    $images = knowledgeCanaryAuditStoreImages();
    $sharedImage = KnowledgeAttachmentController::path((string) $images['a']['shared']->getKey());

    $surfaces = [
        'Znalosti list' => PartnerKnowledgeResource::getUrl(),
        'Znalosti detail' => PartnerKnowledgeResource::getUrl('view', ['record' => $idsA['shared']]),
        'image' => $sharedImage,
        'article view' => KnowledgeArticleResource::getUrl('view', ['record' => $idsA['shared']]),
        'incident view' => IncidentResource::getUrl('view', ['record' => $idsA['incident']]),
        'sub-page view' => IncidentPageResource::getUrl('view', ['record' => $idsA['page']]),
        'retrospective view' => RetrospectiveResource::getUrl('view', ['record' => $idsA['retrospective']]),
        'article list' => KnowledgeArticleResource::getUrl('index'),
        'knowledge search' => KnowledgeSearchPage::getUrl(['q' => $this->canaryA]),
    ];

    // The panel refuses an account without a role or without a client with 403 before any page can answer 404.
    foreach (['a Partner without a client' => Canary::partnerFor(null), 'a user without a role' => Canary::userWithoutRole($this->clientA)] as $who => $user) {
        knowledgeCanaryAuditActAs($user);

        foreach ($surfaces as $label => $url) {
            $response = $this->get($url)->assertForbidden();

            knowledgeCanaryAuditAssertNoLeak((string) $response->getContent(), "the 403 of {$label} for {$who}");
        }
    }

    // A guest: the guards are forgotten, so no signed-in user is left over.
    Auth::forgetGuards();

    foreach ($surfaces as $label => $url) {
        $this->get($url)->assertRedirectContains('/admin/login');
    }
});

it('declares the Partner knowledge screen, the share and export rows and the article and image channels the way the audit walks them', function (): void {
    $panel = PartnerMatrix::panelClasses()[PartnerKnowledgeResource::class] ?? [];
    $rows = PartnerMatrix::abilityRows();
    $abilities = PartnerMatrix::partnerAbilities()[KnowledgeArticle::class]['records'];
    $channels = ChannelMatrix::entities();

    expect($panel['partner'] ?? null)->toBeTrue()
        ->and($panel['admin'] ?? null)->toBeFalse();

    foreach (['share', 'export'] as $ability) {
        foreach (['own_visible', 'own_hidden', 'foreign'] as $state) {
            expect(array_key_exists("KnowledgeArticle {$ability} {$state}", $rows))->toBeTrue("the matrix must declare {$ability} on {$state}")
                ->and($abilities[$ability][$state])->toBeFalse("a Partner must be refused {$ability} on {$state}");
        }
    }

    expect($channels[KnowledgeArticle::class]['ui'])->toBe('foreign')
        ->and($channels[KnowledgeArticleImage::class]['ui'])->toBe('foreign')
        ->and($channels[KnowledgeArticleImage::class]['downloads'])->toBe('foreign')
        ->and($channels[KnowledgeArticle::class]['search'])->toBe('none')
        ->and($channels[KnowledgeArticle::class]['api'])->toBe('none');
});
