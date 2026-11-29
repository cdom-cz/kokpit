<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The search document of a knowledge article (Phase 22; SRCH-02; D-01, D-02, D-05, D-08; PD-22-3, PD-22-6, PD-22-9).
 *
 * The configuration. `public.kokpit_cs` copies the `simple` configuration (no stemming, no stop words, so a Czech word
 * is never cut to a wrong stem) and maps the nine word token types to `public.unaccent` and then `simple`: the text is
 * folded to unaccented lower case before it becomes a lexeme, so `zlutoucky`, `ZLUTOUCKY` and `Žluťoučký` meet in the
 * same lexeme. The token types of paths, hosts, URLs, e-mails, integers and versions stay on `simple` alone: a path is
 * one lowercase lexeme, which is why the trigram leg of a later plan of this phase is needed for text inside a path.
 *
 * The document. The real body column is `body_md`. `search_vector` is a GENERATED ALWAYS ... STORED column that
 * concatenates the title (weight A), the body (weight B) and the four row sections of an incident hub (weight C):
 * causes, timeline, actions and follow-ups. The four section columns are plain nullable text, filled by the triggers of
 * a later plan of this phase; they are NULL for every other kind (`knowledge_articles_search_text_kind_check`) and each
 * holds at most 50 000 characters (`knowledge_articles_search_text_length_check`), so the vector of one row stays far
 * under the 1 MiB limit of a tsvector (PD-22-6). `affected_system` is not part of the document (PD-22-3): D-01 names the
 * title, the body and the four row sections. Adding it later is one change of the generated expression and one index.
 *
 * Frozen to the configuration. A generated column stores the vector computed at write time. A later change of the
 * `kokpit_cs` mapping does not re-index the existing rows: it needs a migration that rewrites the column (drop it and
 * add it again with the same expression).
 *
 * Archived rows (D-02) are not filtered here: the document is complete for every row, the search leaves archived
 * knowledge out through the soft-delete scope of the model.
 *
 * Rights (PD-22-9). The migrating role needs CREATE on the schema `public`, the same profile as the extensions of
 * 2026_10_30_000100. An operator may create the configuration first as the database owner: the creation below runs only
 * when `pg_ts_config` has no `kokpit_cs` in the schema `public`, and an existing one is left as it is (the deploy
 * verification checks its presence and folding).
 *
 * The GIN index follows the table naming of this repository without the `_search_index` suffix, which belongs to the
 * trigram indexes of 2026_10_30_000100. No CONCURRENTLY: Laravel runs a PostgreSQL migration in a transaction.
 *
 * down() drops the index, the generated column, the two CHECKs and the four columns, then the configuration. The
 * column depends on the configuration, so the column goes first.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_ts_config c
                    JOIN pg_namespace n ON n.oid = c.cfgnamespace
                    WHERE c.cfgname = 'kokpit_cs' AND n.nspname = 'public'
                ) THEN
                    CREATE TEXT SEARCH CONFIGURATION public.kokpit_cs (COPY = pg_catalog.simple);
                    ALTER TEXT SEARCH CONFIGURATION public.kokpit_cs
                        ALTER MAPPING FOR asciiword, word, numword, asciihword, hword, numhword,
                                          hword_asciipart, hword_part, hword_numpart
                        WITH public.unaccent, pg_catalog.simple;
                END IF;
            END
            $$
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE knowledge_articles
                ADD COLUMN search_causes text,
                ADD COLUMN search_timeline text,
                ADD COLUMN search_actions text,
                ADD COLUMN search_follow_ups text
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_search_text_kind_check CHECK (
                kind = 'incident'
                OR (search_causes IS NULL AND search_timeline IS NULL AND search_actions IS NULL AND search_follow_ups IS NULL)
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_search_text_length_check CHECK (
                (search_causes IS NULL OR char_length(search_causes) <= 50000)
                AND (search_timeline IS NULL OR char_length(search_timeline) <= 50000)
                AND (search_actions IS NULL OR char_length(search_actions) <= 50000)
                AND (search_follow_ups IS NULL OR char_length(search_follow_ups) <= 50000)
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE knowledge_articles ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(title, '')), 'A')
                || setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(body_md, '')), 'B')
                || setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_causes, '')), 'C')
                || setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_timeline, '')), 'C')
                || setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_actions, '')), 'C')
                || setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_follow_ups, '')), 'C')
            ) STORED
            SQL);

        DB::statement('CREATE INDEX knowledge_articles_search_vector_index ON knowledge_articles USING gin (search_vector)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS knowledge_articles_search_vector_index');
        DB::statement('ALTER TABLE knowledge_articles DROP COLUMN IF EXISTS search_vector');
        DB::statement('ALTER TABLE knowledge_articles DROP CONSTRAINT IF EXISTS knowledge_articles_search_text_length_check');
        DB::statement('ALTER TABLE knowledge_articles DROP CONSTRAINT IF EXISTS knowledge_articles_search_text_kind_check');
        DB::statement(<<<'SQL'
            ALTER TABLE knowledge_articles
                DROP COLUMN IF EXISTS search_causes,
                DROP COLUMN IF EXISTS search_timeline,
                DROP COLUMN IF EXISTS search_actions,
                DROP COLUMN IF EXISTS search_follow_ups
            SQL);
        DB::statement('DROP TEXT SEARCH CONFIGURATION IF EXISTS public.kokpit_cs');
    }
};
