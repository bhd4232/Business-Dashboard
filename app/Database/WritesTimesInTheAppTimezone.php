<?php

namespace App\Database;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Owner rule 2026-12-17, one timezone: a date or time handed straight to a query (a where clause, an insert or update
 * through the query builder) is written in the app's timezone. Laravel writes a time as its own clock reading, so a
 * time that came in as UTC ("...Z") would otherwise be stored six hours early in a database that holds Bangladesh time.
 */
trait WritesTimesInTheAppTimezone
{
    public function prepareBindings(array $bindings)
    {
        $zone = new DateTimeZone(\App\Support\LocalTime::zone());

        foreach ($bindings as $key => $value) {
            if ($value instanceof DateTimeInterface && $value->getTimezone()->getName() !== $zone->getName()) {
                $bindings[$key] = DateTimeImmutable::createFromInterface($value)->setTimezone($zone);
            }
        }

        return parent::prepareBindings($bindings);
    }
}
