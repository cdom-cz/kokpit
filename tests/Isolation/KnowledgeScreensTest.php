<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\RestoreArticle;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\RelationManagers\KnowledgeArticleHistoryRelationManager;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The Admin knowledge screens are closed to a Partner (ROADMAP success criterion 5): no Admin navigation group, no
 * Admin entry (the Partner of a client has only the one ungrouped Znalosti item of Phase 23, which opens the Partner
 * screens, not these), and a 403 (not a 404) on the list, the create URL, every view URL (an archived article included) and the
 * edit URL of an active and of an archived article. Each refusal is
 * paired with the Admin opening the same URL, and a guest is sent to the login page. Every text is fictional.
 */

/**
 * The URLs of the knowledge screens for an active and an archived article.
 *
 * @return array<string, string>
 */
function knowledgeScreensUrls(): array
{
    $active = KnowledgeFixtures::article(['title' => 'Example active article', 'body_md' => 'Example active body']);
    $archived = KnowledgeFixtures::archived(['title' => 'Example archived article', 'body_md' => 'Example archived body']);

    return [
        'list' => KnowledgeArticleResource::getUrl('index'),
        'create' => KnowledgeArticleResource::getUrl('create'),
        'view of an active article' => KnowledgeArticleResource::getUrl('view', ['record' => $active->getKey()]),
        'view of an archived article' => KnowledgeArticleResource::getUrl('view', ['record' => $archived->getKey()]),
        'edit of an active article' => KnowledgeArticleResource::getUrl('edit', ['record' => $active->getKey()]),
        'versions of an active article' => KnowledgeArticleResource::getUrl('versions', ['record' => $active->getKey()]),
        'versions of an archived article' => KnowledgeArticleResource::getUrl('versions', ['record' => $archived->getKey()]),
        'version 1 of an active article' => KnowledgeArticleResource::getUrl('version', ['record' => $active->getKey(), 'version' => 1]),
        'version 1 of an archived article' => KnowledgeArticleResource::getUrl('version', ['record' => $archived->getKey(), 'version' => 1]),
        'compare of an active article' => KnowledgeArticleResource::getUrl('compare', ['record' => $active->getKey()]),
        'compare of an archived article' => KnowledgeArticleResource::getUrl('compare', ['record' => $archived->getKey()]),
    ];
}

/**
 * Every label of the navigation of the signed-in user: the groups and their items.
 *
 * @return list<string>
 */
function knowledgeScreensNavigationLabels(): array
{
    $labels = [];

    foreach (Filament::getNavigation() as $group) {
        $label = $group->getLabel();
        $labels[] = $label instanceof Htmlable ? $label->toHtml() : (string) $label;

        foreach ($group->getItems() as $item) {
            $itemLabel = $item->getLabel();
            $labels[] = $itemLabel instanceof Htmlable ? $itemLabel->toHtml() : (string) $itemLabel;
        }
    }

    return $labels;
}

/**
 * Every navigation item of the signed-in user with the label of its group ('' for an item outside every group), so a
 * group label and an item label are told apart: the Admin group and the Partner item share the word Znalosti.
 *
 * @return list<array{group: string, item: string}>
 */
function knowledgeScreensNavigationEntries(): array
{
    $entries = [];

    foreach (Filament::getNavigation() as $group) {
        $label = $group->getLabel();
        $groupLabel = $label instanceof Htmlable ? $label->toHtml() : (string) ($label ?? '');

        foreach ($group->getItems() as $item) {
            $itemLabel = $item->getLabel();
            $entries[] = ['group' => $groupLabel, 'item' => $itemLabel instanceof Htmlable ? $itemLabel->toHtml() : (string) $itemLabel];
        }
    }

    return $entries;
}

/**
 * The labels of the navigation groups of the signed-in user (an unlabelled group is left out).
 *
 * @return list<string>
 */
function knowledgeScreensNavigationGroupLabels(): array
{
    $groups = [];

    foreach (Filament::getNavigation() as $group) {
        $label = $group->getLabel();
        $text = $label instanceof Htmlable ? $label->toHtml() : (string) ($label ?? '');

        if ($text !== '') {
            $groups[] = $text;
        }
    }

    return $groups;
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('gives a Partner of a client the one ungrouped Znalosti item and nothing of the Admin knowledge menu', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    $entries = knowledgeScreensNavigationEntries();
    $items = array_column($entries, 'item');
    $ungrouped = array_column(array_filter($entries, static fn (array $entry): bool => $entry['group'] === ''), 'item');

    // The Phase 23 Partner entry: exactly one item labelled Znalosti, outside every group (D-07).
    expect(array_values(array_filter($items, static fn (string $label): bool => $label === 'Znalosti')))->toHaveCount(1)
        ->and(array_values(array_filter($ungrouped, static fn (string $label): bool => $label === 'Znalosti')))->toHaveCount(1)
        // No Admin knowledge group and none of the four Admin entries.
        ->and(in_array('Znalosti', knowledgeScreensNavigationGroupLabels(), true))->toBeFalse()
        ->and($items)->not->toContain('Obecné znalosti')
        ->and($items)->not->toContain('Incidenty')
        ->and($items)->not->toContain('Retrospektivy')
        ->and($items)->not->toContain('Hledání');
});

it('gives a Partner without a client no Znalosti item and no knowledge entry in the menu', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    $items = array_column(knowledgeScreensNavigationEntries(), 'item');

    expect(in_array('Znalosti', knowledgeScreensNavigationGroupLabels(), true))->toBeFalse()
        ->and(in_array('Znalosti', $items, true))->toBeFalse()
        ->and($items)->not->toContain('Obecné znalosti')
        ->and($items)->not->toContain('Incidenty')
        ->and($items)->not->toContain('Retrospektivy')
        ->and($items)->not->toContain('Hledání');
});

it('gives the Admin the Znalosti group with the General knowledge entry', function (): void {
    $this->actingAs(Canary::admin());

    expect(knowledgeScreensNavigationLabels())->toContain('Znalosti')
        ->and(knowledgeScreensNavigationLabels())->toContain('Obecné znalosti');
});

it('answers a Partner with 403 on the list, the create URL and every view, history and compare URL while the Admin opens them', function (): void {
    $urls = knowledgeScreensUrls();

    $this->actingAs(Canary::admin());

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }

    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('answers a Partner with 403 on the edit URL of an archived article too, while the Admin gets 404 there', function (): void {
    $archived = KnowledgeFixtures::archived(['title' => 'Example archived article', 'body_md' => 'Example archived body']);
    $url = KnowledgeArticleResource::getUrl('edit', ['record' => $archived->getKey()]);

    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));
    $this->get($url)->assertForbidden();

    $this->actingAs(Canary::partnerFor(null));
    $this->get($url)->assertForbidden();

    // An archived article is read-only: restore it first.
    $this->actingAs(Canary::admin());
    $this->get($url)->assertNotFound();
});

it('answers a Partner without a client with 403 on every knowledge URL', function (): void {
    $urls = knowledgeScreensUrls();

    $this->actingAs(Canary::partnerFor(null));

    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('sends a guest to the login page from every knowledge URL', function (): void {
    foreach (knowledgeScreensUrls() as $url) {
        $this->get($url)->assertRedirectContains('/admin/login');
    }
});

it('shows a Partner no text of an article even when asking for the view URL of the article of the own client', function (): void {
    [$clientA] = Canary::twoClients();
    $article = KnowledgeFixtures::article(['title' => Canary::canary('knowledge_screen'), 'body_md' => Canary::canary('knowledge_body'), 'client_id' => $clientA]);

    $this->actingAs(Canary::partnerFor($clientA));

    $content = (string) $this->get(KnowledgeArticleResource::getUrl('view', ['record' => $article->getKey()]))->assertForbidden()->getContent();

    expect($content)->not->toContain(Canary::canary('knowledge_screen'))
        ->and($content)->not->toContain(Canary::canary('knowledge_body'));
});

it('shows a Partner no text of an article on its versions, version and compare URLs, even for the own client', function (): void {
    [$clientA] = Canary::twoClients();
    $article = KnowledgeFixtures::article(['title' => Canary::canary('knowledge_version_screen'), 'body_md' => Canary::canary('knowledge_version_body'), 'client_id' => $clientA, 'version_no' => 2]);

    $this->actingAs(Canary::partnerFor($clientA));

    $urls = [
        KnowledgeArticleResource::getUrl('versions', ['record' => $article->getKey()]),
        KnowledgeArticleResource::getUrl('version', ['record' => $article->getKey(), 'version' => 1]),
        KnowledgeArticleResource::getUrl('compare', ['record' => $article->getKey(), 'from' => 1, 'to' => 2]),
    ];

    foreach ($urls as $url) {
        $content = (string) $this->get($url)->assertForbidden()->getContent();

        expect($content)->not->toContain(Canary::canary('knowledge_version_screen'))
            ->and($content)->not->toContain(Canary::canary('knowledge_version_body'));
    }
});

it('answers a Partner with 403 on the compare and version URLs of an article that does not exist, before any lookup', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    $missing = '00000000-0000-7000-8000-000000000000';

    $this->get(KnowledgeArticleResource::getUrl('compare', ['record' => $missing]))->assertForbidden();
    $this->get(KnowledgeArticleResource::getUrl('version', ['record' => $missing, 'version' => 1]))->assertForbidden();
    $this->get(KnowledgeArticleResource::getUrl('version', ['record' => $missing, 'version' => 'abc']))->assertForbidden();
});

/**
 * What a refused archive or restore must leave untouched: the activity rows and the archived state of both articles.
 *
 * @return array{activity: int, archived: list<string>}
 */
function knowledgeScreensState(): array
{
    return app(PartnerContext::class)->runAsSystem(static fn (): array => [
        'activity' => Activity::query()->count(),
        'archived' => KnowledgeArticle::query()->onlyTrashed()->orderBy('title')->pluck('title')->all(),
    ]);
}

it('refuses ArchiveArticle and RestoreArticle to a Partner and to a user without a role and changes nothing', function (): void {
    $admin = Canary::admin();
    [$clientA] = Canary::twoClients();
    $actors = [
        'partner' => Canary::partnerFor($clientA),
        'roleless' => Canary::userWithoutRole(null),
    ];
    $active = KnowledgeFixtures::article(['title' => 'Example active article']);
    $archived = KnowledgeFixtures::archived(['title' => 'Example archived article']);
    $state = knowledgeScreensState();

    foreach ($actors as $actor) {
        expect(fn () => app(ArchiveArticle::class)->handle($actor, $active))->toThrow(AuthorizationException::class)
            ->and(fn () => app(RestoreArticle::class)->handle($actor, $archived))->toThrow(AuthorizationException::class)
            ->and(knowledgeScreensState())->toBe($state);
    }

    // The Admin does both on the same articles; the scoped queries read the authenticated user.
    $this->actingAs($admin);
    app(ArchiveArticle::class)->handle($admin, $active);
    app(RestoreArticle::class)->handle($admin, $archived);

    expect(knowledgeScreensState()['archived'])->toBe(['Example active article']);
});

it('does not admit a Partner to the history of an article', function (): void {
    $article = KnowledgeFixtures::article(['title' => 'Example history article']);

    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    expect(KnowledgeArticleHistoryRelationManager::canViewForRecord($article, ViewKnowledgeArticle::class))->toBeFalse();

    $this->actingAs(Canary::admin());

    expect(KnowledgeArticleHistoryRelationManager::canViewForRecord($article, ViewKnowledgeArticle::class))->toBeTrue();
});
