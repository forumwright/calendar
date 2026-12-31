<?php

namespace Forumwright\Calendar\Feed;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Going\Place;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Sources\Sources;
use Forumwright\Door\Door;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a calendar program gets. It's worked out at each call, for what its owner may see at that moment, and never from a copy: whoever
 * leaves a group has none of its events in their phone the next time it asks.
 *
 * Every date stands there by itself, for a year ahead. The program asks again every few hours, so the year moves along.
 */
final class Feed
{
    /** More than anybody can look at, and little enough for every program and a small server. */
    public const MOST = 1000;

    private const AHEAD = 366;

    public function __construct(private readonly Calendar $calendar, private readonly Seen $seen, private readonly Crowd $crowd, private readonly Sources $sources, private readonly Settings $settings, private readonly Door $door) {}

    /**
     * @param  'mine'|'all'  $what
     * @return list<Occurrence> in order
     */
    public function dates(?User $user, string $what, ?int $category = null): array
    {
        if (! $this->lets($user)) {
            return []; // and not an error: with one of those, a program goes on showing what it had
        }
        $reader = new Reader($user, $this->settings);
        $mine = $user !== null && $what === 'mine';
        $events = $this->seen->events($user, $mine)->where('draft', false)
            ->when($mine, fn (Builder $q) => $q->whereIn('id', $this->crowd->plans($user)))
            ->when($category !== null, fn (Builder $q) => $q->where('category_id', $category));
        $out = [];
        // The next month first. Where that is enough already, nobody has to work out a whole year.
        $begin = $reader->today - ($mine ? self::AHEAD : 31);
        foreach ([[$begin, $reader->today + 30], [$reader->today + 31, $reader->today + self::AHEAD]] as [$from, $to]) {
            if (count($out) >= self::MOST) {
                break;
            }
            $found = $this->calendar->between($events, $from, $to, $reader->zone);
            if ($category === null) {
                $found = [...$found, ...$this->sources->between($from, $to, $reader, yours: $mine)];
            }
            array_push($out, ...array_filter($found, fn (Occurrence $o) => $o->first >= $from || $from === $begin)); // one over the seam is there already
        }
        if ($mine) {
            $said = $this->crowd->said($out, $user);
            $out = array_values(array_filter($out, fn (Occurrence $o) => $o->event->yours || in_array(($said[Crowd::key($o)] ?? null)?->says(), ['going', 'waiting'], true)));
        }
        if (count($out) > self::MOST) {
            $out = array_values(array_filter($out, fn (Occurrence $o) => $o->last >= $reader->today)); // what's been can go first
        }

        return array_slice(Calendar::sorted($out), 0, self::MOST);
    }

    /**
     * On a page somebody a community hasn't let in stops at its door. This address works without signing in, so it has to ask itself:
     * for members who are suspended, who still wait for approval, or in a closed community haven't confirmed their email address. Before
     * the opening day it's only for the owner, and for those they let in early.
     */
    private function lets(?User $user): bool
    {
        return $this->seen->open($user) && ($user === null || ($user->awaiting_approval_at === null && $this->door->lets($user)));
    }

    /**
     * As a file. The link and an address that are only for people who are going are in it for those.
     *
     * @param  list<Occurrence>  $dates
     */
    public function write(array $dates, ?User $user, string $name): string
    {
        $said = $this->crowd->said($dates, $user);
        $runs = $user === null || $dates === [] ? [] : DB::table('forumwright_calendar_hosts')->where('user_id', $user->id)->pluck('event_id', 'event_id')->all();

        return Ical::write($name, array_map(function (Occurrence $o) use ($said, $runs): array {
            $place = $said[Crowd::key($o)] ?? null;

            return [$o, $place, isset($runs[$o->event->id]) || ($place instanceof Place && $place->isIn())];
        }, $dates));
    }
}
