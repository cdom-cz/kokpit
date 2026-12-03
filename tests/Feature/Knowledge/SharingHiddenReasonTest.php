<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\SharingHiddenReason;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewArticleVersion;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Sharing stays allowed while the Partner cannot see the article, and the screens say why (Phase 23 review WR-01): the
 * share dialog, the two restore confirmations and the shared badge name a hidden or archived linked project or an
 * archived client. Every name is fictional. Helpers carry the prefix `sharingHidden`, because Pest loads every test
 * file into one namespace.
 */

/**
 * Runs the callback without the Partner scope.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function sharingHiddenSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A client and a project of it in one of the four states: `visible`, `project_hidden`, `project_archived` or
 * `client_archived` (the project of the last one is visible, so only the client hides it).
 *
 * @return array{0: Client, 1: Project}
 */
function sharingHiddenScene(string $state): array
{
    return sharingHiddenSystem(static function () use ($state): array {
        $client = Client::factory()->create(['name' => 'Example Client s.r.o.']);
        $project = Project::factory()->create(['client_id' => $client->getKey(), 'client_visible' => $state !== 'project_hidden']);

        if ($state === 'project_archived') {
            $project->delete();
        }

        if ($state === 'client_archived') {
            Client::query()->whereKey($client->getKey())->firstOrFail()->delete();
        }

        return [$client, $project];
    });
}

dataset('sharing hidden states', [
    'hidden project' => ['project_hidden', 'propojený projekt není viditelný pro klienta'],
    'archived project' => ['project_archived', 'propojený projekt je archivovaný'],
    'archived client' => ['client_archived', 'klient je archivovaný'],
]);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

it('names the reason that the Partner scope hides the article for', function (string $state, string $label): void {
    [$client, $project] = sharingHiddenScene($state);
    $article = KnowledgeFixtures::shared($client->getKey(), ['project_id' => $project->getKey()]);

    $reason = SharingHiddenReason::of($article);

    expect($reason?->value)->toBe($state)
        ->and($reason?->label())->toBe($label);

    // The reason agrees with the scope: the Partner really does not see the article.
    $this->actingAs(Canary::partnerFor($client->getKey()));

    expect(KnowledgeArticle::query()->whereKey($article->getKey())->exists())->toBeFalse();
})->with('sharing hidden states');

it('names no reason for a visible project, for no project or for an article without a client', function (): void {
    [$client, $project] = sharingHiddenScene('visible');
    $withProject = KnowledgeFixtures::shared($client->getKey(), ['project_id' => $project->getKey()]);
    $withoutProject = KnowledgeFixtures::shared($client->getKey());

    expect(SharingHiddenReason::of($withProject))->toBeNull()
        ->and(SharingHiddenReason::of($withoutProject))->toBeNull()
        ->and(SharingHiddenReason::of(KnowledgeFixtures::article()))->toBeNull();

    $this->actingAs(Canary::partnerFor($client->getKey()));

    expect(KnowledgeArticle::query()->count())->toBe(2);
});

it('says the reason in the share dialog, still shares the article and says it in the badge', function (string $state, string $label): void {
    [$client, $project] = sharingHiddenScene($state);
    $article = KnowledgeFixtures::article(['client_id' => $client->getKey(), 'project_id' => $project->getKey()]);

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('shareWithClient')
        ->assertMountedActionModalSee('Sdílení se zapne, ale Partner klienta Example Client s.r.o. článek zatím neuvidí: '.$label.'.')
        ->assertMountedActionModalDontSee('tak, jak je teď')
        ->callMountedAction()
        ->assertNotified('Článek je sdílený s klientem')
        ->assertSee('Sdíleno s klientem, zatím ho nevidí: '.$label);

    expect(sharingHiddenSystem(static fn (): bool => KnowledgeArticle::query()->findOrFail($article->getKey())->client_visible))->toBeTrue();
})->with('sharing hidden states');

it('keeps the plain dialog and badge while nothing hides the article', function (): void {
    [$client, $project] = sharingHiddenScene('visible');
    $article = KnowledgeFixtures::article(['client_id' => $client->getKey(), 'project_id' => $project->getKey()]);

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('shareWithClient')
        ->assertMountedActionModalSee('tak, jak je teď')
        ->assertMountedActionModalDontSee('zatím neuvidí')
        ->callMountedAction()
        ->assertSee('Sdíleno s klientem')
        ->assertDontSee('zatím ho nevidí');
});

it('says the reason in the confirmation of restoring a shared article from the archive', function (string $state, string $label): void {
    [$client, $project] = sharingHiddenScene($state);
    $article = KnowledgeFixtures::archived([
        'client_id' => $client->getKey(),
        'project_id' => $project->getKey(),
        'client_visible' => true,
    ]);

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('restore')
        ->assertMountedActionModalSee('Ani po obnovení ho Partner klienta zatím neuvidí: '.$label.'.')
        ->assertMountedActionModalDontSee('hned zase uvidí');
})->with('sharing hidden states');

it('says the reason in the version restore confirmation of a shared article', function (string $state, string $label): void {
    [$client, $project] = sharingHiddenScene($state);
    $article = KnowledgeFixtures::articleWithVersions([
        ['title' => 'Example old title', 'body' => 'Example old body'],
        ['title' => 'Example new title', 'body' => 'Example new body'],
    ], ['client_id' => $client->getKey(), 'project_id' => $project->getKey(), 'client_visible' => true]);

    Livewire::test(ViewArticleVersion::class, ['record' => $article->getKey(), 'version' => '1'])
        ->mountAction('restoreVersion')
        ->assertMountedActionModalSee('Článek je sdílený s klientem, ale Partner ho zatím nevidí: '.$label.'.');
})->with('sharing hidden states');

it('adds nothing to the version restore confirmation of a visible shared article or of an unshared one', function (): void {
    [$client, $project] = sharingHiddenScene('visible');
    [$hiddenClient, $hiddenProject] = sharingHiddenScene('project_hidden');
    $versions = [
        ['title' => 'Example old title', 'body' => 'Example old body'],
        ['title' => 'Example new title', 'body' => 'Example new body'],
    ];
    $visible = KnowledgeFixtures::articleWithVersions($versions, ['client_id' => $client->getKey(), 'project_id' => $project->getKey(), 'client_visible' => true]);
    $unshared = KnowledgeFixtures::articleWithVersions($versions, ['client_id' => $hiddenClient->getKey(), 'project_id' => $hiddenProject->getKey()]);

    foreach ([$visible, $unshared] as $article) {
        Livewire::test(ViewArticleVersion::class, ['record' => $article->getKey(), 'version' => '1'])
            ->mountAction('restoreVersion')
            ->assertMountedActionModalSee('Žádná verze se nesmaže.')
            ->assertMountedActionModalDontSee('zatím nevidí');
    }
});
