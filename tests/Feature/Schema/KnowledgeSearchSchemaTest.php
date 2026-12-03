<?php

declare(strict_types=1);

use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Models\Task;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Canary;
use Tests\Support\KnowledgeSearchCorpus;
use Tests\Support\RawSql;

/*
 * The database half of the knowledge search (Phase 22; SRCH-02, SRCH-04; D-01, D-06; PD-22-5, PD-22-6): the search
 * configuration and the generated vector of the migration 2026_11_29_000100, the row triggers, the backfill and the
 * trigram indexes of the migration 2026_11_29_000200, and the way both roll back. Every case that tests a constraint or a
 * trigger uses raw SQL, so no model, cast or Action stands between the value and the database. Each refused statement runs
 * in its own savepoint (RawSql). Values are fictional. Helpers carry the prefix `knowledgeSearchSchema`, because Pest
 * loads every test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

/**
 * One of the two search migrations, loaded the way the migrator and the schema tests load one.
 */
function knowledgeSearchSchemaMigration(string $file): object
{
    return require base_path('database/migrations/'.$file.'.php');
}

function knowledgeSearchSchemaDocumentMigration(): object
{
    return knowledgeSearchSchemaMigration('2026_11_29_000100_add_knowledge_search_document');
}

function knowledgeSearchSchemaRowTextMigration(): object
{
    return knowledgeSearchSchemaMigration('2026_11_29_000200_add_knowledge_search_row_text');
}

/**
 * Inserts one incident hub row with every incident column and returns its id; overrides replace single columns.
 *
 * @param  array<string, mixed>  $overrides
 */
function knowledgeSearchSchemaHub(array $overrides = []): string
{
    static $number = 910000;

    $id = (string) Str::uuid7();

    DB::table('knowledge_articles')->insert(array_merge([
        'id' => $id,
        'kind' => 'incident',
        'title' => 'Example incident',
        'body_md' => '',
        'version_no' => 1,
        'edited_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
        'incident_number' => ++$number,
        'occurred_at' => now(),
        'occurred_timezone' => 'Europe/Prague',
        'severity' => 'sev3',
        'incident_status' => 'open',
        'affected_system' => 'Example system',
    ], $overrides));

    return $id;
}

/**
 * Inserts one general article row and returns its id.
 */
function knowledgeSearchSchemaGeneral(): string
{
    $id = (string) Str::uuid7();

    DB::table('knowledge_articles')->insert([
        'id' => $id,
        'kind' => 'general',
        'title' => 'Example article',
        'body_md' => '',
        'version_no' => 1,
        'edited_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

/**
 * Inserts one row into an entry table of an incident, with the given columns on top of the identity and timestamps, and
 * returns its id.
 *
 * @param  array<string, mixed>  $columns
 */
function knowledgeSearchSchemaRow(string $table, string $hubId, array $columns): string
{
    $id = (string) Str::uuid7();

    DB::table($table)->insert(array_merge([
        'id' => $id,
        'incident_id' => $hubId,
        'created_at' => now(),
        'updated_at' => now(),
    ], $columns));

    return $id;
}

/**
 * The four section columns of a hub and the three columns that make up its history.
 */
function knowledgeSearchSchemaDocument(string $hubId): object
{
    return DB::selectOne(
        'select search_causes, search_timeline, search_actions, search_follow_ups, edited_at, version_no, updated_at from knowledge_articles where id = ?',
        [$hubId],
    );
}

/**
 * Whether the stored vector of the hub holds a word with this prefix.
 */
function knowledgeSearchSchemaMatches(string $hubId, string $prefix): bool
{
    return DB::selectOne(
        "select search_vector @@ to_tsquery('public.kokpit_cs', ?) as hit from knowledge_articles where id = ?",
        [$prefix.':*', $hubId],
    )->hit === true;
}

/**
 * The number of activity rows written for a subject.
 */
function knowledgeSearchSchemaActivity(string $subjectId): int
{
    return DB::table('activity_log')->where('subject_id', $subjectId)->count();
}

/**
 * The EXPLAIN text of a statement with sequential and plain index scans switched off, so a usable GIN index shows as a
 * Bitmap Index Scan even on a tiny table. SET LOCAL lasts only until the end of the test transaction.
 *
 * @param  list<mixed>  $bindings
 */
function knowledgeSearchSchemaPlan(string $sql, array $bindings): string
{
    DB::statement('set local enable_seqscan = off');
    DB::statement('set local enable_indexscan = off');
    DB::statement('set local enable_indexonlyscan = off');

    $lines = [];

    foreach (DB::select('explain '.$sql, $bindings) as $row) {
        $lines[] = (string) array_values((array) $row)[0];
    }

    return implode("\n", $lines);
}

/**
 * The names of the objects of a catalog query, sorted.
 *
 * @param  list<mixed>  $bindings
 * @return list<string>
 */
function knowledgeSearchSchemaNames(string $sql, array $bindings = []): array
{
    $names = array_map(static fn (object $row): string => (string) array_values((array) $row)[0], DB::select($sql, $bindings));
    sort($names);

    return $names;
}

/**
 * The names of the row triggers of the search document.
 *
 * @return list<string>
 */
function knowledgeSearchSchemaTriggers(): array
{
    return knowledgeSearchSchemaNames("select tgname from pg_trigger where not tgisinternal and tgname like '%\\_search\\_text\\_sync'");
}

/**
 * The names of the two functions of the search document that exist now.
 *
 * @return list<string>
 */
function knowledgeSearchSchemaFunctions(): array
{
    return knowledgeSearchSchemaNames("select proname from pg_proc where proname in ('kokpit_refresh_incident_search_text', 'kokpit_sync_incident_search_text')");
}

/**
 * The columns of knowledge_articles that belong to the search document.
 *
 * @return list<string>
 */
function knowledgeSearchSchemaColumns(): array
{
    return knowledgeSearchSchemaNames(
        "select column_name from information_schema.columns where table_name = 'knowledge_articles' and column_name in ('search_vector', 'search_causes', 'search_timeline', 'search_actions', 'search_follow_ups')",
    );
}

/**
 * The six trigram indexes of the knowledge columns, written out on purpose: the test does not read them from the
 * application.
 *
 * @return list<string>
 */
function knowledgeSearchSchemaTrigramIndexes(): array
{
    $names = [
        'knowledge_articles_title_search_index',
        'knowledge_articles_body_md_search_index',
        'knowledge_articles_search_causes_search_index',
        'knowledge_articles_search_timeline_search_index',
        'knowledge_articles_search_actions_search_index',
        'knowledge_articles_search_follow_ups_search_index',
    ];

    sort($names);

    return $names;
}

/**
 * The names of the knowledge indexes that exist now, trigram ones only.
 *
 * @return list<string>
 */
function knowledgeSearchSchemaTrigramNames(): array
{
    return knowledgeSearchSchemaNames("select indexname from pg_indexes where schemaname = 'public' and tablename = 'knowledge_articles' and indexname like '%\\_search\\_index'");
}

describe('the search document of the first migration', function (): void {
    it('has a configuration that folds diacritics and case into one lexeme', function (): void {
        $config = DB::selectOne("select c.cfgname from pg_ts_config c join pg_namespace n on n.oid = c.cfgnamespace where c.cfgname = 'kokpit_cs' and n.nspname = 'public'");
        $vector = DB::selectOne("select to_tsvector('public.kokpit_cs', 'Příliš ŽLUŤOUČKÝ kůň') as v")->v;

        expect($config)->not->toBeNull()
            ->and($vector)->toBe("'kun':3 'prilis':1 'zlutoucky':2");
    });

    it('has the four section columns and a generated vector with a GIN index', function (): void {
        $generated = DB::selectOne("select is_generated from information_schema.columns where table_name = 'knowledge_articles' and column_name = 'search_vector'");
        $index = DB::selectOne("select indexdef from pg_indexes where indexname = 'knowledge_articles_search_vector_index'");

        expect(knowledgeSearchSchemaColumns())->toBe(['search_actions', 'search_causes', 'search_follow_ups', 'search_timeline', 'search_vector'])
            ->and($generated->is_generated)->toBe('ALWAYS')
            ->and($index->indexdef)->toContain('USING gin')
            ->toContain('search_vector');
    });

    it('weights the title above the body and the body above the row sections', function (): void {
        $hub = knowledgeSearchSchemaHub(['title' => 'Zebra heading', 'body_md' => 'Walrus paragraph']);
        DB::update('update knowledge_articles set search_causes = ? where id = ?', ['Otter cause', $hub]);

        $vector = (string) DB::selectOne('select search_vector::text as v from knowledge_articles where id = ?', [$hub])->v;

        expect($vector)->toMatch("/'zebra':\\d+A/")
            ->toMatch("/'walrus':\\d+B/")
            ->toMatch("/'otter':\\d+C/");
    });

    it('keeps the section text on incidents and within 50000 characters', function (): void {
        $general = knowledgeSearchSchemaGeneral();
        $hub = knowledgeSearchSchemaHub();

        RawSql::expectSqlState('23514', static fn () => DB::update('update knowledge_articles set search_causes = ? where id = ?', ['Example text', $general]));
        RawSql::expectSqlState('23514', static fn () => DB::update('update knowledge_articles set search_causes = repeat(?, 50001) where id = ?', ['a', $hub]));
        RawSql::expectAllowed(static fn () => DB::update('update knowledge_articles set search_causes = repeat(?, 50000) where id = ?', ['a', $hub]));
    });
});

describe('the row triggers', function (): void {
    it('has the four triggers and the two functions, each trigger firing on the text columns and the incident only', function (): void {
        $definitions = DB::table('pg_trigger')->where('tgname', 'like', '%\\_search\\_text\\_sync')->where('tgisinternal', false)->pluck('tgname')->all();
        $followUps = (string) DB::selectOne("select pg_get_triggerdef(oid) as def from pg_trigger where tgname = 'incident_follow_ups_search_text_sync'")->def;
        $timeline = (string) DB::selectOne("select pg_get_triggerdef(oid) as def from pg_trigger where tgname = 'incident_timeline_entries_search_text_sync'")->def;

        expect(knowledgeSearchSchemaTriggers())->toBe([
            'incident_actions_search_text_sync',
            'incident_causes_search_text_sync',
            'incident_follow_ups_search_text_sync',
            'incident_timeline_entries_search_text_sync',
        ])
            ->and($definitions)->toHaveCount(4)
            ->and(knowledgeSearchSchemaFunctions())->toBe(['kokpit_refresh_incident_search_text', 'kokpit_sync_incident_search_text'])
            ->and($followUps)->toContain('AFTER INSERT OR DELETE OR UPDATE OF title, details, incident_id')
            ->not->toContain('status')
            ->not->toContain('task_id')
            ->and($timeline)->toContain('occurred_at');
    });

    it('keeps the section and the vector of the hub current through insert, update and delete of a row', function (string $table, string $section, string $column, array $extra): void {
        $hub = knowledgeSearchSchemaHub();
        $row = knowledgeSearchSchemaRow($table, $hub, [...$extra, $column => 'Example alphaword one']);

        expect(knowledgeSearchSchemaDocument($hub)->{$section})->toBe('Example alphaword one')
            ->and(knowledgeSearchSchemaMatches($hub, 'alphaword'))->toBeTrue();

        DB::table($table)->where('id', $row)->update([$column => 'Example betaword two']);

        expect(knowledgeSearchSchemaDocument($hub)->{$section})->toBe('Example betaword two')
            ->and(knowledgeSearchSchemaMatches($hub, 'alphaword'))->toBeFalse()
            ->and(knowledgeSearchSchemaMatches($hub, 'betaword'))->toBeTrue();

        DB::table($table)->where('id', $row)->delete();

        expect(knowledgeSearchSchemaDocument($hub)->{$section})->toBeNull()
            ->and(knowledgeSearchSchemaMatches($hub, 'betaword'))->toBeFalse();
    })->with([
        'cause' => ['incident_causes', 'search_causes', 'text', ['state' => 'hypothesis']],
        'timeline entry' => ['incident_timeline_entries', 'search_timeline', 'text', ['occurred_at' => '2026-11-01 10:00:00+00']],
        'action' => ['incident_actions', 'search_actions', 'text', []],
        'follow-up' => ['incident_follow_ups', 'search_follow_ups', 'title', []],
    ]);

    it('holds the title and the details of a follow-up and finds a change of the details', function (): void {
        $hub = knowledgeSearchSchemaHub();
        $row = knowledgeSearchSchemaRow('incident_follow_ups', $hub, ['title' => 'Example titlealpha', 'details' => 'Example detailsbeta']);

        expect(knowledgeSearchSchemaDocument($hub)->search_follow_ups)->toBe("Example titlealpha\nExample detailsbeta")
            ->and(knowledgeSearchSchemaMatches($hub, 'detailsbeta'))->toBeTrue();

        DB::table('incident_follow_ups')->where('id', $row)->update(['details' => 'Example detailsgamma']);

        expect(knowledgeSearchSchemaMatches($hub, 'detailsbeta'))->toBeFalse()
            ->and(knowledgeSearchSchemaMatches($hub, 'detailsgamma'))->toBeTrue();

        DB::table('incident_follow_ups')->where('id', $row)->update(['details' => null]);

        expect(knowledgeSearchSchemaDocument($hub)->search_follow_ups)->toBe('Example titlealpha');
    });

    it('lists the rows of a section in their order: causes by creation, the timeline by the time of occurrence', function (): void {
        $hub = knowledgeSearchSchemaHub();

        knowledgeSearchSchemaRow('incident_causes', $hub, ['state' => 'hypothesis', 'text' => 'second cause', 'created_at' => '2026-11-01 12:00:00+00']);
        knowledgeSearchSchemaRow('incident_causes', $hub, ['state' => 'hypothesis', 'text' => 'first cause', 'created_at' => '2026-11-01 11:00:00+00']);

        // The timeline is ordered by when it happened, whatever the order of entry.
        knowledgeSearchSchemaRow('incident_timeline_entries', $hub, ['occurred_at' => '2026-11-01 09:30:00+00', 'text' => 'later entry', 'created_at' => '2026-11-01 08:00:00+00']);
        knowledgeSearchSchemaRow('incident_timeline_entries', $hub, ['occurred_at' => '2026-11-01 09:00:00+00', 'text' => 'earlier entry', 'created_at' => '2026-11-01 08:30:00+00']);

        $document = knowledgeSearchSchemaDocument($hub);

        expect($document->search_causes)->toBe("first cause\nsecond cause")
            ->and($document->search_timeline)->toBe("earlier entry\nlater entry");
    });

    it('moves the text of a row that changes its incident from the old hub to the new one', function (): void {
        $first = knowledgeSearchSchemaHub();
        $second = knowledgeSearchSchemaHub();
        $row = knowledgeSearchSchemaRow('incident_causes', $first, ['state' => 'hypothesis', 'text' => 'Example movingword']);

        DB::table('incident_causes')->where('id', $row)->update(['incident_id' => $second]);

        expect(knowledgeSearchSchemaDocument($first)->search_causes)->toBeNull()
            ->and(knowledgeSearchSchemaDocument($second)->search_causes)->toBe('Example movingword');
    });

    it('does not touch the hub for a change that is not text: a status, a task link or a timestamp', function (): void {
        $hub = knowledgeSearchSchemaHub();
        $followUp = knowledgeSearchSchemaRow('incident_follow_ups', $hub, ['title' => 'Example follow-up']);
        $cause = knowledgeSearchSchemaRow('incident_causes', $hub, ['state' => 'hypothesis', 'text' => 'Example cause']);
        $task = app(PartnerContext::class)->runAsSystem(static fn (): string => (string) Task::factory()->create()->getKey());

        // A sentinel in place of the section: a refresh would overwrite it, no refresh leaves it as it is.
        DB::update("update knowledge_articles set search_follow_ups = 'sentinel', search_causes = 'sentinel' where id = ?", [$hub]);

        DB::table('incident_follow_ups')->where('id', $followUp)->update(['status' => 'done']);
        DB::table('incident_follow_ups')->where('id', $followUp)->update(['task_id' => $task, 'task_linked_at' => now(), 'due_date' => '2026-12-01']);
        DB::table('incident_causes')->where('id', $cause)->update(['state' => 'confirmed', 'updated_at' => now()->addMinute()]);

        $document = knowledgeSearchSchemaDocument($hub);

        expect($document->search_follow_ups)->toBe('sentinel')
            ->and($document->search_causes)->toBe('sentinel');

        DB::table('incident_follow_ups')->where('id', $followUp)->update(['title' => 'Example renamed follow-up']);

        expect(knowledgeSearchSchemaDocument($hub)->search_follow_ups)->toBe('Example renamed follow-up');
    });

    it('changes neither the edit time, the version, the update time nor the activity of the hub', function (): void {
        $rows = KnowledgeSearchCorpus::hubWithRows();
        $hubId = (string) $rows['hub']->getKey();

        $before = knowledgeSearchSchemaDocument($hubId);
        $activity = knowledgeSearchSchemaActivity($hubId);

        app(PartnerContext::class)->runAsSystem(static function () use ($rows): void {
            $rows['cause']->forceFill(['text' => 'Example changed cause'])->save();
            $rows['timeline']->forceFill(['text' => 'Example changed timeline'])->save();
            $rows['action']->forceFill(['text' => 'Example changed action'])->save();
            $rows['follow_up']->forceFill(['title' => 'Example changed follow-up'])->save();
            $rows['cause']->delete();
        });

        $after = knowledgeSearchSchemaDocument($hubId);

        expect($after->edited_at)->toBe($before->edited_at)
            ->and($after->version_no)->toBe($before->version_no)
            ->and($after->updated_at)->toBe($before->updated_at)
            ->and(knowledgeSearchSchemaActivity($hubId))->toBe($activity)
            ->and($after->search_timeline)->toBe('Example changed timeline')
            ->and($after->search_causes)->toBeNull();
    });
});

describe('the cap of a section', function (): void {
    it('cuts a section at 50000 characters and still accepts a further row', function (): void {
        $hub = knowledgeSearchSchemaHub();

        for ($number = 0; $number < 30; $number++) {
            knowledgeSearchSchemaRow('incident_causes', $hub, [
                'state' => 'hypothesis',
                'text' => str_repeat(chr(97 + ($number % 26)), 2000),
                'created_at' => now()->addSeconds($number),
            ]);
        }

        $length = static fn (): int => (int) DB::selectOne('select char_length(search_causes) as n from knowledge_articles where id = ?', [$hub])->n;

        expect($length())->toBe(50000);

        RawSql::expectAllowed(static fn () => knowledgeSearchSchemaRow('incident_causes', $hub, [
            'state' => 'hypothesis',
            'text' => str_repeat('z', 2000),
            'created_at' => now()->addMinute(),
        ]));

        expect($length())->toBe(50000);
    });
});

describe('the backfill and the rollback of the row text', function (): void {
    it('empties the sections on rollback and fills them from the rows that exist when it runs up again', function (): void {
        $hub = knowledgeSearchSchemaHub();
        knowledgeSearchSchemaRow('incident_causes', $hub, ['state' => 'hypothesis', 'text' => 'Example before rollback']);

        $migration = knowledgeSearchSchemaRowTextMigration();
        $migration->down();

        expect(knowledgeSearchSchemaDocument($hub)->search_causes)->toBeNull()
            ->and(knowledgeSearchSchemaTriggers())->toBe([])
            ->and(knowledgeSearchSchemaFunctions())->toBe([])
            ->and(knowledgeSearchSchemaTrigramNames())->toBe([]);

        // With no trigger a row written now leaves the section empty: only the backfill can pick it up.
        knowledgeSearchSchemaRow('incident_causes', $hub, ['state' => 'hypothesis', 'text' => 'Example written meanwhile']);

        expect(knowledgeSearchSchemaDocument($hub)->search_causes)->toBeNull();

        $migration->up();

        expect(knowledgeSearchSchemaDocument($hub)->search_causes)->toContain('Example before rollback')
            ->toContain('Example written meanwhile')
            ->and(knowledgeSearchSchemaMatches($hub, 'meanwhile'))->toBeTrue()
            ->and(knowledgeSearchSchemaTriggers())->toHaveCount(4)
            ->and(knowledgeSearchSchemaTrigramNames())->toBe(knowledgeSearchSchemaTrigramIndexes());
    });

    it('has the six trigram indexes over the wrapper of the shared search convention', function (): void {
        expect(knowledgeSearchSchemaTrigramNames())->toBe(knowledgeSearchSchemaTrigramIndexes());

        foreach (DB::table('pg_indexes')->whereIn('indexname', knowledgeSearchSchemaTrigramIndexes())->pluck('indexdef') as $definition) {
            expect((string) $definition)->toContain('USING gin')
                ->toContain('kokpit_search_text(')
                ->toContain('gin_trgm_ops');
        }
    });

    it('removes the configuration, the columns, the functions and the triggers on rollback of both and restores them going forward', function (): void {
        KnowledgeSearchCorpus::czech();
        KnowledgeSearchCorpus::hubWithRows();

        knowledgeSearchSchemaRowTextMigration()->down();
        knowledgeSearchSchemaDocumentMigration()->down();

        $config = DB::selectOne("select 1 as present from pg_ts_config c join pg_namespace n on n.oid = c.cfgnamespace where c.cfgname = 'kokpit_cs' and n.nspname = 'public'");

        expect($config)->toBeNull()
            ->and(knowledgeSearchSchemaColumns())->toBe([])
            ->and(knowledgeSearchSchemaFunctions())->toBe([])
            ->and(knowledgeSearchSchemaTriggers())->toBe([])
            ->and(knowledgeSearchSchemaTrigramNames())->toBe([]);

        knowledgeSearchSchemaDocumentMigration()->up();
        knowledgeSearchSchemaRowTextMigration()->up();

        $titles = array_map(
            static fn ($hit): string => $hit->article->title,
            KnowledgeSearch::forViewer()->search(SearchQuery::parse('zlutoucky'), SearchFilters::none())->items(),
        );
        $rowWord = array_map(
            static fn ($hit): string => $hit->article->title,
            KnowledgeSearch::forViewer()->search(SearchQuery::parse('quokkafollowup'), SearchFilters::none())->items(),
        );

        expect(knowledgeSearchSchemaColumns())->toBe(['search_actions', 'search_causes', 'search_follow_ups', 'search_timeline', 'search_vector'])
            ->and(knowledgeSearchSchemaFunctions())->toBe(['kokpit_refresh_incident_search_text', 'kokpit_sync_incident_search_text'])
            ->and(knowledgeSearchSchemaTriggers())->toHaveCount(4)
            ->and($titles)->toBe(['Příliš žluťoučký kůň'])
            ->and($rowWord)->toBe(['Example row-text hub']);
    });
});

describe('the indexes are used by the query the application builds', function (): void {
    it('reaches the vector, the body and the follow-up section through their GIN indexes for a fragment of a path', function (): void {
        KnowledgeSearchCorpus::technical();

        DB::flushQueryLog();
        DB::enableQueryLog();
        KnowledgeSearch::forViewer()->search(SearchQuery::parse('nginx'), SearchFilters::none());
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $select = array_values(array_filter($log, static fn (array $entry): bool => str_contains((string) $entry['query'], ' limit ') && str_contains((string) $entry['query'], 'kokpit_search_text')));

        expect($select)->not->toBe([]);

        $plan = knowledgeSearchSchemaPlan((string) $select[0]['query'], $select[0]['bindings']);

        expect($plan)->toContain('Bitmap Index Scan')
            ->toContain('knowledge_articles_search_vector_index')
            ->toContain('knowledge_articles_body_md_search_index')
            ->toContain('knowledge_articles_search_follow_ups_search_index');
    });
});
