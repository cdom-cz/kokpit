<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The share switch on the view screen of an article (SHARE-01, SEC-04, D-01 to D-03, D-05): the header actions Sdílet
 * s klientem and Ukončit sdílení, their dialogs, the shared state on the screen and in the list, and the archive and
 * restore wording. Every name is fictional. Helpers carry the prefix `shareActionScreen`, because Pest loads every test
 * file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read or change what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function shareActionScreenSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A client with a fictional name.
 */
function shareActionScreenClient(string $name = 'Example Client s.r.o.'): Client
{
    return shareActionScreenSystem(static fn (): Client => Client::factory()->create(['name' => $name]));
}

/**
 * A general article linked to the client, not shared.
 *
 * @param  array<string, mixed>  $attributes  column overrides
 */
function shareActionScreenArticle(Client $client, array $attributes = []): KnowledgeArticle
{
    return KnowledgeFixtures::article([
        'title' => 'Example shareable article',
        'client_id' => $client->getKey(),
        ...$attributes,
    ]);
}

/**
 * The stored article row, archived ones included.
 */
function shareActionScreenRow(string $id): KnowledgeArticle
{
    return shareActionScreenSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The names of the visible header actions the page renders, in order.
 *
 * @return list<string>
 */
function shareActionScreenHeader(Testable $page): array
{
    return collect($page->instance()->getCachedHeaderActions())
        ->filter(static fn ($action): bool => $action instanceof Action && $action->isVisible())
        ->map(static fn (Action $action): string => (string) $action->getName())
        ->values()
        ->all();
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

it('shares a qualifying article from its view screen after a dialog that names the client', function (): void {
    $client = shareActionScreenClient();
    $article = shareActionScreenArticle($client);

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionVisible('shareWithClient')
        ->assertActionHasLabel('shareWithClient', 'Sdílet s klientem')
        ->mountAction('shareWithClient')
        ->assertMountedActionModalSee(['Sdílet článek s klientem?', 'Example Client s.r.o.', 'tak, jak je teď'])
        ->callMountedAction()
        ->assertNotified('Článek je sdílený s klientem');

    expect(shareActionScreenRow($article->getKey())->client_visible)->toBeTrue();
});

it('puts the share action after the edit button and before the archive button', function (): void {
    $article = shareActionScreenArticle(shareActionScreenClient());

    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()]);

    expect(shareActionScreenHeader($page))->toBe(['edit', 'shareWithClient', 'archive']);
});

it('does not offer the share action to a Partner, a Partner without a client or a user without a role', function (): void {
    $client = shareActionScreenClient();
    $article = shareActionScreenArticle($client);

    foreach ([Canary::partnerFor($client->getKey()), Canary::partnerFor(null), Canary::userWithoutRole(null)] as $user) {
        $this->actingAs($user);

        expect(KnowledgeArticleResource::shareAction()->record($article)->isVisible())->toBeFalse();
    }
});
