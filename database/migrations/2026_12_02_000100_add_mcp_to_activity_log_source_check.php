<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * A change made through the MCP server (/mcp) is logged with the source 'mcp' (D-19, PD-24-8), so the audit trail does
 * not show an AI client's edit as a browser or REST API change. The CHECK is replaced by name: the old one only knew
 * web, console, job, webhook and api. The label is set on the server by the MCP middleware, never from input (D-08).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE activity_log DROP CONSTRAINT activity_log_source_check');
        DB::statement("ALTER TABLE activity_log ADD CONSTRAINT activity_log_source_check CHECK (source IN ('web', 'console', 'job', 'webhook', 'api', 'mcp'))");
    }
};
