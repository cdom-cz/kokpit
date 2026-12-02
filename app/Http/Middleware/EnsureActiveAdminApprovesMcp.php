<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate of the OAuth consent screen (the three /oauth/authorize routes): only a signed-in active Admin sees it,
 * approves or denies. A Partner and a deactivated Admin get 403.
 *
 * An Admin who still has to set up two-factor authentication is sent to the panel instead, where
 * EnsureAdminHasTwoFactor forces the set-up; the MCP client simply starts the sign-in again afterwards. A consent
 * given without the second factor would otherwise hand out a long-lived connection past that requirement.
 */
final class EnsureActiveAdminApprovesMcp
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        abort_unless($user instanceof User && $user->isActiveAdmin(), 403, __('mcp.oauth.forbidden'));

        if (config('kokpit.require_admin_two_factor') === true && blank($user->getAppAuthenticationSecret())) {
            return redirect()->route('filament.admin.pages.dashboard');
        }

        return $next($request);
    }
}
