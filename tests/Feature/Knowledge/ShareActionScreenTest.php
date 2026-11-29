<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPage;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListKnowledgeArticles;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Cancel;
use Illuminate\Contracts\Pagination\Paginator;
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

it('hides the share action for an article without a client, a sensitive one and an archived one, and hides stop sharing for each', function (): void {
    $client = shareActionScreenClient();

    $cases = [
        KnowledgeFixtures::article(['title' => 'Example article without a client']),
        shareActionScreenArticle($client, ['sensitive' => true]),
        KnowledgeFixtures::archived(['title' => 'Example archived article', 'client_id' => $client->getKey()]),
    ];

    foreach ($cases as $article) {
        Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
            ->assertActionHidden('shareWithClient')
            ->assertActionHidden('stopSharing');
    }
});

it('hides the share action on the screens of an incident hub, an incident sub-page and a retrospective', function (): void {
    $client = shareActionScreenClient();
    $hub = KnowledgeFixtures::incident(['client_id' => $client->getKey()]);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview);
    $project = shareActionScreenSystem(static fn () => app(CreateProject::class)->handle($client, [
        'name' => 'Example web',
        'key' => 'WEB',
        'billing_type' => 'hourly',
    ]));
    $retrospective = KnowledgeFixtures::retrospective($project);

    Livewire::test(ViewIncident::class, ['record' => $hub->getKey()])
        ->assertActionHidden('shareWithClient')
        ->assertActionHidden('stopSharing');

    Livewire::test(ViewIncidentPage::class, ['record' => $page->getKey()])
        ->assertActionHidden('shareWithClient')
        ->assertActionHidden('stopSharing');

    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getRouteKey()])
        ->assertActionDoesNotExist('shareWithClient')
        ->assertActionDoesNotExist('stopSharing');
});

it('shows the shared state in place after sharing and removes it after stopping', function (): void {
    $client = shareActionScreenClient();
    $article = shareActionScreenArticle($client);

    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionVisible('shareWithClient')
        ->assertActionHidden('stopSharing')
        ->assertDontSee('Sdíleno s klientem')
        ->callAction('shareWithClient')
        ->assertSee('Sdíleno s klientem')
        ->assertActionHidden('shareWithClient')
        ->assertActionVisible('stopSharing')
        ->assertActionHasLabel('stopSharing', 'Ukončit sdílení');

    expect(shareActionScreenHeader($page))->toBe(['edit', 'stopSharing', 'archive']);

    $page->mountAction('stopSharing')
        ->assertMountedActionModalSee(['Ukončit sdílení článku?', 'Example Client s.r.o.', 'Sdílení můžete kdykoli zapnout znovu.'])
        ->callMountedAction()
        ->assertNotified('Sdílení článku bylo ukončeno')
        ->assertDontSee('Sdíleno s klientem')
        ->assertActionVisible('shareWithClient')
        ->assertActionHidden('stopSharing');

    expect(shareActionScreenRow($article->getKey())->client_visible)->toBeFalse();
});

it('does not style the stop-sharing action as destructive', function (): void {
    $article = shareActionScreenArticle(shareActionScreenClient(), ['client_visible' => true]);

    $action = KnowledgeArticleResource::stopSharingAction()->record($article);

    expect($action->getColor())->toBe('gray')
        ->and($action->isVisible())->toBeTrue();
});

it('writes nothing and sends a danger notification when the article was marked sensitive after the dialog was rendered', function (): void {
    $client = shareActionScreenClient();
    $article = shareActionScreenArticle($client);
    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()]);

    // The screen holds this instance: unshared and not sensitive, so the action is offered and runs.
    $stale = shareActionScreenRow($article->getKey());

    shareActionScreenSystem(static function () use ($article): void {
        KnowledgeArticle::query()->whereKey($article->getKey())->firstOrFail()->forceFill(['sensitive' => true])->save();
    });

    $action = KnowledgeArticleResource::shareAction()->livewire($page->instance())->record($stale);

    try {
        $action->call();
    } catch (Cancel) {
        // The action cancels itself after the notification.
    }

    Notification::assertNotified('Sdílení se nepodařilo zapnout');

    expect(shareActionScreenRow($article->getKey())->client_visible)->toBeFalse();
});

it('writes nothing and sends a danger notification when the article was archived after the dialog was rendered', function (): void {
    $client = shareActionScreenClient();
    $article = shareActionScreenArticle($client);
    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()]);
    $stale = shareActionScreenRow($article->getKey());

    shareActionScreenSystem(static function () use ($article): void {
        KnowledgeArticle::query()->whereKey($article->getKey())->firstOrFail()->delete();
    });

    $action = KnowledgeArticleResource::shareAction()->livewire($page->instance())->record($stale);

    try {
        $action->call();
    } catch (Cancel) {
        // The action cancels itself after the notification.
    }

    Notification::assertNotified('Sdílení se nepodařilo zapnout');

    expect(shareActionScreenRow($article->getKey())->client_visible)->toBeFalse();
});

it('warns and writes nothing when a shared article was archived after the stop dialog was rendered', function (): void {
    $client = shareActionScreenClient();
    $article = shareActionScreenArticle($client, ['client_visible' => true]);
    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()]);
    $stale = shareActionScreenRow($article->getKey());

    shareActionScreenSystem(static function () use ($article): void {
        KnowledgeArticle::query()->whereKey($article->getKey())->firstOrFail()->delete();
    });

    $action = KnowledgeArticleResource::stopSharingAction()->livewire($page->instance())->record($stale);

    try {
        $action->call();
    } catch (Cancel) {
        // The action cancels itself after the notification.
    }

    Notification::assertNotified('Článek byl mezitím archivován');

    expect(shareActionScreenRow($article->getKey())->client_visible)->toBeTrue();
});

it('shows the shared icon with its tooltip for a shared row and nothing for an unshared row', function (): void {
    $client = shareActionScreenClient();
    $shared = shareActionScreenArticle($client, ['title' => 'Example shared article', 'client_visible' => true]);
    $unshared = shareActionScreenArticle($client, ['title' => 'Example unshared article']);

    $component = Livewire::test(ListKnowledgeArticles::class)
        ->assertCanSeeTableRecords([$shared, $unshared])
        ->assertTableColumnStateSet('client_visible', true, $shared)
        ->assertTableColumnStateSet('client_visible', false, $unshared);

    $column = $component->instance()->getTable()->getColumn('client_visible');
    $loaded = $component->instance()->getTableRecords();
    $records = $loaded instanceof Paginator ? collect($loaded->items()) : collect($loaded);

    expect($column?->getLabel())->toBe('Sdíleno')
        ->and($column?->record($shared)->getTooltip())->toBe('Sdíleno s klientem')
        ->and($column?->record($unshared)->getTooltip())->toBeNull()
        ->and($records->firstWhere('id', $shared->getKey())?->client_visible)->toBeTrue()
        ->and($records->firstWhere('id', $unshared->getKey())?->client_visible)->toBeFalse();
});

it('warns in the archive dialog of a shared article that the client stops seeing it, and keeps the old text for an unshared one', function (): void {
    $client = shareActionScreenClient();
    $shared = shareActionScreenArticle($client, ['client_visible' => true]);
    $unshared = shareActionScreenArticle($client, ['title' => 'Example unshared article']);

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $shared->getRouteKey()])
        ->mountAction('archive')
        ->assertMountedActionModalSee(['Archivovaný článek zmizí ze seznamu', 'Klient ho po archivaci přestane vidět.']);

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $unshared->getRouteKey()])
        ->mountAction('archive')
        ->assertMountedActionModalSee('Archivovaný článek zmizí ze seznamu')
        ->assertMountedActionModalDontSee('Klient ho po archivaci přestane vidět.');
});

it('asks for confirmation before restoring a shared article, keeps the flag and shows it to the Partner again', function (): void {
    $client = shareActionScreenClient();
    $article = KnowledgeFixtures::archived([
        'title' => 'Example shared archived article',
        'client_id' => $client->getKey(),
        'client_visible' => true,
    ]);

    expect(KnowledgeArticleResource::restoreAction()->record($article)->isConfirmationRequired())->toBeTrue();

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('restore')
        ->assertMountedActionModalSee(['Obnovit článek?', 'Po obnovení ho Partner klienta hned zase uvidí.'])
        ->callMountedAction()
        ->assertNotified('Článek byl obnoven');

    $stored = shareActionScreenRow($article->getKey());

    expect($stored->trashed())->toBeFalse()
        ->and($stored->client_visible)->toBeTrue();

    $this->actingAs(Canary::partnerFor($client->getKey()));

    expect(KnowledgeArticle::query()->whereKey($article->getKey())->exists())->toBeTrue();
});

it('restores an unshared archived article without a dialog', function (): void {
    $article = KnowledgeFixtures::archived([
        'title' => 'Example unshared archived article',
        'client_id' => shareActionScreenClient()->getKey(),
    ]);

    expect(KnowledgeArticleResource::restoreAction()->record($article)->isConfirmationRequired())->toBeFalse();

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->callAction('restore')
        ->assertNotified('Článek byl obnoven');

    expect(shareActionScreenRow($article->getKey())->trashed())->toBeFalse();
});

it('says on the edit screen of a shared article that a save can end the sharing, and says nothing for an unshared one', function (): void {
    $client = shareActionScreenClient();
    $shared = shareActionScreenArticle($client, ['title' => 'Example shared article', 'client_visible' => true]);
    $unshared = shareActionScreenArticle($client, ['title' => 'Example unshared article']);

    Livewire::test(EditKnowledgeArticle::class, ['record' => $shared->getRouteKey()])
        ->assertSee('Citlivý článek nepůjde sdílet s klientem')
        ->assertSee('Článek je sdílený s klientem. Označením jako citlivý se sdílení ukončí.')
        ->assertSee('Článek je sdílený s klientem. Změna nebo odebrání klienta sdílení ukončí.');

    Livewire::test(EditKnowledgeArticle::class, ['record' => $unshared->getRouteKey()])
        ->assertSee('Citlivý článek nepůjde sdílet s klientem')
        ->assertDontSee('Označením jako citlivý se sdílení ukončí.')
        ->assertDontSee('Změna nebo odebrání klienta sdílení ukončí.');
});

it('words the access reason of the Admin resource without naming a later phase', function (): void {
    $attributes = (new ReflectionClass(KnowledgeArticleResource::class))->getAttributes(AccessRule::class);
    $reason = $attributes === [] ? '' : $attributes[0]->newInstance()->reason;

    expect($reason)->toContain('a Partner reads only the shared ones')
        ->and($reason)->not->toContain('Phase 23');
});
