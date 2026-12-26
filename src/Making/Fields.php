<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Dates\By;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\Rule;
use Forumwright\Calendar\Dates\Unit;
use Forumwright\Calendar\Dates\When;
use InvalidArgumentException;

/**
 * "When" as a form has it, and as an event has it: one turned into the other. A form's fields are plain text and numbers, because
 * that's what a browser sends.
 */
trait Fields
{
    public bool $whole = false;

    public string $startsOn = '';

    public string $startsAt = '19:00';

    /** For whole days always; for a time only when it goes past the next midnight. */
    public string $endsOn = '';

    public string $endsAt = '20:00';

    public string $zone = '';

    /** never, day, week, month, year */
    public string $repeat = 'never';

    public int $every = 1;

    /** @var list<int|string> */
    public array $weekdays = [];

    /** For months and years: date, nth or last. */
    public string $by = 'date';

    /** never, on, times */
    public string $until = 'never';

    public string $untilOn = '';

    public int $times = 8;

    /** @throws InvalidArgumentException when it isn't one yet */
    private function toWhen(): When
    {
        $first = $this->toDay($this->startsOn);
        $rule = $this->toRule($first);
        if ($this->whole) {
            $last = $this->endsOn === '' ? $first : $this->toDay($this->endsOn);

            return $this->ended(When::whole($first, $last - $first + 1, $rule));
        }
        [$from, $to] = [$this->toMinute($this->startsAt), $this->toMinute($this->endsAt)];
        $over = $this->endsOn === '' ? 0 : $this->toDay($this->endsOn) - $first;
        if ($over < 0) {
            throw new InvalidArgumentException('It ends before it begins.');
        }

        // "9 PM to 1 AM" is the next day without anybody saying so
        return $this->ended(When::timed($first, $from, $to + 1440 * ($over === 0 && $to <= $from ? 1 : $over), $this->zone, $rule));
    }

    private function toRule(int $first): ?Rule
    {
        $unit = Unit::tryFrom($this->repeat);
        if ($unit === null) {
            return null;
        }
        [$year, $month, $date] = Day::parts($first);
        $by = $unit === Unit::Month || $unit === Unit::Year ? $this->by : 'date';

        return match ($by) {
            'nth' => new Rule($unit, $this->every, by: By::Weekday, nth: intdiv($date - 1, 7) + 1, weekStart: $this->weekStart()),
            'lastday' => new Rule($unit, $this->every, by: By::Weekday, nth: -1, weekStart: $this->weekStart()),
            'last' => new Rule($unit, $this->every, by: By::LastDay, weekStart: $this->weekStart()),
            default => new Rule($unit, $this->every, $unit === Unit::Week ? (array_values(array_unique(array_map(intval(...), $this->weekdays))) ?: [Day::weekday($first)]) : [], weekStart: $this->weekStart()),
        };
    }

    private function ended(When $when): When
    {
        return match (true) {
            $when->rule === null || $this->until === 'never' => $when,
            $this->until === 'times' => $when->times(max(1, min(500, $this->times))),
            default => $when->until($this->toDay($this->untilOn)),
        };
    }

    private function fromWhen(When $when, int $day): void
    {
        $this->whole = $when->isWhole();
        $this->startsOn = Day::text($day);
        $this->zone = $when->zone ?? $this->zone;
        if ($when->isWhole()) {
            $this->endsOn = Day::text($day + $when->days - 1);
        } else {
            [$from, $to] = [(int) $when->from, (int) $when->to];
            [$this->startsAt, $this->endsAt] = [$this->clock($from), $this->clock($to % 1440)];
            $over = intdiv($to, 1440);
            $this->endsOn = $over > 1 || ($over === 1 && $to % 1440 > $from) ? Day::text($day + $over) : '';
        }
        $this->fromRule($when->rule, $day);
        if ($when->rule !== null && $when->last !== Day::FOREVER) {
            [$this->until, $this->untilOn] = ['on', Day::text($when->last)];
        }
    }

    private function fromRule(?Rule $rule, int $day): void
    {
        $this->repeat = $rule?->unit->value ?? 'never';
        $this->every = $rule->every ?? 1;
        $this->weekdays = $rule?->unit === Unit::Week ? $rule->weekdays : [Day::weekday($day)];
        $this->by = match (true) {
            $rule?->by === By::LastDay => 'last',
            $rule?->by === By::Weekday => $rule->nth === -1 ? 'lastday' : 'nth',
            default => 'date',
        };
    }

    private function clock(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    private function toDay(string $text): int
    {
        if (preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $text, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $m[1] < 1970 || $m[1] > 2199) {
            throw new InvalidArgumentException('That isn’t a day.');
        }

        return Day::of($text);
    }

    private function toMinute(string $text): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::\d\d)?$/D', $text, $m) !== 1) {
            throw new InvalidArgumentException('That isn’t a time.');
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    abstract private function weekStart(): int;
}
