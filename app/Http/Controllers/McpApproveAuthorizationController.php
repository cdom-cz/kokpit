<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Concerns\RequiresS256CodeChallenge;
use Illuminate\Http\Request;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Passport's approval of the consent screen, with the approval recorded: the client gets approved_at and the activity
 * log gets mcp_connection.approved with the Admin as the causer. Nothing is recorded when the completion fails. A
 * pending request that is not bound to PKCE S256 is refused before it is approved (RequiresS256CodeChallenge).
 */
final class McpApproveAuthorizationController extends ApproveAuthorizationController
{
    use RequiresS256CodeChallenge;

    public function approve(Request $request, ResponseInterface $psrResponse): Response
    {
        // The steps of the parent, which keeps the authorization request to itself; the client id is needed here.
        $authRequest = $this->getAuthRequestFromSession($request);
        $this->refuseUnlessS256Bound($authRequest);
        $authRequest->setAuthorizationApproved(true);

        $response = $this->withErrorHandling(
            fn (): Response => $this->convertResponse($this->server->completeAuthorizationRequest($authRequest, $psrResponse)),
            $authRequest->getGrantTypeId() === 'implicit',
        );

        $client = OAuthClient::query()->findOrFail($authRequest->getClient()->getIdentifier());
        $client->forceFill(['approved_at' => now()])->save();

        $actor = $request->user('web');
        assert($actor instanceof User);

        activity()
            ->useLog('mcp_connection')
            ->causedBy($actor)
            ->event('mcp_connection.approved')
            ->withProperties(['client_id' => $client->getKey(), 'client_name' => $client->name])
            ->log('mcp_connection.approved');

        return $response;
    }
}
