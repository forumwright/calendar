<?php

namespace Forumwright\Calendar\Dates;

use InvalidArgumentException;

/**
 * When something is: a first day, the clock on a wall in one place (or whole days), and maybe a rule for repeating.
 *
 * The end is what the wall shows then, too. A night that begins at 11 PM and ends at 7 AM ends at 7, also on the one night of
 * the year that's an hour shorter.
 */
final readonly class When
{
    /** The longest one event may be, in days: a page has to know how far back something can have begun that's still on. */
    public const LONGEST = 62;

    /**
     * @param  int  $first  a day, as in Day
     * @param  int|null  $from  minutes since midnight; null: whole days
     * @param  int|null  $to  minutes since the midnight of the first day; more than 1440 is the next day
     * @param  int  $days  for whole days: how many
     * @param  int  $last  the last day the rule may fall on; Day::FOREVER: it goes on
     */
    private function __construct(
        public int $first,
        public ?int $from,
        public ?int $to,
        public int $days,
        public ?string $zone,
        public ?Rule $rule,
        public int $last,
    ) {}

    public static function whole(int $first, int $days = 1, ?Rule $rule = null, int $last = Day::FOREVER): self
    {
        if ($days < 1 || $days > self::LONGEST) {
            throw new InvalidArgumentException('An event is between 1 and '.self::LONGEST.' days long.');
        }

        return self::made($first, null, null, $days, null, $rule, $last);
    }

    public static function timed(int $first, int $from, int $to, string $zone, ?Rule $rule = null, int $last = Day::FOREVER): self
    {
        if ($from < 0 || $from >= 1440 || $to <= $from || $to > self::LONGEST * 1440) {
            throw new InvalidArgumentException('It has to end after it begins, and within '.self::LONGEST.' days.');
        }
        if (! Clock::knows($zone)) {
            throw new InvalidArgumentException('There’s no such time zone.');
        }

        return self::made($first, $from, $to, 1, $zone, $rule, $last);
    }

    /** The rule stops with the $count-th date. */
    public function times(int $count): self
    {
        return $this->rule === null ? $this : $this->until($this->rule->last($this->first, $count));
    }

    public function until(int $last): self
    {
        return new self($this->first, $this->from, $this->to, $this->days, $this->zone, $this->rule, $this->rule === null ? $this->first : max($this->first, $last));
    }

    /** The same, beginning on another day: the first one from there on that the rule falls on. */
    public function startingOn(int $day): self
    {
        return self::made($day, $this->from, $this->to, $this->days, $this->zone, $this->rule, $this->last);
    }

    /** The same time of day, once. */
    public function once(int $day): self
    {
        return self::made($day, $this->from, $this->to, $this->days, $this->zone, null, $day);
    }

    public function isWhole(): bool
    {
        return $this->from === null;
    }

    /** How many days after its first one it still touches, on the wall where it is. */
    public function reaches(): int
    {
        return $this->isWhole() ? $this->days - 1 : intdiv((int) $this->to - 1, 1440);
    }

    /** The last day anything of it happens. */
    public function over(): int
    {
        return $this->last === Day::FOREVER ? Day::FOREVER : $this->last + $this->reaches();
    }

    /** @return iterable<int> the days it falls on, from $from to $to */
    public function on(int $from, int $to): iterable
    {
        if ($this->rule === null) {
            return $this->first >= $from && $this->first <= $to ? [$this->first] : [];
        }

        return $this->rule->days($this->first, $from, min($to, $this->last));
    }

    public function after(int $day): ?int
    {
        return $this->rule === null ? ($this->first > $day ? $this->first : null) : $this->rule->after($this->first, $day, $this->last);
    }

    /**
     * The moments of the date on this day. Whole days have none of their own, so they're from midnight to midnight where the
     * reader is.
     *
     * @return array{int, int}
     */
    public function moments(int $day, string $reader): array
    {
        if ($this->isWhole()) {
            return [Clock::at($day, 0, $reader), Clock::at($day + $this->days, 0, $reader)];
        }
        $start = Clock::at($day, (int) $this->from, (string) $this->zone);

        return [$start, max($start + 60, Clock::at($day, (int) $this->to, (string) $this->zone))]; // 1:45 to 2:15 can shrink to nothing in the night the clocks go back
    }

    public function is(self $other): bool
    {
        return $this == $other;
    }

    /** Does it fall on the same kind of days and times, wherever it begins and ends? */
    public function sameAs(self $other): bool
    {
        return [$this->from, $this->to, $this->days, $this->zone] === [$other->from, $other->to, $other->days, $other->zone] && $this->rule == $other->rule;
    }

    private static function made(int $first, ?int $from, ?int $to, int $days, ?string $zone, ?Rule $rule, int $last): self
    {
        $first = $rule?->begin($first) ?? $first;

        return new self($first, $from, $to, $days, $zone, $rule, $rule === null ? $first : max($first, $last));
    }
}
