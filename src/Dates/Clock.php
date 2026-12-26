<?php

namespace Forumwright\Calendar\Dates;

use DateTimeImmutable;
use DateTimeZone;
use IntlException;
use IntlTimeZone;
use Throwable;

/**
 * From the clock on a wall to a moment, and back. An event keeps "7 PM in New York"; which moment that is gets worked out
 * each time, so nothing has to be repaired when clocks change, or when a country decides that they don't anymore.
 */
final class Clock
{
    /** @var array<string, DateTimeZone> */
    private static array $zones = [];

    /**
     * The moment when that wall shows that time. Minutes past 1440 are on the next day. A time that doesn't exist because
     * the clocks go forward is moved by what they skip (2:30 becomes 3:30); of one that's there twice, it's the first.
     */
    public static function at(int $day, int $minutes, string $zone): int
    {
        // Not left to PHP: of an hour that's there twice it takes the first one in New York, and the second one in Berlin.
        $wall = $day * 86400 + $minutes * 60;
        $before = self::offset($wall - 86400, $zone);
        $after = self::offset($wall + 86400, $zone);
        if ($before === $after || self::offset($wall - $before, $zone) === $before || self::offset($wall - $after, $zone) !== $after) {
            return $wall - $before;
        }

        return $wall - $after;
    }

    /** @return array{int, int} the day and the minutes since midnight that a wall in this zone shows */
    public static function local(int $moment, string $zone): array
    {
        $there = $moment + self::offset($moment, $zone);
        $day = (int) floor($there / 86400);

        return [$day, intdiv($there - $day * 86400, 60)];
    }

    /**
     * Never an error: a site can move to a server that knows fewer names, and its events have to stay. What PHP doesn't know,
     * intl may know under another name. What nobody knows counts as UTC.
     */
    public static function zone(string $name): DateTimeZone
    {
        return self::$zones[$name] ??= self::php($name) ?? self::same($name) ?? new DateTimeZone('UTC');
    }

    public static function knows(string $name): bool
    {
        return self::php($name) !== null || self::same($name) !== null;
    }

    /** Seconds from UTC, at that moment. */
    public static function offset(int $moment, string $zone): int
    {
        return self::zone($zone)->getOffset(new DateTimeImmutable('@'.$moment));
    }

    private static function php(string $name): ?DateTimeZone
    {
        if (preg_match('~^[A-Za-z][\w+-]*(/[\w+-]+){0,2}$~D', $name) !== 1) {
            return null; // "+02:00" and "EST5EDT4" would be taken too, and don't say where
        }
        try {
            return new DateTimeZone($name);
        } catch (Throwable) {
            return null;
        }
    }

    private static function same(string $name): ?DateTimeZone
    {
        if (! class_exists(IntlTimeZone::class)) {
            return null;
        }
        try {
            for ($i = 0, $n = IntlTimeZone::countEquivalentIDs($name); $i < $n; $i++) {
                if (($zone = self::php((string) IntlTimeZone::getEquivalentID($name, $i))) !== null) {
                    return $zone;
                }
            }
        } catch (IntlException) {
            // some servers have intl throw for a name nobody knows
        }

        return null;
    }
}
