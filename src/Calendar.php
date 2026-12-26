<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\When;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What's on between two days. Asks the database three times, for ten events or for ten thousand, and works out only the days
 * that were asked for.
 *
 * It doesn't know who's asking: hand it the events this reader may see.
 */
final class Calendar
{
    /** A repeating event that was canceled stays crossed out for this many days, and then leaves the calendar. */
    public const CROSSED_OUT = 31;

    /** Midnight on Tuesday in Kiribati is still Sunday evening in American Samoa: that many days can lie between two walls. */
    private const APART = 2;

    /** What a page full of dates needs of an event. Its text can be long, and isn't loaded. */
    private const ENOUGH = ['id', 'title', 'line', 'art', 'picture', 'draft', 'category_id', 'group_id', 'user_id', 'needs_host_at', 'canceled_at', 'canceled_by', 'canceled_why', 'next_at', 'next_until', 'signup', 'places', 'closes', 'signup_for', 'signup_group_id', 'updated_at', 'came'];

    /**
     * @param  Builder<Event>  $events
     * @param  int  $from  the reader's first day, as in Day
     * @param  int  $to  and the last one
     * @return list<Occurrence> in the order in which they begin; on one day, whole days first
     */
    public function between(Builder $events, int $from, int $to, string $reader): array
    {
        $found = $this->near($events, $from, $to);
        $out = [];
        foreach ($found as $event) {
            array_push($out, ...$this->of($event, $from, $to, $reader));
        }

        return self::sorted($out);
    }

    /**
     * @param  list<Occurrence>  $out
     * @return list<Occurrence>
     */
    public static function sorted(array $out): array
    {
        $order = array_map(fn (Occurrence $o) => [$o->first, $o->isWhole() ? 0 : 1, $o->start, $o->event->id, $o->day], $out); // read once each, and not at every comparison
        asort($order);

        return array_map(fn (int $i) => $out[$i], array_keys($order));
    }

    /**
     * For a year at a glance: how much is on each day, and how much in each month. Light enough for fifty thousand dates.
     *
     * @param  Builder<Event>  $events
     * @return array{array<int, int>, array<string, int>} day => events, "2027-03" => events
     */
    public function perDay(Builder $events, int $from, int $to, string $reader): array
    {
        $days = $months = [];
        $add = function (int $first, int $last) use (&$days, &$months, $from, $to): void {
            $seen = null;
            for ($day = max($first, $from); $day <= min($last, $to); $day++) {
                $days[$day] = ($days[$day] ?? 0) + 1;
                $month = substr(Day::text($day), 0, 7);
                if ($month !== $seen) {
                    $months[$month] = ($months[$month] ?? 0) + 1;
                    $seen = $month;
                }
            }
        };
        foreach ($this->near($events, $from, $to) as $event) {
            if ($event->canceled_at !== null) {
                continue;
            }
            $own = $event->dates->keyBy('day');
            foreach ($event->times as $time) {
                if ($time->canceled_at !== null) {
                    continue;
                }
                $when = $time->when();
                $here = $when->isWhole() || $when->zone === $reader;
                $long = ! $when->isWhole() && $when->to - $when->from >= 1380; // about a day: which days it touches depends on the clocks
                foreach ($when->on($from - self::APART - $when->reaches(), $to + self::APART) as $day) {
                    $one = $own->get($day);
                    if ($one !== null && ($one->canceled_at !== null || $one->moved_on !== null)) {
                        continue;
                    }
                    if ($long) {
                        $o = new Occurrence($event, $time, $one, $day, false, $when, $day, $reader);
                        $add($o->first, $o->shownUntil());
                    } else {
                        $first = $here ? $day : Clock::local(Clock::at($day, (int) $when->from, (string) $when->zone), $reader)[0];
                        $add($first, $when->isWhole() ? $first + $when->days - 1 : $first);
                    }
                }
            }
            foreach ($own as $day => $one) {
                $when = $one->canceled_at === null ? $one->when() : null;
                $time = $when === null ? null : $this->timeOf($event->times, $day);
                if ($when !== null && $time !== null && $time->canceled_at === null) {
                    $o = new Occurrence($event, $time, $one, $day, true, $when, $when->first, $reader);
                    $add($o->first, $o->shownUntil());
                }
            }
        }

        return [$days, $months];
    }

    /**
     * An event's dates from a moment on, in order: the one that's on right now, and those ahead.
     *
     * @return list<Occurrence>
     */
    public function coming(Event $event, int $now, int $count, string $reader): array
    {
        $own = $event->dates->keyBy('day');
        $out = [];
        foreach ($event->times as $time) {
            $when = $time->when();
            $found = 0;
            foreach ($when->on(intdiv($now, 86400) - self::APART - $when->reaches(), $this->stop($event, $time)) as $day) {
                $one = $own->get($day);
                $o = $one?->moved_on === null ? new Occurrence($event, $time, $one, $day, false, $when, $day, $reader) : null;
                if ($o !== null && $o->end > $now) {
                    $out[] = $o;
                    if (++$found === $count) {
                        break;
                    }
                }
            }
        }
        foreach ($own as $day => $one) {
            $when = $one->when();
            $time = $when === null ? null : $this->timeOf($event->times, $day);
            if ($when !== null && $time !== null) {
                $o = new Occurrence($event, $time, $one, $day, true, $when, $when->first, $reader);
                if ($o->end > $now) {
                    $out[] = $o;
                }
            }
        }
        usort($out, fn (Occurrence $a, Occurrence $b) => [$a->start, $a->day] <=> [$b->start, $b->day]);

        return array_slice($out, 0, $count);
    }

    /** Its last date: what an event that's over is shown on. */
    public function last(Event $event, string $reader): ?Occurrence
    {
        $time = $event->times->last();
        $day = $time === null ? null : ($time->when()->rule === null ? $time->first_on : $time->when()->rule->before($time->first_on, $time->last_on + 1));

        return $day === null ? null : $this->date($event, $day, $reader);
    }

    /**
     * The date before this one, as the rule has it: for "an hour earlier than last time".
     */
    public function before(Occurrence $o, string $reader): ?Occurrence
    {
        $day = $o->time->when()->rule?->before($o->time->first_on, $o->day);

        return $day === null ? null : $this->date($o->event, $day, $reader);
    }

    /**
     * The dates of one event whose times and changed dates are loaded.
     *
     * @return list<Occurrence>
     */
    public function of(Event $event, int $from, int $to, string $reader): array
    {
        $own = $event->dates->keyBy('day');
        $out = [];
        $take = function (Occurrence $o) use (&$out, $from, $to): void {
            if ($o->last >= $from && $o->first <= $to) {
                $out[] = $o;
            }
        };
        foreach ($event->times as $time) {
            $when = $time->when();
            $stop = $this->stop($event, $time);
            foreach ($when->on($from - self::APART - $when->reaches(), min($to + self::APART, $stop)) as $day) {
                $one = $own->get($day);
                if ($one?->moved_on === null) {
                    $take(new Occurrence($event, $time, $one, $day, false, $when, $day, $reader));
                }
            }
        }
        foreach ($own as $day => $one) {
            $when = $one->when();
            $time = $when === null ? null : $this->timeOf($event->times, $day);
            if ($when !== null && $time !== null && $day <= $this->stop($event, $time)) {
                $take(new Occurrence($event, $time, $one, $day, true, $when, $when->first, $reader));
            }
        }

        return $out;
    }

    /** One date by its name, or null when the event isn't on that day. */
    public function date(Event $event, int $day, string $reader): ?Occurrence
    {
        $time = $this->timeOf($event->times, $day);
        if ($time === null || iterator_to_array($time->when()->on($day, $day), false) === []) {
            return null;
        }
        $one = $event->dates->firstWhere('day', $day);
        $when = $one?->when();

        return new Occurrence($event, $time, $one, $day, $when !== null, $when ?? $time->when(), $when->first ?? $day, $reader);
    }

    /**
     * The part of an event this day belongs to.
     *
     * @param  Collection<int, Time>  $times
     */
    public function timeOf(Collection $times, int $day): ?Time
    {
        return $times->last(fn (Time $t) => $t->first_on <= $day && $t->last_on >= $day);
    }

    /**
     * Whatever has a date near these days, with its times and those of its own dates that matter here.
     *
     * @param  Builder<Event>  $events
     * @return Collection<int, Event>
     */
    private function near(Builder $events, int $from, int $to): Collection
    {
        $near = fn ($q) => $q->where('first_on', '<=', Day::text($to + self::APART))->where('over_on', '>=', Day::text($from - self::APART));
        $moved = fn ($q) => $q->where('moved_on', '<=', Day::text($to + self::APART))->where('moved_over_on', '>=', Day::text($from - self::APART));
        // Joined, and not "in (…) or in (…)": for that one a database reads every event there has ever been.
        $table = (new Event)->getTable();
        $found = (clone $events)->select(array_map(fn (string $c) => $table.'.'.$c, self::ENOUGH))
            ->joinSub($near(Time::query()->toBase()->select('event_id as near_event'))->union($moved(OneDate::query()->toBase()->select('event_id as near_event'))), 'near', 'near.near_event', '=', $table.'.id')->get();
        if ($found->isNotEmpty()) {
            $found->load([
                'times',
                'dates' => fn ($q) => $q->where(fn ($q) => $q->where(fn ($q) => $q->where('day', '>=', Day::text($from - self::APART - When::LONGEST))->where('day', '<=', Day::text($to + self::APART)))->orWhere($moved)),
            ]);
        }

        return $found;
    }

    /** The last day of a repeating event that's still shown once it's been canceled. */
    private function stop(Event $event, Time $time): int
    {
        $at = $time->canceled_at ?? $event->canceled_at;

        return $at === null || $time->unit === null ? Day::FOREVER : intdiv($at->getTimestamp(), 86400) + self::CROSSED_OUT;
    }
}
