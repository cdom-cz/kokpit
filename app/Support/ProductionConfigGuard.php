<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Config\Repository;
use RuntimeException;

/**
 * Refuses to boot with a configuration that is only acceptable in local
 * development and tests (D-06, D-04). Called from AppServiceProvider::boot().
 */
final class ProductionConfigGuard
{
    public static function check(bool $isProduction, Repository $config): void
    {
        if (! $isProduction) {
            return;
        }

        if ($config->get('kokpit.require_admin_two_factor') !== true) {
            throw new RuntimeException(
                'Refusing to boot in production: KOKPIT_REQUIRE_ADMIN_2FA must be true. '
                .'Switching Admin two-factor authentication off is allowed for local development and tests only.',
            );
        }

        // Anything but a clean false counts as on: the harness exposes test-only panel routes.
        if (! in_array($config->get('kokpit.canary_harness'), [false, null], true)) {
            throw new RuntimeException(
                'Refusing to boot in production: KOKPIT_CANARY_HARNESS must be false. '
                .'The canary harness registers test-only panel surfaces and is allowed in the test suite only.',
            );
        }

        // A switched-off audit trail is silent: anything but a clean true counts as off.
        if ($config->get('activitylog.enabled') !== true) {
            throw new RuntimeException(
                'Refusing to boot in production: ACTIVITYLOG_ENABLED must be true. '
                .'The audit trail may not be switched off in production.',
            );
        }

        // The sync queue runs jobs inline with no worker and no retries, so a failing job would be silent.
        if ($config->get('queue.default') !== 'redis') {
            throw new RuntimeException(
                'Refusing to boot in production: QUEUE_CONNECTION must be redis. '
                .'The sync queue runs jobs inline without a worker, retries or failed-job alerts and is allowed for local development and tests only.',
            );
        }

        // The log and array transports accept every mail without an error: the Admin alert would only be logged or dropped, silently.
        if (! is_string($config->get('mail.default')) || in_array($config->get('mail.default'), ['', 'log', 'array'], true)) {
            throw new RuntimeException(
                'Refusing to boot in production: MAIL_MAILER must be a real mail transport. '
                .'The log and array transports only write the Admin alert mail to the log or drop it, and nobody would notice.',
            );
        }

        // Alert links are built in the worker and the scheduler, where there is no request to take the host from.
        if (! self::isPublicHttpsUrl($config->get('app.url'))) {
            throw new RuntimeException(
                'Refusing to boot in production: APP_URL must be the public https URL of the instance. '
                .'It is set per project (not in zerops.yml) and the worker and the scheduler need it too: mail and alert links are built from it.',
            );
        }

        // onOneServer takes its lock in the cache store, and the heartbeats and the failed-job alert throttle live there too.
        if ($config->get('cache.default') !== 'redis') {
            throw new RuntimeException(
                'Refusing to boot in production: CACHE_STORE must be redis. '
                .'The scheduler runs on every container and onOneServer takes its lock in the cache store; the heartbeats and the failed-job alert throttle need the shared cache too. '
                .'A per-container store (array, file) would run every scheduled task once per container.',
            );
        }

        // D-18: several web containers serve the app, and the local disk of one container would lose a temporary upload between requests.
        if (! self::temporaryUploadDiskIsBucket($config)) {
            throw new RuntimeException(
                'Refusing to boot in production: LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK must be unset or name the private bucket disk (a configured disk with the s3 driver). '
                .'Production runs more than one web container, so a temporary upload held on the local disk of one container would be missing when another container handles the submit. '
                .'The local disk is allowed for local development only.',
            );
        }

        // The Passport key files in storage/ belong to one container, and a missing pair would only show at the first sign-in.
        if (blank($config->get('passport.private_key')) || blank($config->get('passport.public_key'))) {
            throw new RuntimeException(
                'Refusing to boot in production: PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY must be set. '
                .'Several containers must sign and verify the OAuth tokens of MCP clients with one key pair, and key files in storage/ are per container.',
            );
        }

        // Dynamic client registration is anonymous: a wildcard would let anybody register a redirect to their own site.
        if (in_array('*', (array) $config->get('mcp.redirect_domains'), true)) {
            throw new RuntimeException(
                'Refusing to boot in production: MCP_REDIRECT_DOMAINS must not contain "*". '
                .'Name the domains an AI client may be redirected to after the sign-in.',
            );
        }
    }

    /**
     * The disk Livewire resolves for temporary uploads: its own key, then the default disk, matched by driver like Livewire's isUsingS3().
     */
    private static function temporaryUploadDiskIsBucket(Repository $config): bool
    {
        $disk = $config->get('livewire.temporary_file_upload.disk');

        if ($disk === null || $disk === '') {
            $disk = $config->get('filesystems.default');
        }

        if (! is_string($disk) || $disk === '') {
            return false;
        }

        return $config->get('filesystems.disks.'.strtolower($disk).'.driver') === 's3';
    }

    private static function isPublicHttpsUrl(mixed $url): bool
    {
        if (! is_string($url)) {
            return false;
        }

        $parts = parse_url($url);
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (($parts['scheme'] ?? '') !== 'https' || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', '::1'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')) {
            return false;
        }

        return ! str_starts_with($host, '127.');
    }
}
