<?php

namespace App\Models\Concerns;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/*
 * Produces exactly the same JSON date string as Eloquent's default
 * serializeDate() (Carbon::toJSON() => "YYYY-MM-DDTHH:mm:ss.uuuuuuZ" in UTC),
 * but via native DateTime::format() instead of Carbon::isoFormat().
 *
 * Carbon's isoFormat() costs ~0.13 ms per call; every model carries at least
 * created_at/updated_at, so listings and record payloads spent most of their
 * serialization time here. Years outside 1000-9999 fall back to the framework
 * implementation to keep its extended-year formatting.
 */
trait FastDateSerialization
{
    private static ?DateTimeZone $fastSerializationUtc = null;

    protected function serializeDate(DateTimeInterface $date)
    {
        $year = (int) $date->format('Y');

        if ($year < 1000 || $year > 9999) {
            return parent::serializeDate($date);
        }

        if ($date->getOffset() !== 0) {
            $date = DateTimeImmutable::createFromInterface($date)
                ->setTimezone(self::$fastSerializationUtc ??= new DateTimeZone('UTC'));
        }

        return $date->format('Y-m-d\TH:i:s.u\Z');
    }
}
