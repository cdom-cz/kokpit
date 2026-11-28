<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Incident metadata, incident sub-pages and the retrospective of one project (Phase 21; INC-01, INC-03, INC-04, RETRO-01;
 * D-03, D-04, D-05, D-07, D-08, D-11, D-15; rulings R-21-01-1 to R-21-01-3 of plan 21-01; planning decision PD-4).
 *
 * The one knowledge table already holds the four kinds (Phase 18). This migration gives the three Phase 21 kinds their
 * columns and puts every shape rule into the database, for every writer (Actions, console, raw SQL).
 *
 * Columns, all nullable, on `knowledge_articles` (R-21-01-1):
 * - `incident_number` integer: the number of the series `incident:all`, shown as INC-NNNN (D-07). Allocated by
 *   SequenceAllocator inside the transaction that creates the incident, so it is gap-free and duplicate-free.
 * - `occurred_at` timestamptz: when the incident happened, an instant, stored in UTC (D-03).
 * - `occurred_timezone` text: the IANA zone the Admin entered it in; the instant is shown in that zone (D-03).
 * - `severity` text: sev1 to sev4 (D-04). `incident_status` text: open, resolved or closed (D-04).
 * - `affected_system` text: short free text, 1 to 200 characters (D-05).
 * - `page_type` text: the type of an incident sub-page, one of six fixed types, many pages of one type allowed (D-08).
 * - `parent_kind` text: the kind of the parent, always 'incident'. It exists only so the composite foreign key
 *   `(parent_id, parent_kind)` to `UNIQUE (id, kind)` can prove that the parent of a sub-page is an incident.
 *
 * Rules enforced here (R-21-01-2):
 * - An incident has all six metadata columns and any other kind has none of them (two CHECKs that mirror each other).
 * - The number is at least 1 and unique (partial unique index). Severity and status are in their fixed lists. The zone
 *   has the shape of an IANA identifier; that the zone is in the tz database is a rule of the application, PostgreSQL
 *   cannot know it. The affected system is not blank and at most 200 characters.
 * - A sub-page has a page type and nothing else has one. Its parent is an incident: the composite foreign key with
 *   RESTRICT, and `parent_kind` is null exactly when `parent_id` is null. A sub-page carries no client and no project (D-11).
 * - A retrospective always has a project. At most one non-archived retrospective exists per project (partial unique
 *   index); an archived one does not block a new one (D-15).
 * - `client_visible` is false on every kind but a general article (client-facing incident summaries are v2, INC-07).
 *   The Phase 18 check stays; the new one is narrower and never conflicts with it.
 *
 * The Phase 18 constraints stay as they are: the kind list, the parent check, the folder check that keeps every non-general
 * kind out of folders (PD-4: an incident has client, project and tags, no folder), the frozen kind trigger.
 *
 * Limits are the ones of every guard here: the table owner can disable triggers and `session_replication_role = replica`
 * skips them, so the production application role must not be a superuser. Constraints and indexes are not skipped by
 * either, but a superuser can drop them.
 *
 * down() refuses with an exception while any row has a kind other than general, because a rollback would drop incident
 * and retrospective data. On a table of general articles only it drops the indexes, the constraints and the columns.
 */
return new class extends Migration
{
    private const array COLUMNS = [
        'incident_number',
        'occurred_at',
        'occurred_timezone',
        'severity',
        'incident_status',
        'affected_system',
        'page_type',
        'parent_kind',
    ];

    public function up(): void
    {
        Schema::table('knowledge_articles', function (Blueprint $table) {
            $table->integer('incident_number')->nullable();
            $table->timestampTz('occurred_at')->nullable();
            $table->text('occurred_timezone')->nullable();
            $table->text('severity')->nullable();
            $table->text('incident_status')->nullable();
            $table->text('affected_system')->nullable();
            $table->text('page_type')->nullable();
            $table->text('parent_kind')->nullable();

            $table->index(['kind', 'occurred_at'], 'knowledge_articles_kind_occurred_at_index');
        });

        // The target of every composite kind foreign key (the id alone is already unique; the pair is what a child can name).
        DB::statement('ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_id_kind_unique UNIQUE (id, kind)');

        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_incident_columns_check CHECK (kind <> 'incident' OR (incident_number IS NOT NULL AND occurred_at IS NOT NULL AND occurred_timezone IS NOT NULL AND severity IS NOT NULL AND incident_status IS NOT NULL AND affected_system IS NOT NULL))");
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_incident_null_check CHECK (kind = 'incident' OR (incident_number IS NULL AND occurred_at IS NULL AND occurred_timezone IS NULL AND severity IS NULL AND incident_status IS NULL AND affected_system IS NULL))");
        DB::statement('ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_incident_number_check CHECK (incident_number IS NULL OR incident_number >= 1)');
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_severity_check CHECK (severity IS NULL OR severity IN ('sev1', 'sev2', 'sev3', 'sev4'))");
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_incident_status_check CHECK (incident_status IS NULL OR incident_status IN ('open', 'resolved', 'closed'))");
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_occurred_timezone_check CHECK (occurred_timezone IS NULL OR occurred_timezone ~ '^[A-Za-z0-9_+/-]{1,64}\$')");
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_affected_system_check CHECK (affected_system IS NULL OR (btrim(affected_system) <> '' AND char_length(affected_system) <= 200))");

        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_page_type_check CHECK ((kind = 'incident_page') = (page_type IS NOT NULL))");
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_page_type_value_check CHECK (page_type IS NULL OR page_type IN ('overview', 'report', 'changes', 'runbook', 'monitoring', 'tasks'))");
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_parent_kind_check CHECK ((parent_id IS NULL) = (parent_kind IS NULL) AND (parent_kind IS NULL OR parent_kind = 'incident'))");
        DB::statement('ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_parent_kind_fk FOREIGN KEY (parent_id, parent_kind) REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_page_links_check CHECK (kind <> 'incident_page' OR (client_id IS NULL AND project_id IS NULL))");

        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_retrospective_project_check CHECK (kind <> 'retrospective' OR project_id IS NOT NULL)");
        DB::statement("ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_client_visible_general_check CHECK (NOT client_visible OR kind = 'general')");

        DB::statement('CREATE UNIQUE INDEX knowledge_articles_incident_number_unique ON knowledge_articles (incident_number) WHERE incident_number IS NOT NULL');
        DB::statement("CREATE UNIQUE INDEX knowledge_articles_one_live_retrospective ON knowledge_articles (project_id) WHERE kind = 'retrospective' AND deleted_at IS NULL");
    }

    public function down(): void
    {
        if (DB::table('knowledge_articles')->where('kind', '<>', 'general')->exists()) {
            throw new RuntimeException('Rolling back would drop incident and retrospective data.');
        }

        DB::statement('DROP INDEX IF EXISTS knowledge_articles_one_live_retrospective');
        DB::statement('DROP INDEX IF EXISTS knowledge_articles_incident_number_unique');

        foreach ([
            'knowledge_articles_client_visible_general_check',
            'knowledge_articles_retrospective_project_check',
            'knowledge_articles_page_links_check',
            'knowledge_articles_parent_kind_fk',
            'knowledge_articles_parent_kind_check',
            'knowledge_articles_page_type_value_check',
            'knowledge_articles_page_type_check',
            'knowledge_articles_affected_system_check',
            'knowledge_articles_occurred_timezone_check',
            'knowledge_articles_incident_status_check',
            'knowledge_articles_severity_check',
            'knowledge_articles_incident_number_check',
            'knowledge_articles_incident_null_check',
            'knowledge_articles_incident_columns_check',
            'knowledge_articles_id_kind_unique',
        ] as $constraint) {
            DB::statement("ALTER TABLE knowledge_articles DROP CONSTRAINT IF EXISTS {$constraint}");
        }

        DB::statement('DROP INDEX IF EXISTS knowledge_articles_kind_occurred_at_index');

        Schema::table('knowledge_articles', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
