<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The tables of Laravel Passport, the OAuth server of the /mcp endpoint, in the project conventions (uuid v7 keys,
 * timestamptz, enforced foreign keys). Passport's own migrations are not published: they create integer user keys.
 *
 * The three token tables are keyed by the 80-character identifier that league/oauth2-server generates (the JWT jti, or
 * the id inside the encrypted code or refresh payload); Passport looks the rows up by it, so it cannot be a uuid
 * (documented exemptions in the schema convention test). Every credential expires, so expires_at is NOT NULL.
 *
 * There is no oauth_device_codes table: the device grant is switched off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_clients', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->nullableUuidMorphs('owner');
            $table->string('name');
            $table->string('secret')->nullable();
            $table->string('provider')->nullable();
            $table->text('redirect_uris');
            $table->text('grant_types');
            $table->boolean('revoked')->default(false);
            // When an Admin last approved the client on the consent screen; null for a registration nobody used.
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('oauth_access_tokens', function (Blueprint $table) {
            $table->char('id', 80)->primary();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->text('scopes')->nullable();
            $table->boolean('revoked')->default(false);
            $table->timestampsTz();
            $table->timestampTz('expires_at');

            $table->index(['client_id', 'user_id']);
        });

        Schema::create('oauth_auth_codes', function (Blueprint $table) {
            $table->char('id', 80)->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->text('scopes')->nullable();
            $table->boolean('revoked')->default(false);
            $table->timestampTz('expires_at');
        });

        Schema::create('oauth_refresh_tokens', function (Blueprint $table) {
            $table->char('id', 80)->primary();
            $table->char('access_token_id', 80)->index();
            $table->boolean('revoked')->default(false);
            $table->timestampTz('expires_at');

            $table->foreign('access_token_id')->references('id')->on('oauth_access_tokens')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_refresh_tokens');
        Schema::dropIfExists('oauth_auth_codes');
        Schema::dropIfExists('oauth_access_tokens');
        Schema::dropIfExists('oauth_clients');
    }
};
