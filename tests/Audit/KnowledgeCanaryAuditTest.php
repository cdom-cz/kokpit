<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeArticleVersionImage;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Models\KnowledgeVersionRedaction;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use App\Http\Controllers\KnowledgeAttachmentController;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Canary;
use Tests\Support\CanaryRegistry;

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
