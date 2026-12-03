<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the PostgreSQL catalogue and applies the schema convention rules.
 *
 * Every rule is a pure function over catalogue rows, so a self-check can feed
 * it a synthetic violating row and prove the rule is able to fail. The rows
 * come from pg_catalog, which means a table added by any later migration is
 * checked without anyone listing it.
 *
 * @phpstan-type Column object{tbl: string, col: string, udt: string, typ: string, auto_inc: bool, is_fk: bool, is_single_pk: bool, default_expr: string|null}
 */
final class PgSchema
{
    /**
     * Columns allowed to break rule R1 and R2, each with the reason.
     * Keys are `table.column`. Every entry must still exist (rule R5).
     *
     * @var array<string, string>
     */
    public const array EXEMPT = [
        'migrations.id' => 'Laravel migrator table, created by the framework with an integer key',
        'oauth_access_tokens.id' => 'the 80-character identifier league/oauth2-server generates, the jti of the JWT; Passport looks the row up by it',
        'oauth_auth_codes.id' => 'the 80-character identifier league/oauth2-server generates and carries inside the encrypted authorization code',
        'oauth_refresh_tokens.id' => 'the 80-character identifier league/oauth2-server generates and carries inside the encrypted refresh token',
        'oauth_refresh_tokens.access_token_id' => 'foreign key to oauth_access_tokens.id, the league identifier of the access token',
        'failed_jobs.id' => 'framework failed-job store keys rows by its uuid column',
        'sessions.id' => 'opaque session string; sessions.user_id is still checked',
        'password_reset_tokens.email' => 'framework table keyed by e-mail',
        'tasks.parent_depth' => 'generated depth discriminator (0 for a subtask) in the composite parent key, not an identifier',
        'transactions.type' => 'income or expense, a member of the composite category key (category_id, type) of the transaction, not an identifier',
        'transaction_categories.type' => 'income or expense, a member of the composite parent key and of the key a transaction points at, not an identifier',
        'transaction_categories.parent_depth' => 'generated depth discriminator (0 for a child) in the composite parent key, not an identifier',
        'invoice_payments.currency' => 'currency code of the payment, a member of the composite key (invoice_id, currency) that ties it to the currency of its document, not an identifier',
        'payment_links.currency' => 'currency code of the link, a member of the composite key (invoice_id, currency) that ties it to the currency of its document, not an identifier',
        'payment_links.stripe_link_id' => 'the text id Stripe assigns to the payment link (plink_...), unique through payment_links_stripe_link_id_unique, not an identifier of this database',
        'card_payments.stripe_event_id' => 'the text event id Stripe assigns (evt_...), unique through card_payments_event_unique, not an identifier of this database',
        'card_payments.stripe_session_id' => 'the text id Stripe assigns to the checkout session (cs_...), unique through card_payments_session_unique, not an identifier of this database',
        'card_payments.stripe_payment_intent_id' => 'the text id Stripe assigns to the payment intent (pi_...), unique among payments through card_payments_payment_intent_unique, not an identifier of this database',
        'card_payments.stripe_refund_id' => 'the text id Stripe assigns to a refund (re_...), unique through card_payments_refund_unique, not an identifier of this database',
        'card_payments.stripe_link_id' => 'the text id Stripe assigns to the payment link (plink_...) the payment came through, kept as reported, not an identifier of this database',
        'webhook_calls.event_id' => 'the text event id Stripe assigns (evt_...), unique per config name through a partial unique index, not an identifier of this database',
        'knowledge_articles.parent_kind' => 'the kind of the parent (always incident), a member of the composite key (parent_id, parent_kind) that proves the parent of a sub-page is an incident, not an identifier',
        'incident_actions.incident_kind' => 'the kind of the bound article, a member of the composite foreign key that proves the entry belongs to an article of the right kind, not an identifier',
        'incident_causes.incident_kind' => 'the kind of the bound article, a member of the composite foreign key that proves the entry belongs to an article of the right kind, not an identifier',
        'incident_follow_ups.incident_kind' => 'the kind of the bound article, a member of the composite foreign key that proves the entry belongs to an article of the right kind, not an identifier',
        'incident_timeline_entries.incident_kind' => 'the kind of the bound article, a member of the composite foreign key that proves the entry belongs to an article of the right kind, not an identifier',
        'retrospective_time_overviews.retrospective_kind' => 'the kind of the bound article, a member of the composite foreign key that proves the entry belongs to an article of the right kind, not an identifier',
    ];

    /**
     * One row per column of every table in the current schema.
     *
     * @return Collection<int, Column>
     */
    public static function columns(): Collection
    {
        /** @var list<object> $rows */
        $rows = DB::select(<<<'SQL'
            SELECT c.relname AS tbl,
                   a.attname AS col,
                   a.atttypid::regtype::text AS udt,
                   format_type(a.atttypid, a.atttypmod) AS typ,
                   (a.attidentity <> '' OR coalesce(pg_get_expr(d.adbin, d.adrelid) LIKE 'nextval(%', false)) AS auto_inc,
                   EXISTS (SELECT 1 FROM pg_constraint k
                           WHERE k.conrelid = c.oid AND k.contype = 'f' AND a.attnum = ANY (k.conkey)) AS is_fk,
                   EXISTS (SELECT 1 FROM pg_constraint k
                           WHERE k.conrelid = c.oid AND k.contype = 'p'
                             AND array_length(k.conkey, 1) = 1 AND a.attnum = ANY (k.conkey)) AS is_single_pk,
                   pg_get_expr(d.adbin, d.adrelid) AS default_expr
            FROM pg_attribute a
            JOIN pg_class c ON c.oid = a.attrelid AND c.relkind IN ('r', 'p')
            JOIN pg_namespace n ON n.oid = c.relnamespace AND n.nspname = current_schema()
            LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
            WHERE a.attnum > 0 AND NOT a.attisdropped
            ORDER BY c.relname, a.attnum
        SQL);

        /** @var Collection<int, Column> */
        return collect($rows);
    }

    /**
     * R1: id, *_id, foreign key and single-column primary key columns are uuid.
     *
     * @param  Collection<int, Column>  $columns
     * @param  array<string, string>  $exempt
     * @return list<string>
     */
    public static function nonUuidKeys(Collection $columns, array $exempt = self::EXEMPT): array
    {
        return self::names($columns->filter(
            fn (object $c): bool => ($c->col === 'id' || str_ends_with($c->col, '_id') || $c->is_fk || $c->is_single_pk)
                && ! isset($exempt["{$c->tbl}.{$c->col}"])
                && $c->udt !== 'uuid',
        ));
    }

    /**
     * R2: no identity column and no nextval() default.
     *
     * @param  Collection<int, Column>  $columns
     * @param  array<string, string>  $exempt
     * @return list<string>
     */
    public static function autoIncrementing(Collection $columns, array $exempt = self::EXEMPT): array
    {
        return self::names($columns->filter(
            fn (object $c): bool => $c->auto_inc && ! isset($exempt["{$c->tbl}.{$c->col}"]),
        ));
    }

    /**
     * R3: every <x>_type column with a sibling <x>_id has a uuid sibling.
     *
     * @param  Collection<int, Column>  $columns
     * @return list<string>
     */
    public static function nonUuidMorphKeys(Collection $columns): array
    {
        $byName = $columns->keyBy(fn (object $c): string => "{$c->tbl}.{$c->col}");

        return self::names($columns
            ->filter(fn (object $c): bool => str_ends_with($c->col, '_type'))
            ->map(fn (object $c): ?object => $byName->get($c->tbl.'.'.substr($c->col, 0, -5).'_id'))
            ->filter(fn (?object $sibling): bool => $sibling !== null && $sibling->udt !== 'uuid'));
    }

    /**
     * R4: no timestamp without time zone anywhere.
     *
     * @param  Collection<int, Column>  $columns
     * @return list<string>
     */
    public static function timestampsWithoutZone(Collection $columns): array
    {
        return self::names($columns->filter(
            fn (object $c): bool => str_starts_with($c->typ, 'timestamp') && str_contains($c->typ, 'without time zone'),
        ));
    }

    /**
     * R5: exempt entries that no longer name an existing column.
     *
     * @param  Collection<int, Column>  $columns
     * @param  array<string, string>  $exempt
     * @return list<string>
     */
    public static function staleExemptions(Collection $columns, array $exempt = self::EXEMPT): array
    {
        $existing = $columns->map(fn (object $c): string => "{$c->tbl}.{$c->col}")->all();
        $stale = array_values(array_diff(array_keys($exempt), $existing));
        sort($stale);

        return $stale;
    }

    /**
     * R6: every single-column uuid primary key defaults to uuidv7().
     *
     * @param  Collection<int, Column>  $columns
     * @return list<string>
     */
    public static function missingUuidv7Default(Collection $columns): array
    {
        return self::names($columns->filter(
            fn (object $c): bool => $c->is_single_pk && $c->udt === 'uuid' && $c->default_expr !== 'uuidv7()',
        ));
    }

    /**
     * R9 input: the `<x>_type` morph columns, i.e. those with a sibling `<x>_id`.
     *
     * @param  Collection<int, Column>  $columns
     * @return list<array{string, string}> table and column pairs, sorted
     */
    public static function morphTypeColumns(Collection $columns): array
    {
        $names = $columns->map(fn (object $c): string => "{$c->tbl}.{$c->col}")->all();

        $pairs = $columns
            ->filter(fn (object $c): bool => str_ends_with($c->col, '_type')
                && in_array($c->tbl.'.'.substr($c->col, 0, -5).'_id', $names, true))
            ->map(fn (object $c): array => [$c->tbl, $c->col])
            ->values()
            ->all();
        usort($pairs, fn (array $a, array $b): int => $a <=> $b);

        return $pairs;
    }

    /**
     * R9: stored morph type values that are not a key of the morph map.
     *
     * @param  array<string, list<string>>  $storedTypes  `table.column` => distinct stored values
     * @param  array<string, class-string>  $morphMap
     * @return list<string> `table.column=value`, sorted
     */
    public static function unmappedMorphTypes(array $storedTypes, array $morphMap): array
    {
        $violations = [];

        foreach ($storedTypes as $column => $values) {
            foreach ($values as $value) {
                if (! array_key_exists($value, $morphMap)) {
                    $violations[] = "{$column}={$value}";
                }
            }
        }

        sort($violations);

        return $violations;
    }

    /**
     * @param  Collection<int, object>  $columns
     * @return list<string>
     */
    private static function names(Collection $columns): array
    {
        $names = $columns->map(fn (object $c): string => "{$c->tbl}.{$c->col}")->unique()->values()->all();
        sort($names);

        return $names;
    }
}
