<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Occurrence;

/** One day of a timetable. Events at the same time stand side by side. */
final class Column
{
    /** @var list<array{Occurrence, int, int, int, int}> the event, from and to in minutes of this day, its place from the start, and how many places there are */
    public array $placed = [];

    /** @param  iterable<Occurrence>  $dates */
    public function __construct(iterable $dates, public readonly int $day)
    {
        $in = [];
        foreach ($dates as $i => $o) {
            if (! $o->isLong() && $o->first <= $day && $o->last >= $day) {
                // one that goes past midnight has a piece on each of its two days
                $in[] = [$o->first === $day ? (int) $o->from : 0, -($o->last === $day && $o->to > 0 ? (int) $o->to : 1440), $i, $o];
            }
        }
        usort($in, fn (array $a, array $b) => array_slice($a, 0, 3) <=> array_slice($b, 0, 3));
        $group = [];
        $end = 0;
        foreach ($in as [$from, $to, , $o]) {
            if ($from >= $end) {
                $this->close($group);
                $group = [];
            }
            for ($place = 0; isset($group[$place]) && end($group[$place])[2] > $from; $place++) {
                // somebody's still there
            }
            $group[$place][] = [$o, $from, -$to];
            $end = max($end, -$to);
        }
        $this->close($group);
    }

    /** @param  array<int, list<array{Occurrence, int, int}>>  $group */
    private function close(array $group): void
    {
        foreach ($group as $place => $events) {
            foreach ($events as [$o, $from, $to]) {
                $this->placed[] = [$o, $from, $to, $place, count($group)];
            }
        }
    }
}
