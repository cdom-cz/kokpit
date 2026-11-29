<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The row text and the substring indexes of the knowledge search (Phase 22; SRCH-04; D-01, D-06; PD-22-5, PD-22-6).
 *
 * D-01. The causes, the timeline entries, the actions taken and the follow-ups of an incident are rows of four tables,
 * and a word written only in one of them must find the incident hub. The hub carries the text of each table in one
 * section column (`search_causes`, `search_timeline`, `search_actions`, `search_follow_ups`, added by the migration
 * 2026_11_29_000100), which the generated `search_vector` of the hub already reads. This migration writes those columns.
 *
 * The writers. Four AFTER row triggers on the four tables call one refresh function, so every writer is covered: the
 * Actions of the hub, a fixture, the console and raw SQL. The refresh writes only the four search columns (and, through
 * the generated column, the vector): it never touches `updated_at`, `edited_at` or `version_no`, and it fires no
 * Eloquent event, so it writes no activity row and cannot make an open editor stale. The row Actions already hold the
 * hub row lock (ChangesIncidentEntries), so the trigger update takes no new lock order: hub first, then its rows.
 *
 * What fires them. The triggers fire on INSERT, DELETE and UPDATE OF the text columns and `incident_id` only (the
 * timeline also on `occurred_at`, which orders its text). A status change or a task link of a follow-up
 * (CreateTaskFromFollowUp) is an UPDATE of other columns and never touches the hub. A row that moves to another
 * incident refreshes both hubs.
 *
 * PD-22-6. Every section is `left(<text of the rows>, 50000)`, joined by a line break in the order of its rows: the
 * created time and the id for causes, actions and follow-ups, the time of occurrence and the id for the timeline. A
 * follow-up contributes its title and, when present, its details. The cap equals the CHECK literal of the section
 * columns, so no number of rows can make a row save fail on that CHECK, and the vector of a hub stays far under the
 * 1 MiB limit of a tsvector.
 *
 * The backfill. An incident that had rows before this migration is refreshed once, so it is searchable by those rows
 * right after it.
 *
 * D-06, PD-22-5. The substring leg of the search matches `kokpit_search_text(column) like '%word%'`, which is the
 * mechanism of CONTRIBUTING "Search". Each searched column therefore gets the GIN trigram index
 * `knowledge_articles_{column}_search_index` over `kokpit_search_text(column)`, the same naming and expression as the
 * indexes of 2026_10_30_000100. The six columns are the title, the body and the four sections. No CONCURRENTLY:
 * Laravel runs a PostgreSQL migration in a transaction.
 *
 * Limits are the ones of every trigger here: the owner of a table can disable triggers and `session_replication_role =
 * replica` skips them, so the production application role must not be a superuser. The sections are then stale until
 * the next change of a row of that incident; the refresh function is idempotent, so calling it for every incident
 * repairs them.
 *
 * Rolling back. The indexes depend on `kokpit_search_text`, so this migration has to be rolled back before the
 * migration 2026_10_30_000100 can be. down() drops the indexes, the triggers and both functions, and sets the four
 * section columns of incident rows to NULL; running up() again fills them by the backfill. The columns themselves
 * belong to the migration 2026_11_29_000100.
 */
return new class extends Migration
{
    /**
     * The searched columns, each with one trigram index. Identifiers come only from this constant.
     *
     * @var list<string>
     */
    private const array SEARCH_COLUMNS = ['title', 'body_md', 'search_causes', 'search_timeline', 'search_actions', 'search_follow_ups'];

    /**
     * Trigger name => the table it guards. Identifiers come only from this constant.
     *
     * @var array<string, array{table: string, update_of: string}>
     */
    private const array TRIGGERS = [
        'incident_causes_search_text_sync' => ['table' => 'incident_causes', 'update_of' => '"text", incident_id'],
        'incident_timeline_entries_search_text_sync' => ['table' => 'incident_timeline_entries', 'update_of' => '"text", occurred_at, incident_id'],
        'incident_actions_search_text_sync' => ['table' => 'incident_actions', 'update_of' => '"text", incident_id'],
        'incident_follow_ups_search_text_sync' => ['table' => 'incident_follow_ups', 'update_of' => 'title, details, incident_id'],
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION kokpit_refresh_incident_search_text(hub uuid) RETURNS void LANGUAGE plpgsql AS $$
            BEGIN
              UPDATE knowledge_articles SET
                search_causes = left((
                  SELECT string_agg("text", E'\n' ORDER BY created_at, id) FROM incident_causes WHERE incident_id = hub
                ), 50000),
                search_timeline = left((
                  SELECT string_agg("text", E'\n' ORDER BY occurred_at, id) FROM incident_timeline_entries WHERE incident_id = hub
                ), 50000),
                search_actions = left((
                  SELECT string_agg("text", E'\n' ORDER BY created_at, id) FROM incident_actions WHERE incident_id = hub
                ), 50000),
                search_follow_ups = left((
                  SELECT string_agg(title || coalesce(E'\n' || details, ''), E'\n' ORDER BY created_at, id) FROM incident_follow_ups WHERE incident_id = hub
                ), 50000)
              WHERE id = hub AND kind = 'incident';
            END $$
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION kokpit_sync_incident_search_text() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF TG_OP = 'INSERT' THEN
                PERFORM kokpit_refresh_incident_search_text(NEW.incident_id);
              ELSIF TG_OP = 'DELETE' THEN
                PERFORM kokpit_refresh_incident_search_text(OLD.incident_id);
              ELSE
                PERFORM kokpit_refresh_incident_search_text(OLD.incident_id);

                IF NEW.incident_id IS DISTINCT FROM OLD.incident_id THEN
                  PERFORM kokpit_refresh_incident_search_text(NEW.incident_id);
                END IF;
              END IF;

              RETURN NULL;
            END $$
            SQL);

        foreach (self::TRIGGERS as $name => $trigger) {
            DB::unprepared(sprintf(
                'CREATE TRIGGER %s AFTER INSERT OR DELETE OR UPDATE OF %s ON %s FOR EACH ROW EXECUTE FUNCTION kokpit_sync_incident_search_text()',
                $name,
                $trigger['update_of'],
                $trigger['table'],
            ));
        }

        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE
              hub_row record;
            BEGIN
              FOR hub_row IN SELECT a.id FROM knowledge_articles a WHERE a.kind = 'incident' LOOP
                PERFORM kokpit_refresh_incident_search_text(hub_row.id);
              END LOOP;
            END $$
            SQL);

        foreach (self::SEARCH_COLUMNS as $column) {
            DB::statement(sprintf(
                'CREATE INDEX %s ON knowledge_articles USING gin (kokpit_search_text(%s) gin_trgm_ops)',
                self::indexName($column),
                $column,
            ));
        }
    }

    public function down(): void
    {
        foreach (self::SEARCH_COLUMNS as $column) {
            DB::statement('DROP INDEX IF EXISTS '.self::indexName($column));
        }

        foreach (self::TRIGGERS as $name => $trigger) {
            DB::unprepared(sprintf('DROP TRIGGER IF EXISTS %s ON %s', $name, $trigger['table']));
        }

        DB::unprepared('DROP FUNCTION IF EXISTS kokpit_sync_incident_search_text()');
        DB::unprepared('DROP FUNCTION IF EXISTS kokpit_refresh_incident_search_text(uuid)');

        DB::statement("UPDATE knowledge_articles SET search_causes = NULL, search_timeline = NULL, search_actions = NULL, search_follow_ups = NULL WHERE kind = 'incident'");
    }

    private static function indexName(string $column): string
    {
        return 'knowledge_articles_'.$column.'_search_index';
    }
};
