<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;

/**
 * Makes sure the test process has an OAuth signing key pair. Without keys in the configuration they are the
 * git-ignored files storage/oauth-private.key and storage/oauth-public.key, generated once per checkout. The
 * concurrency worker scripts boot the plain application and read the same files.
 */
final class PassportKeys
{
    public static function ensure(): void
    {
        if (filled(config('passport.private_key'))) {
            return;
        }

        if (is_file(Passport::keyPath('oauth-private.key')) && is_file(Passport::keyPath('oauth-public.key'))) {
            return;
        }

        // --force only replaces a half pair: a complete pair returned above.
        Artisan::call('passport:keys', ['--length' => 2048, '--force' => true]);
    }
}
