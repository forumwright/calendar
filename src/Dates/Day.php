<?php

namespace Forumwright\Calendar\Dates;

/**
 * A day without a clock and without a zone: the number of days since January 1, 1970. March 16 is March 16 everywhere, and a
 * number can't slip by an hour the way a midnight in some zone can.
 */
final class Day
{
    /** December 31, 9999: how "goes on forever" is written in the database, so an index finds it like any other day. */
    public const FOREVER = 2932896;

    public static function make(int $year, int $month, int $day): int
    {
        return intdiv((int) gmmktime(0, 0, 0, $month, $day, $year), 86400);
    }

    /** "2027-03-16", also with a time behind it, as some databases give it. */
    public static function of(string $date): int
    {
        return self::make((int) substr($date, 0, 4), (int) substr($date, 5, 2), (int) substr($date, 8, 2));
    }

    public static function text(int $day): string
    {
        return gmdate('Y-m-d', $day * 86400);
    }

    /** @return array{int, int, int} year, month, day */
    public static function parts(int $day): array
    {
        return array_map(intval(...), explode('-', self::text($day)));
    }

    /** 0 is Sunday, 6 is Saturday. */
    public static function weekday(int $day): int
    {
        return (($day % 7) + 11) % 7; // January 1, 1970 was a Thursday
    }

    public static function inMonth(int $year, int $month): int
    {
        return (int) gmdate('t', (int) gmmktime(0, 0, 0, $month, 1, $year));
    }
}
