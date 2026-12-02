<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * An idempotency key of an MCP call belongs to the OAuth connection (client and Admin), not to an access token: the
 * client replaces its access token every hour, and a retry across that rotation must replay, never create twice. A row
 * therefore has exactly one owner, a personal access token (REST) or a connection (MCP).
 *
 * Expand only, so the previous release keeps working: it writes token_id alone, which still satisfies the check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_idempotency_keys', function (Blueprint $table) {
            $table->uuid('token_id')->nullable()->change();
            $table->foreignUuid('oauth_client_id')->nullable()->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE api_idempotency_keys ADD CONSTRAINT api_idempotency_keys_owner_check CHECK ('
            .'(token_id IS NOT NULL AND oauth_client_id IS NULL AND user_id IS NULL) '
            .'OR (token_id IS NULL AND oauth_client_id IS NOT NULL AND user_id IS NOT NULL))');
        DB::statement('CREATE UNIQUE INDEX api_idempotency_keys_connection_key_unique ON api_idempotency_keys (oauth_client_id, user_id, key) WHERE oauth_client_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::table('api_idempotency_keys')->whereNotNull('oauth_client_id')->delete();

        DB::statement('DROP INDEX api_idempotency_keys_connection_key_unique');
        DB::statement('ALTER TABLE api_idempotency_keys DROP CONSTRAINT api_idempotency_keys_owner_check');

        Schema::table('api_idempotency_keys', function (Blueprint $table) {
            $table->dropConstrainedForeignId('oauth_client_id');
            $table->dropConstrainedForeignId('user_id');
            $table->uuid('token_id')->nullable(false)->change();
        });
    }
};
