<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Actions\LogActivityAction;

/**
 * The single write path of the activity log (config activitylog.actions.log_activity).
 *
 * Model events and manual activity() calls both end in execute(), which calls
 * beforeActivityLogged() before saving, so the source label is set on every
 * row on the server side (D-08).
 *
 * A row of the source mcp also names the access token that made the call: the key of the token goes into the properties
 * as `token_id`, next to whatever properties the row already has, so the audit trail tells two tokens of one Admin
 * apart (D-19, PD-24-8). Only the key is stored, never the token text. The presenter of the activity list never
 * renders properties, so the key stays an audit fact. Rows of every other source are untouched.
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
            $this->addTokenId($activity);
        }
    }

    private function addTokenId(Model $activity): void
    {
        $user = Auth::user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if ($token instanceof PersonalAccessToken) {
            $properties = $activity->getAttribute('properties');

            $activity->setAttribute('properties', ($properties instanceof Collection ? $properties : new Collection)->put('token_id', (string) $token->getKey()));
        }
    }
}
