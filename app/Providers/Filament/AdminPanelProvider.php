<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Auth\EditProfile;
use App\Filament\Pages\Auth\AcceptInvitation;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Dashboard;
use App\Http\Controllers\CashReceiptPdfController;
use App\Http\Controllers\DocumentArchiveFileController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\KnowledgeAttachmentController;
use App\Http\Middleware\EnsureAdminHasTwoFactor;
use App\Http\Middleware\SetNoReferrerPolicy;
use App\Support\InitialsAvatarProvider;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Tests\Support\Filament\CanaryRecordResource;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $this->configure($panel);

        // Test-only canary surface (D-04): registered only while the switch is on and the class
        // exists (autoload-dev is absent in production installs); ProductionConfigGuard refuses
        // the switch in production on top of that.
        if (config('kokpit.canary_harness') === true && class_exists(CanaryRecordResource::class)) {
            $panel->resources([CanaryRecordResource::class]);
        }

        return $panel;
    }

    private function configure(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // Our own subclass adds the notification switches (D-15). It lives outside
            // app/Filament/Pages so that page discovery does not register it a second time.
            ->profile(EditProfile::class)
            // The reset link the Admin sends from the client detail (US-02, D-04) opens Filament's
            // signed reset page, and passwordReset() is what registers it. It also registers the
            // public "forgot password" page, which is our own subclass that answers every address
            // the same way and mails only an active account. The reset password rule is in
            // AppServiceProvider.
            ->passwordReset(RequestPasswordReset::class)
            // The invitation link (US-02): a guest page on a signed route, named
            // filament.admin.invitation.accept. It has no path parameters; the invitation id and the
            // token travel as query parameters under the signature. The page is not registered as a
            // panel page and does not enable registration. The no-referrer header goes first, so the
            // 403 of a bad signature and the 429 of the limiter carry it as well; `signed` stays ahead
            // of the limiter, so an unsigned request answers 403 before it is counted.
            ->routes(fn () => Route::get('/invitation', AcceptInvitation::class)
                ->middleware([SetNoReferrerPolicy::class, 'signed', 'throttle:invitation'])
                ->name('invitation.accept'))
            // Every stored file reaches the browser through these routes (DO-03, D-10). It is registered as an
            // authenticated route, so Filament's Authenticate (the Partner and archived-client rules of
            // canAccessPanel) and the two-factor middleware run first. It is signed with a short lifetime and
            // the requesting user's id under the signature, so a copied link opens nothing for anybody else.
            // The no-referrer header goes first, so the 403 of a bad signature and the 429 of the limiter carry
            // it as well; `signed` stays ahead of the limiter, so an unsigned request is not counted. The path
            // parameter is the document id, and the controller refuses anything the signed-in user may not see.
            //
            // The finished ZIP archives (DO-02, D-08) use a second route in the same closure with the same
            // middleware and limiter. Its path parameter is the archive id; the controller serves the owner of an
            // unexpired, finished archive and nobody else.
            ->authenticatedRoutes(function (): void {
                Route::get('/files/documents/{document}', DocumentFileController::class)
                    ->middleware([SetNoReferrerPolicy::class, 'signed', 'throttle:document-files'])
                    ->name('files.document');

                Route::get('/files/archives/{archive}', DocumentArchiveFileController::class)
                    ->middleware([SetNoReferrerPolicy::class, 'signed', 'throttle:document-files'])
                    ->name('files.archive');

                // The PDF of an issued document (IN-09, D-21; ruling R-38-1) has a route of its own: the path names the
                // invoice, the controller authorises through the scoped invoice and reads the stored PDF as system.
                Route::get('/files/invoices/{invoice}', InvoicePdfController::class)
                    ->middleware([SetNoReferrerPolicy::class, 'signed', 'throttle:document-files'])
                    ->name('files.invoice');

                // The PDF of a cash receipt (Phase 15, D-13) has a route of its own: the path names the receipt, the
                // controller authorises through the scoped receipt and reads the stored PDF as system.
                Route::get('/files/cash-receipts/{cashReceipt}', CashReceiptPdfController::class)
                    ->middleware([SetNoReferrerPolicy::class, 'signed', 'throttle:document-files'])
                    ->name('files.cash-receipt');

                // The stored images of the knowledge articles (Phase 20; D-10 to D-12) have a route of their own, and
                // it is the only way an image reaches a browser. It is NOT signed (D-11): a copied or stored link opens
                // nothing without a live session. The no-referrer header goes first, then the limiter. The path is
                // /admin/knowledge/attachments/{uuid}, the one address the renderer accepts for an image
                // (InternalImageSrcSanitizer::PATTERN); images are img sources, not navigations, so no SPA exception.
                Route::get('/knowledge/attachments/{attachment}', KnowledgeAttachmentController::class)
                    ->middleware([SetNoReferrerPolicy::class, 'throttle:knowledge-attachments'])
                    ->name('knowledge.attachment');
            })
            ->spa()
            // A SPA navigation fetches the link and swaps it into the page, which would swallow a file
            // response. Every route under /files hands the browser a real response instead. The public pay page
            // (/pay/{token}) is a plain request that answers a redirect to Stripe, so it is never fetched in-page.
            // The OAuth consent page (/oauth/authorize) is a standalone document too: the redirect back to it after the
            // login must be a full page load.
            ->spaUrlExceptions(['*/admin/files/*', '*/pay/*', '*/oauth/*'])
            // The bell shows the Admin alerts of failed background jobs (D-11) and the task
            // notifications of both sides (D-07). Every signed-in account has one, and Filament
            // lists only the notifications of the signed-in user, so nobody reads another
            // account's bell. The condition is evaluated per request.
            ->databaseNotifications(static fn (): bool => app(PartnerContext::class)->user() !== null)
            ->databaseNotificationsPolling('30s')
            // A Resource without a policy method throws instead of being allowed (D-03). Pages and
            // widgets are covered by #[AccessRule], which strict authorization does not reach.
            ->strictAuthorization()
            // Global search is a Partner leakage surface, so it is opt-in per resource: only a
            // resource that declares $isGloballySearchable on its own class is searchable, and a
            // resource that inherits the default is not. Three resources opt in: ClientResource
            // (found by name), ProjectResource (by key or name) and TaskResource (by KEY-N or
            // title). Each is Admin-only by its #[AccessRule], and canGloballySearch() checks
            // canAccess(), so a Partner sees no result at all (UI-SPEC A-6). The groups follow
            // the sidebar order through $globalSearchSort: clients, projects, tasks.
            ->globalSearch()
            ->globalSearchResourceOptIn()
            // Built-in TOTP with one-time recovery codes (D-07). Enforcement is per request in
            // the middleware below, because Filament evaluates isRequired once at route build.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureAdminHasTwoFactor::class)
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // The timer in the persisted end region of the top bar, directly before the bell (D-01).
            // The hook closure runs on every render of the page, so a Partner's page renders nothing
            // of it; the component refuses a forged request on its own as well (RequiresAdmin).
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_AFTER,
                static fn (): string => app(PartnerContext::class)->isAdmin()
                    ? Blade::render('@livewire(\App\Livewire\TimeTracking\TimerBar::class)')
                    : '',
            )
            // The side panel "Poslední záznamy" at the end of the layout row, next to the page
            // content (D-08). Same guard as the bar: nothing is rendered for a Partner.
            ->renderHook(
                PanelsRenderHook::LAYOUT_END,
                static fn (): string => app(PartnerContext::class)->isAdmin()
                    ? Blade::render('@livewire(\App\Livewire\TimeTracking\RecentEntriesPanel::class)')
                    : '',
            )
            ->colors([
                'primary' => Color::Amber,
            ])
            // The order of the menu groups: the entries without a group come first,
            // then Signal, Znalosti and Správa. A group that is not listed here would sort behind all of them.
            // The labels are closures so the language is read when the menu renders, not when the panel boots.
            ->navigationGroups([
                NavigationGroup::make(static fn (): string => __('kokpit.signal.navigation_group')),
                NavigationGroup::make(static fn (): string => __('knowledge.navigation_group')),
                NavigationGroup::make(static fn (): string => __('kokpit.system.navigation_group')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverResources(in: app_path('Filament/Partner/Resources'), for: 'App\Filament\Partner\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
