<?php

namespace Forumwright\Calendar\Dates;

use Generator;
use InvalidArgumentException;

/**
 * How an event repeats. Only the rule is ever kept, never a list of dates, so there's nothing that can run out or get lost.
 * Asked for the days between two others it begins to count there, not at the first date: a weekly event from 2019 costs as
 * much as one from last week.
 *
 * Months without a 31st, and years without a February 29, are left out, as other calendars do it. Whoever wants the end of
 * each month says By::LastDay.
 */
final readonly class Rule
{
    /** The most that "every 2, 3, 4 …" may say. */
    private const MOST = ['day' => 366, 'week' => 52, 'month' => 24, 'year' => 10];

    /** @var list<int> for weeks: 0 is Sunday; in the order in which they come in a week */
    public array $weekdays;

    /**
     * @param  list<int>  $weekdays
     * @param  int|null  $nth  for By::Weekday: 1 to 5, or -1 for the last one in the month
     * @param  int  $weekStart  on which day "every other week" turns over; it stays with the rule, whatever the site shows later
     */
    public function __construct(
        public Unit $unit,
        public int $every = 1,
        array $weekdays = [],
        public By $by = By::Date,
        public ?int $nth = null,
        public int $weekStart = 1,
    ) {
        $weekdays = array_values(array_unique($weekdays));
        usort($weekdays, fn (int $a, int $b) => ($a - $weekStart + 7) % 7 <=> ($b - $weekStart + 7) % 7);
        $this->weekdays = $weekdays;
        $fine = $every >= 1 && $every <= self::MOST[$unit->value] && $weekStart >= 0 && $weekStart <= 6
            && ($unit !== Unit::Week || ($weekdays !== [] && min($weekdays) >= 0 && max($weekdays) <= 6))
            && ($by !== By::Weekday || in_array($nth, [1, 2, 3, 4, 5, -1], true));
        if (! $fine) {
            throw new InvalidArgumentException('That isn’t a rule for repeating.');
        }
    }

    /**
     * The days it falls on, from $from to $to, both included, in order. $first is the event's first date: a month or year
     * takes its date, or its day of the week, from there.
     *
     * @return Generator<int, int>
     */
    public function days(int $first, int $from, int $to): Generator
    {
        $from = max($from, $first);
        if ($from > $to) {
            return;
        }
        if ($this->unit === Unit::Day) {
            for ($day = $first + intdiv($from - $first + $this->every - 1, $this->every) * $this->every; $day <= $to; $day += $this->every) {
                yield $day;
            }
        } elseif ($this->unit === Unit::Week) {
            $week = $first - (Day::weekday($first) - $this->weekStart + 7) % 7;
            $step = 7 * $this->every;
            for ($week += intdiv($from - $week, $step) * $step; $week <= $to; $week += $step) {
                foreach ($this->weekdays as $weekday) {
                    $day = $week + ($weekday - $this->weekStart + 7) % 7;
                    if ($day >= $from && $day <= $to) {
                        yield $day;
                    }
                }
            }
        } else {
            [$year, $month] = Day::parts($first);
            [$fromYear, $fromMonth] = Day::parts($from);
            $step = $this->every * ($this->unit === Unit::Year ? 12 : 1);
            $start = $year * 12 + $month - 1;
            for ($at = $start + intdiv($fromYear * 12 + $fromMonth - 1 - $start, $step) * $step; Day::make(intdiv($at, 12), $at % 12 + 1, 1) <= $to; $at += $step) {
                $day = $this->inMonth($first, intdiv($at, 12), $at % 12 + 1);
                if ($day !== null && $day >= $from && $day <= $to) {
                    yield $day;
                }
            }
        }
    }

    /** The first day on or after this one that the rule falls on, for an event that begins there. */
    public function begin(int $day): int
    {
        if ($this->unit === Unit::Week) {
            while (! in_array(Day::weekday($day), $this->weekdays, true)) {
                $day++;
            }
        } elseif ($this->by === By::LastDay) {
            [$year, $month] = Day::parts($day);
            $day = Day::make($year, $month, Day::inMonth($year, $month));
        } elseif ($this->by === By::Weekday && $this->unit !== Unit::Day) {
            // "the fourth Thursday" begun on a Thursday that isn't the fourth: the next one that is, in this month or a later one
            [$year, $month] = Day::parts($day);
            for ($at = $year * 12 + $month - 1; ; $at++) {
                $hit = $this->inMonth($day, intdiv($at, 12), $at % 12 + 1);
                if ($hit !== null && $hit >= $day) {
                    return $hit;
                }
            }
        }

        return $day;
    }

    /** The first day after this one, or null when there's none before $last. */
    public function after(int $first, int $day, int $last = Day::FOREVER): ?int
    {
        $days = $this->days($first, $day + 1, min($last, max($day, $first) + $this->reach()));

        return $days->valid() ? $days->current() : null;
    }

    /** The last day before this one, or null. */
    public function before(int $first, int $day): ?int
    {
        $found = null;
        foreach ($this->days($first, $day - $this->reach(), $day - 1) as $found) {
            // the last one counts
        }

        return $found;
    }

    /**
     * The earliest date from this day on, had it always gone by this rule: whoever changes "all of them" does it on one date in
     * the middle, and that one has to be among them.
     */
    public function since(int $first, int $from): int
    {
        if ($first <= $from) {
            return $first;
        }
        if ($this->unit === Unit::Day || $this->unit === Unit::Week) {
            $step = $this->every * ($this->unit === Unit::Week ? 7 : 1);
            $start = $first - intdiv($first - $from + $step - 1, $step) * $step;
        } else {
            [$year, $month] = Day::parts($first);
            $start = $first;
            for ($at = $year * 12 + $month - 1; $start > $from; $at -= $this->every * ($this->unit === Unit::Year ? 12 : 1)) {
                $start = $this->inMonth($first, intdiv($at, 12), $at % 12 + 1) ?? $start; // not every month has a 31st
            }
        }

        return $this->days($start, $from, $first)->current();
    }

    /** About how many days lie between two dates. */
    public function gap(): float
    {
        return $this->every * match ($this->unit) {
            Unit::Day => 1,
            Unit::Week => 7 / count($this->weekdays),
            Unit::Month => 30,
            Unit::Year => 365,
        };
    }

    /** The day of the $count-th date: "8 times" is turned into a last day once, when it's saved. */
    public function last(int $first, int $count): int
    {
        foreach ($this->days($first, $first, Day::FOREVER) as $day) {
            if (--$count <= 0) {
                return $day;
            }
        }

        return $first;
    }

    /** As calendar programs write it (RFC 5545), without its end. */
    public function ical(int $first): string
    {
        $names = ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'];
        [, $month, $date] = Day::parts($first);
        $parts = [['day' => 'FREQ=DAILY', 'week' => 'FREQ=WEEKLY', 'month' => 'FREQ=MONTHLY', 'year' => 'FREQ=YEARLY'][$this->unit->value]];
        if ($this->every > 1) {
            $parts[] = 'INTERVAL='.$this->every;
        }
        if ($this->unit === Unit::Week) {
            $parts[] = 'BYDAY='.implode(',', array_map(fn (int $d) => $names[$d], $this->weekdays));
            $parts[] = 'WKST='.$names[$this->weekStart];
        }
        if ($this->unit === Unit::Year) {
            $parts[] = 'BYMONTH='.$month;
        }
        if ($this->unit === Unit::Month || $this->unit === Unit::Year) {
            $parts[] = match ($this->by) {
                By::Date => 'BYMONTHDAY='.$date,
                By::LastDay => 'BYMONTHDAY=-1',
                By::Weekday => 'BYDAY='.$this->nth.$names[Day::weekday($first)],
            };
        }

        return implode(';', $parts);
    }

    private function inMonth(int $first, int $year, int $month): ?int
    {
        $length = Day::inMonth($year, $month);
        if ($this->by === By::LastDay) {
            return Day::make($year, $month, $length);
        }
        if ($this->by === By::Date) {
            $date = Day::parts($first)[2];

            return $date <= $length ? Day::make($year, $month, $date) : null;
        }
        if ($this->nth === -1) {
            $end = Day::make($year, $month, $length);

            return $end - (Day::weekday($end) - Day::weekday($first) + 7) % 7;
        }
        $one = Day::make($year, $month, 1);
        $day = $one + (Day::weekday($first) - Day::weekday($one) + 7) % 7 + ((int) $this->nth - 1) * 7;

        return $day < $one + $length ? $day : null;
    }

    /**
     * Within this many days there's always another date. Years can be long: February 29 comes after eight of them around 2100,
     * and a fifth Sunday in February only every 28 to 40. Looking goes month by month, so that's a few dozen steps at most.
     */
    private function reach(): int
    {
        return match ($this->unit) {
            Unit::Day => $this->every,
            Unit::Week => 7 * $this->every + 7,
            Unit::Month => $this->every % 12 === 0 ? 40 * 366 * intdiv($this->every, 12) : 372 * $this->every + 372,
            Unit::Year => 40 * 366 * $this->every,
        };
    }
}
