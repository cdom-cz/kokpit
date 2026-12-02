<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Identity\OAuth\McpConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Actions\LogActivityAction;

/**
 * The single write path of the activity log (config activitylog.actions.log_activity).
 *
 * Model events and manual activity() calls both end in execute(), which calls
 * beforeActivityLogged() before saving, so the source label is set on every
 * row on the server side (D-08).
 *
 * A row of the source mcp also names the OAuth connection that made the call: the client id goes into the properties
 * as `oauth_client_id`, next to whatever properties the row already has; with the causer it tells two AI clients of one
 * Admin apart (D-19, PD-24-8), also across the hourly access token rotation. No token or token id is stored. The
 * presenter of the activity list never renders properties, so the id stays an audit fact. Rows of every other source
 * are untouched.
 */
final class KokpitLogActivityAction extends LogActivityAction
{
    protected function beforeActivityLogged(Model $activity): void
    {
        // The parent forwards to the subject's own hook first.
        parent::beforeActivityLogged($activity);

        $source = app(ActivitySource::class)->current();

        $activity->setAttribute('source', $source->value);

        if ($source === ActivitySourceLabel::Mcp) {
            $this->addClientId($activity);
        }
    }

    private function addClientId(Model $activity): void
    {
        $connection = McpConnection::of(Auth::user());

        if ($connection !== null) {
            $properties = $activity->getAttribute('properties');

            $activity->setAttribute('properties', ($properties instanceof Collection ? $properties : new Collection)->put('oauth_client_id', $connection->clientId));
        }
    }
}
