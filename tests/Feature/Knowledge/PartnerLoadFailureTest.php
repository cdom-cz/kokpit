<?php

declare(strict_types=1);

use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Canary;

/*
 * The load-failure state (Phase 23, UI-SPEC "Load failure", PD-23-13, D-18, T-23-19): a server error (500 or 503)
 * shows one generic Czech page with a retry link and nothing of the failure, for every account (the view is
 * app-wide), while the not-visible case of a Partner stays the standard 404 and never shows that copy. The failures
 * are two test-only routes inside the `web` group, registered by the test itself. Every text is fictional. Helpers
 * carry the prefix `partnerLoadFailure`, because Pest loads every test file into one namespace.
 */

const PARTNER_LOAD_FAILURE_MESSAGE = 'Example failure detail';
const PARTNER_LOAD_FAILURE_HEADING = 'Stránku se nepodařilo načíst';
const PARTNER_LOAD_FAILURE_RETRY = 'Zkusit znovu';

/**
 * Registers the two failing routes in the `web` group and returns their paths: one throws a RuntimeException with a
 * fictional message, one aborts with 503. The debug flag is off, so the framework renders the error views.
 *
 * @return array{throws: string, unavailable: string}
 */
function partnerLoadFailureRoutes(): array
{
    config()->set('app.debug', false);

    $throws = '/example-load-failure-'.Str::lower(Str::random(8)).'/throws';
    $unavailable = '/example-load-failure-'.Str::lower(Str::random(8)).'/unavailable';

    Route::middleware('web')->get($throws, static function (): never {
        throw new RuntimeException(PARTNER_LOAD_FAILURE_MESSAGE);
    });
    Route::middleware('web')->get($unavailable, static function (): never {
        abort(503);
    });

    return ['throws' => $throws, 'unavailable' => $unavailable];
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('renders the Czech load-failure page with a retry link for a server error of a Partner, naming nothing of the failure', function (): void {
    $paths = partnerLoadFailureRoutes();

    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    $response = $this->get($paths['throws']);

    $response->assertStatus(500)
        ->assertSee(PARTNER_LOAD_FAILURE_HEADING, false)
        ->assertSee(__('knowledge.partner.load_failed.body'), false)
        ->assertSee(PARTNER_LOAD_FAILURE_RETRY, false)
        ->assertSee('<a href="" target="_top">', false)
        ->assertDontSee(PARTNER_LOAD_FAILURE_MESSAGE, false)
        ->assertDontSee('RuntimeException', false)
        ->assertDontSee($paths['throws'], false);
});

it('renders the same page for a 503', function (): void {
    $paths = partnerLoadFailureRoutes();

    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    $this->get($paths['unavailable'])
        ->assertStatus(503)
        ->assertSee(PARTNER_LOAD_FAILURE_HEADING, false)
        ->assertSee(PARTNER_LOAD_FAILURE_RETRY, false)
        ->assertDontSee($paths['unavailable'], false);
});

it('gives the Admin the same page for a server error, because the view is app-wide', function (): void {
    $paths = partnerLoadFailureRoutes();

    $this->actingAs(Canary::admin());

    $this->get($paths['throws'])
        ->assertStatus(500)
        ->assertSee(PARTNER_LOAD_FAILURE_HEADING, false)
        ->assertSee(PARTNER_LOAD_FAILURE_RETRY, false)
        ->assertDontSee(PARTNER_LOAD_FAILURE_MESSAGE, false)
        ->assertDontSee('RuntimeException', false);
});

it('keeps the standard 404 for a Partner view URL of an unknown article, never showing the load-failure copy', function (): void {
    config()->set('app.debug', false);

    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    $this->get(PartnerKnowledgeResource::getUrl('view', ['record' => (string) Str::uuid()]))
        ->assertNotFound()
        ->assertDontSee(PARTNER_LOAD_FAILURE_HEADING, false)
        ->assertDontSee(PARTNER_LOAD_FAILURE_RETRY, false);
});
