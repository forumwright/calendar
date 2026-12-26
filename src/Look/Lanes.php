<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Occurrence;

/** Rows for a stretch of days: each event in the first one that's free on all of its days. */
final class Lanes
{
    /** @var list<array{Occurrence, int, int, int}> what's drawn: the event, its first and last column (from 0), its row */
    public array $placed = [];

    /** @var array<int, int> column => how many found no room */
    public array $more = [];

    public int $rows = 0;

    /**
     * @param  iterable<Occurrence>  $dates
     * @param  int  $first  the day of the first column
     * @param  int  $most  rows there's room for
     */
    public function __construct(iterable $dates, int $first, int $days, int $most = PHP_INT_MAX)
    {
        $in = [];
        foreach ($dates as $i => $o) {
            if ($o->first < $first + $days && $o->shownUntil() >= $first) {
                // bars first, the longest on top, then by the clock
                $in[] = [$o->isLong() ? 0 : 1, $o->isLong() ? $o->first - $o->last : 0, $o->start, $i, $o];
            }
        }
        usort($in, fn (array $a, array $b) => array_slice($a, 0, 4) <=> array_slice($b, 0, 4));
        $full = [];
        foreach ($in as [, , , , $o]) {
            $from = max(0, $o->first - $first);
            $to = min($days - 1, $o->shownUntil() - $first);
            for ($row = 0; ! $this->free($full[$row] ?? [], $from, $to); $row++) {
                // the next one
            }
            for ($i = $from; $i <= $to; $i++) {
                $full[$row][$i] = true;
                if ($row >= $most) {
                    $this->more[$i] = ($this->more[$i] ?? 0) + 1;
                }
            }
            if ($row < $most) {
                $this->placed[] = [$o, $from, $to, $row];
                $this->rows = max($this->rows, $row + 1);
            }
        }
    }

    /** @param  array<int, bool>  $row */
    private function free(array $row, int $from, int $to): bool
    {
        for ($i = $from; $i <= $to; $i++) {
            if (isset($row[$i])) {
                return false;
            }
        }

        return true;
    }
}
