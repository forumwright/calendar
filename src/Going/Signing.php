<?php

namespace Forumwright\Calendar\Going;

use Closure;
use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Telling\News;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who's going. Everything that changes that goes through here, one change at a time for each event: when two people press for the
 * last place at the same moment, one gets it and the other is first on the list.
 *
 * It doesn't ask who may do that, or whether it's too late: whoever calls it has to.
 */
final class Signing
{
    public function __construct(private readonly Calendar $calendar) {}

    /** What somebody says about one date. Saying "going" again only changes how many they bring, or makes a host's word their own. */
    public function answer(Event $event, int $day, int $user, Answer $answer, int $guests = 0): Place
    {
        return $this->locked($event, $day, $user, function (Event $event, Board $board, string $now) use ($day, $user, $answer, $guests): Place {
            $line = $board->on($day);
            $place = $line->people[$user] ?? null;
            if ($place?->isTakenOff()) {
                throw new Full('taken_off', $day);
            }
            $guests = $this->allowed($event, $guests, $place);
            if ($answer !== Answer::Going) {
                $place = new Place($user, $answer);
            } elseif ($place?->answer === Answer::Going) {
                $place = $this->bring($line, clone $place, $guests, $day);
                [$place->regular, $place->by] = [false, null];
            } else {
                $place = $this->join($event, $line, $user, $guests, ++$event->turn) ?? throw new Full('full', $day);
            }
            $line->people[$user] = $place;
            $line->settle($now);

            return $place;
        });
    }

    /** A host puts somebody on the list. The place is held for them at once, and counts. Whether they come they still say themselves. */
    public function add(Event $event, int $day, int $user, int $host): Place
    {
        return $this->locked($event, $day, $user, function (Event $event, Board $board) use ($day, $user, $host): Place {
            $line = $board->on($day);
            $place = $line->people[$user] ?? null;
            if ($place?->answer === Answer::Going) {
                return $place;
            }
            if ($place?->saidNo()) {
                throw new Full('said_no', $day);
            }
            $comes = isset($board->every->people[$user]); // every time, and they said that themselves
            $place = $this->join($event, $line, $user, 0, ++$event->turn, $comes) ?? throw new Full('full', $day);
            $place->by = $comes || $user === $host ? null : $host;
            if ($place->by !== null) {
                News::note($event->id, News::ASKED, $day, $day, $host, [$user]);
            }

            return $line->people[$user] = $place;
        });
    }

    /** A host takes somebody off the list. Whoever hasn't answered yet was never on it. */
    public function takeOff(Event $event, int $day, int $user, int $host): void
    {
        $this->locked($event, $day, $user, function (Event $event, Board $board, string $now) use ($day, $user, $host): void {
            $line = $board->on($day);
            $place = $line->people[$user] ?? null;
            if ($place === null || $place->answer === Answer::No) {
                return;
            }
            if ($place->isAsked()) {
                unset($line->people[$user]);
                News::forget($event->id, News::ASKED, $day, $user);
            } else {
                $line->people[$user] = new Place($user, Answer::No, by: $user === $host ? null : $host);
                $user === $host || News::note($event->id, News::OFF, $day, $day, $host, [$user]);
            }
            $line->settle($now);
        });
    }

    /** They come to all dates from the next one on, or it's only the one on $day after all. */
    public function every(Event $event, int $day, int $user, bool $every, int $guests = 0): void
    {
        $this->locked($event, $day, $user, function (Event $event, Board $board, string $now) use ($day, $user, $every, $guests): void {
            $here = $board->on($day)->people[$user] ?? null;
            if ($every && $here?->isTakenOff()) {
                throw new Full('taken_off', $day);
            }
            $guests = $this->allowed($event, $guests, $here);
            if (! $every) {
                $this->stop($board, $user, $day);
            } elseif (isset($board->every->people[$user])) {
                $lines = [$board->every];
                foreach ($board->ahead() as $ahead) {
                    if (($board->on($ahead)->people[$user] ?? null)?->answer === Answer::Going) {
                        $lines[$ahead] = $board->on($ahead);
                    }
                }
                foreach ($lines as $ahead => $line) { // on none of them, when there's no room on one
                    $line->people[$user] = $this->bring($line, $line->people[$user], $guests, $line === $board->every ? null : $ahead);
                }
            } else {
                $place = $this->join($event, $board->every, $user, $guests, ++$event->turn, true) ?? throw new Full('full');
                $since = $this->since($event);
                foreach ($board->ahead() as $ahead) {
                    $line = $board->on($ahead);
                    $there = $line->people[$user] ?? null;
                    if ($there?->isAsked()) { // so they come to this one, too
                        [$there->by, $there->regular] = [null, true];
                    } elseif ($ahead >= $since && ! in_array($there?->answer, [Answer::Going, Answer::No], true)) { // what they said about a date counts
                        // Where there's no list to wait on, they come to all the others
                        $line->people[$user] = $this->join($event, $line, $user, $guests, $place->turn, true) ?? new Place($user, Answer::No, regular: true);
                    }
                }
                $board->every->people[$user] = $place;
            }
            $board->settle($now);
        });
    }

    /** From now on they come to nothing of it anymore: their account goes, or they may not see it now. */
    public function leave(Event $event, int $user): void
    {
        $this->locked($event, Day::FOREVER, $user, function (Event $event, Board $board, string $now) use ($user): void {
            $this->stop($board, $user, null);
            foreach ($board->ahead() as $day) {
                if (! ($board->dates[$day]->people[$user] ?? null)?->isTakenOff()) { // or they'd only have to leave and come back
                    unset($board->dates[$day]->people[$user]);
                }
            }
            $board->settle($now);
        });
    }

    /** It's for one private group now. Whoever isn't in it can't see it anymore, and so can't come. */
    public function only(Event $event): void
    {
        foreach ($this->outside()->where('e.id', $event->id)->pluck('a.user_id')->unique() as $user) {
            $this->leave($event, (int) $user);
        }
    }

    /** Whoever left a private group gives up their places at its events. Once an hour: Forumwright tells nobody when that happens. */
    public function sweep(): int
    {
        $out = $this->outside()->join('groups as g', 'g.id', '=', 'e.group_id')->where('g.visibility', 'private')->whereNotNull('e.next_until')->limit(500)->get(['e.id', 'a.user_id'])->unique();
        foreach ($out as $row) {
            $this->leave(Event::query()->findOrFail($row->id), (int) $row->user_id);
        }

        return $out->count();
    }

    /** What people said about dates ahead of an event whose group they aren't in. */
    private function outside(): Builder
    {
        $ahead = Day::text(intdiv(now()->getTimestamp(), 86400) - 1);
        $said = DB::table('forumwright_calendar_answers')->select('event_id', 'user_id')->where('day', '>=', $ahead)->where(fn ($q) => $q->where('answer', '!=', Answer::No->value)->orWhereNull('said_by'))
            ->union(DB::table('forumwright_calendar_regulars')->select('event_id', 'user_id')->where('until', Day::text(Day::FOREVER)));

        return DB::table('forumwright_calendar_events as e')->joinSub($said, 'a', 'a.event_id', '=', 'e.id')->whereNotNull('e.group_id')
            ->whereNotExists(fn ($q) => $q->from('group_members as m')->whereColumn('m.group_id', 'e.group_id')->whereColumn('m.user_id', 'a.user_id')->where('m.state', 'active'));
    }

    /**
     * How many places there are, and who may sign up. More places, and whoever waits moves up. Fewer than are taken aren't possible:
     * it's for a person to say who can't come after all.
     *
     * @param  array<string, mixed>  $rules  the event's own columns: signup, places, guests, closes, waits, signup_for, signup_group_id
     */
    public function rules(Event $event, array $rules): void
    {
        $this->locked($event, Day::FOREVER, null, function (Event $event, Board $board, string $now): void {
            foreach ([null, ...$board->ahead()] as $day) {
                $line = $day === null ? $board->every : $board->on($day);
                if ($line->places !== null && $line->taken() > $line->places) {
                    throw new Full('fewer', $day, $line->taken());
                }
            }
            $board->settle($now);
        }, $rules);
    }

    /** When it's too late to sign up for this date. For whole days by the site's clock: it has to be one moment for everybody. */
    public function closes(Occurrence $o): int
    {
        $o = $o->isWhole() ? ($this->calendar->date($o->event, $o->day, Reader::site()) ?? $o) : $o;

        return $o->event->closes === null ? $o->end : $o->start - $o->event->closes * 60;
    }

    /** With this many guests, or null when it's full and nobody can wait. */
    private function join(Event $event, Line $line, int $user, int $guests, int $turn, bool $regular = false): ?Place
    {
        $place = new Place($user, Answer::Going, $guests, false, $turn, $regular);
        $place->waiting = ! $line->hasRoom($place->size());

        return $place->waiting && ! $event->waits ? null : $place;
    }

    /** What the event allows. Whoever was allowed more before keeps them. */
    private function allowed(Event $event, int $guests, ?Place $place): int
    {
        return max(0, min($guests, max($event->guests, $place->guests ?? 0)));
    }

    private function bring(Line $line, Place $place, int $guests, ?int $day): Place
    {
        if ($place->isIn() && $guests > $place->guests && ! $line->hasRoom($guests - $place->guests)) {
            throw new Full('guests', $day);
        }
        $place->guests = $guests;

        return $place;
    }

    /** They don't come every time anymore. What they said about single dates stays. */
    private function stop(Board $board, int $user, ?int $but): void
    {
        if (! isset($board->every->people[$user])) {
            return;
        }
        unset($board->every->people[$user]);
        foreach ($board->ahead() as $day) {
            $place = $board->on($day)->people[$user] ?? null;
            if ($day === $but && $place !== null) {
                $place->regular = false;
            } elseif ($place?->regular) {
                unset($board->dates[$day]->people[$user]);
            }
        }
    }

    /** The first date somebody can still sign up for. */
    private function since(Event $event): int
    {
        return $this->first($event, fn (Occurrence $o) => $this->closes($o) > now()->getTimestamp());
    }

    /** By its name, and not by when it is: one date can have been moved before another. */
    private function first(Event $event, Closure $is): int
    {
        $days = array_map(fn (Occurrence $o) => $o->day, array_filter($this->calendar->coming($event, now()->getTimestamp(), 12, Reader::site()), $is));

        return $days === [] ? Day::FOREVER : min($days);
    }

    /**
     * @template T
     *
     * @param  int  $day  what's touched, besides the dates that haven't begun
     * @param  int|null  $user  whose answer it is; null: everybody's place can change
     * @param  Closure(Event, Board, string): T  $do
     * @param  array<string, mixed>  $rules
     * @return T
     */
    private function locked(Event $event, int $day, ?int $user, Closure $do, array $rules = []): mixed
    {
        return DB::transaction(function () use ($event, $day, $user, $do, $rules): mixed {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id)->load(['times', 'dates']);
            $event->fill($rules);
            $next = $this->first($event, fn (Occurrence $o) => $o->start > now()->getTimestamp());
            $board = Board::of($event, $day, $next, $event->places === null ? $user : null);
            $now = now()->format('Y-m-d H:i:s');
            $result = $do($event, $board, $now);
            $board->keep($now, $this->since($event));
            $up = $board->movedUp($now);
            unset($up[$user ?? 0]); // they see it themselves, right now
            foreach (array_unique($up) as $on) {
                News::note($event->id, News::UP, $on, $on, people: array_keys($up, $on, true));
            }
            if ($event->isDirty()) {
                $event->timestamps = $rules !== []; // nobody changed the event because somebody signed up
                $event->save();
            }

            return $result;
        }, 3);
    }
}
