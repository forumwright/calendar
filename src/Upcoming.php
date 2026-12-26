<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\When;

/**
 * Keeps each event's next date with the event, so "the next five" is one question over an index. Set when an event is saved, and
 * moved on by the scheduled task once a date is over. When the task is late, a page leaves out what's over, and nothing else is wrong.
 */
final class Upcoming
{
    /** Events in one run of the task, and the seconds it may take: it shares its minute with everything else. */
    private const AT_ONCE = 200;

    private const SECONDS = 20;

    /** Each event is saved by itself, so a run that's stopped anywhere has done part of the work and nothing wrong. */
    public function run(): int
    {
        $stop = microtime(true) + self::SECONDS;
        $done = 0;
        do {
            $events = Event::query()->where('next_until', '<=', now())->orderBy('next_until')->orderBy('id')->limit(self::AT_ONCE)->get();
            $events->load(['times', 'dates']);
            foreach ($events as $event) {
                $this->refresh($event);
                $done++;
                if (microtime(true) > $stop) {
                    return $done;
                }
            }
        } while ($events->count() === self::AT_ONCE);

        return $done;
    }

    /** @param  bool  $changed  somebody did something to it, and not only the time went by */
    public function refresh(Event $event, bool $changed = false): void
    {
        // date() writes in the site's own zone, which is how Laravel reads it back
        [$start, $end] = $this->next($event, now()->getTimestamp()) ?? [null, null];
        Event::query()->whereKey($event->id)->toBase()->update([
            'next_at' => $start === null ? null : date('Y-m-d H:i:s', $start),
            'next_until' => $end === null ? null : date('Y-m-d H:i:s', $end),
        ] + ($changed ? ['updated_at' => now()] : []));
    }

    /**
     * The first date that isn't over: on right now, or still ahead. Canceled ones don't count.
     *
     * @return array{int, int}|null
     */
    public function next(Event $event, int $now): ?array
    {
        if ($event->canceled_at !== null) {
            return null;
        }
        $own = $event->dates->keyBy('day');
        $best = null;
        $take = function (When $when, int $on) use (&$best, $now): bool {
            $moments = $this->moments($when, $on);
            if ($moments[1] <= $now) {
                return false;
            }
            if ($best === null || $moments < $best) {
                $best = $moments;
            }

            return true;
        };
        $today = intdiv($now, 86400);
        foreach ($event->times as $time) {
            if ($time->canceled_at !== null) {
                continue;
            }
            $when = $time->when();
            foreach ($when->on($today - 2 - $when->reaches(), $today + 1) as $day) {
                $one = $own->get($day);
                if ($one?->moved_on === null && $one?->canceled_at === null) {
                    $take($when, $day);
                }
            }
            for ($day = $when->after($today + 1); $day !== null; $day = $when->after($day)) {
                $one = $own->get($day);
                if ($one?->moved_on === null && $one?->canceled_at === null) {
                    $take($when, $day);
                    break;
                }
            }
        }
        $calendar = new Calendar;
        foreach ($own as $day => $one) {
            if (($when = $one->when()) !== null && $one->canceled_at === null && ($calendar->timeOf($event->times, $day)->canceled_at ?? null) === null) {
                $take($when, $when->first);
            }
        }

        return $best;
    }

    /**
     * A whole day begins in Kiribati and is over last on Baker Island: 14 hours before UTC and 12 after it. Nobody's page may
     * lose it while it's still that day for them.
     *
     * @return array{int, int}
     */
    private function moments(When $when, int $day): array
    {
        return $when->isWhole() ? [$day * 86400 - 14 * 3600, ($day + $when->days) * 86400 + 12 * 3600] : $when->moments($day, 'UTC');
    }
}
