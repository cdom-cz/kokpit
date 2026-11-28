<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Support;

use App\Providers\LocalisationServiceProvider;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;

/**
 * How the time of an incident is shown and which zones it may be entered in (D-03).
 *
 * The instant is stored in UTC next to the IANA zone it was entered in. It is shown again in that zone with the zone
 * marked, for example "27. 11. 2026 14:05 (Europe/Prague)", so an incident entered from another zone never reads as a
 * time of the application zone. The zone allow-list is the PHP tz database; PostgreSQL only checks the shape of the
 * identifier.
 */
final class IncidentTime
{
    /**
     * The zone offered first in a form (the zone of the Admin's company).
     */
    public const string DEFAULT_ZONE = 'Europe/Prague';

    /**
     * Whether the identifier is a zone of the tz database, spelled exactly (case-sensitive).
     */
    public static function isKnownZone(string $zone): bool
    {
        return in_array($zone, DateTimeZone::listIdentifiers(), true);
    }

    /**
     * Every zone as identifier to identifier, for a select.
     *
     * @return array<string, string>
     */
    public static function zoneOptions(): array
    {
        $identifiers = DateTimeZone::listIdentifiers();

        return array_combine($identifiers, $identifiers);
    }

    /**
     * The instant in the zone, with the zone named: date and time in the application format, then the zone.
     */
    public static function format(CarbonInterface $instant, string $zone): string
    {
        return __('knowledge.incidents.meta.occurred', [
            'time' => CarbonImmutable::instance($instant)->setTimezone($zone)->format(LocalisationServiceProvider::DATE_TIME_FORMAT),
            'zone' => $zone,
        ]);
    }
}
