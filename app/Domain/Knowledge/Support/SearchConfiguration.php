<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Support;

use Illuminate\Support\Facades\DB;

/**
 * The full-text configuration of the knowledge search (SRCH-02).
 *
 * `public.kokpit_cs` copies the `simple` configuration and maps the word token types through `unaccent`, so a search
 * for `kun` finds `kůň`. The migration of the knowledge search creates it (guarded: an existing configuration is left
 * as it is, and a database owner may create it first when the migrating role has no CREATE on schema public).
 * `kokpit:deploy:verify` uses both methods below, so a database that lacks the configuration or folds without
 * `unaccent` never takes traffic.
 */
final class SearchConfiguration
{
    public const string NAME = 'kokpit_cs';

    public const string QUALIFIED = 'public.kokpit_cs';

    /** Czech text with diacritics and capitals that the configuration must fold. */
    public const string SAMPLE = 'Žluťoučký KŮŇ';

    /** The tsvector the sample must produce when the mapping is right (lexemes in lower case, without diacritics). */
    public const string FOLDED = "'kun':2 'zlutoucky':1";

    /**
     * Whether the configuration exists in the schema public.
     *
     * The name is bound, never concatenated, so nothing a caller passes reaches the SQL as it is.
     */
    public static function isAvailable(?string $name = null): bool
    {
        return DB::selectOne(
            'select 1 as present from pg_ts_config c join pg_namespace n on n.oid = c.cfgnamespace where c.cfgname = ? and n.nspname = ?',
            [$name ?? self::NAME, 'public'],
        ) !== null;
    }

    /**
     * Whether the configuration folds the sample to the lexemes without diacritics.
     *
     * Only the sample is bound; the configuration name is a constant, so the text is not injectable.
     */
    public static function foldsCzech(): bool
    {
        $row = DB::selectOne("select to_tsvector('".self::QUALIFIED."'::regconfig, ?::text)::text as folded", [self::SAMPLE]);

        return $row !== null && $row->folded === self::FOLDED;
    }
}
