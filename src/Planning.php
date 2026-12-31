<?php

namespace Forumwright\Calendar;

use Closure;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\When;
use Forumwright\Calendar\Going\Moving;
use Forumwright\Calendar\Telling\News;
use Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Makes, moves and cancels. Everything that touches an event's dates goes through here, one change at a time for each event.
 *
 * It doesn't ask who may do that: whoever calls it has to.
 */
final class Planning
{
    public function __construct(private readonly Upcoming $upcoming, private readonly Calendar $calendar) {}

    /**
     * @param  array<string, mixed>  $about  the event's own columns, and what stands in Time::OWN
     * @param  list<int>  $hosts
     */
    public function make(array $about, When $when, array $hosts = [], ?int $count = null): Event
    {
        return DB::transaction(function () use ($about, $when, $hosts, $count): Event {
            $event = Event::query()->create(array_diff_key($about, array_flip(array_diff(Time::OWN, ['title']))));
            $time = new Time(['event_id' => $event->id, 'count' => $when->rule === null ? null : $count] + array_diff_key(array_intersect_key($about, array_flip(Time::OWN)), ['title' => 1]));
            $time->setWhen($count === null ? $when : $when->times($count))->save();
            foreach (array_values(array_unique($hosts)) as $i => $id) {
                DB::table('forumwright_calendar_hosts')->insert(['event_id' => $event->id, 'user_id' => $id, 'position' => $i]);
            }
            if (! $event->draft) {
                News::note($event->id, News::FRESH, $time->first_on, $time->last_on, $event->user_id);
            }

            return $this->fresh($event);
        });
    }

    /**
     * An event as a file has it: all of its times at once, and whatever is different on single dates. For one that's here already, whoever
     * signed up for a date that's still there stays signed up; the only date of an event takes them along when it moves.
     *
     * @param  array<string, mixed>  $about  the event's own columns
     * @param  list<When>  $parts  in order
     * @param  array<string, mixed>  $own  what stands in Time::OWN
     * @param  array<int, array{when: When|null, title: string|null, place: string|null, canceled: bool}>  $dates
     */
    public function bring(?Event $event, array $about, array $parts, array $own, array $dates, bool $canceled): Event
    {
        return DB::transaction(function () use ($event, $about, $parts, $own, $dates, $canceled): Event {
            $event = $event === null ? new Event : Event::query()->lockForUpdate()->with(['times', 'dates'])->findOrFail($event->id);
            $was = $event->exists ? $event->times->map(fn (Time $t) => $t->when())->all() : [];
            $before = $was === [] ? null : $this->where($event->times->last(), null);
            $event->fill($about);
            if ($canceled && $event->canceled_at === null) {
                $event->canceled_at = now();
                $was === [] || News::note($event->id, News::CANCELED, $parts[0]->first, Day::FOREVER);
            }
            $event->save();
            if ($was !== []) {
                $event->times()->delete();
                $event->dates()->delete();
            }
            foreach ($parts as $when) {
                (new Time(['event_id' => $event->id] + $own))->setWhen($when)->save();
            }
            foreach ($dates as $day => $its) {
                (new OneDate(['event_id' => $event->id, 'day' => $day, 'title' => $its['title'], 'place' => $its['place'], 'canceled_at' => $its['canceled'] ? now() : null]))->setWhen($its['when'])->save();
            }
            if ($was !== [] && ($said = Moving::days($event->id, 0)) !== []) {
                $once = count($was) === 1 && $was[0]->rule === null && count($parts) === 1 && $parts[0]->rule === null;
                $goes = [];
                foreach ($said as $day) {
                    $goes[$day] = $once ? $parts[0]->first : ($this->row($parts, $day, $day)->valid() ? $day : null);
                }
                $this->gone($event->id, $goes, Moving::follow($event->id, $goes, 0, $once ? $parts[0]->first - $was[0]->first : 0));
            }
            if ($was !== [] && ! $canceled) {
                $clock = fn (array $all): array => [($w = end($all))->from, $w->to, $w->days, $w->zone, $w->rule === null && count($all) === 1 ? $w->first : null];
                $this->told($event, [$clock($was), $before], [$clock($parts), $this->where(new Time($own), null)], $parts[0]->first, Day::FOREVER, null);
            }

            return $this->fresh($event);
        }, 3);
    }

    /**
     * Changes when or where it is. $when is the new "when" of the date $day; for the ones that follow, everything after it
     * goes by its rule. Null: the times stay. $count is how many dates there are: with Scope::All of the whole event, otherwise
     * from $day on.
     *
     * @param  array<string, mixed>  $own  what stands in Time::OWN
     */
    public function change(Event $event, int $day, Scope $scope, ?When $when, array $own = [], ?int $count = null, ?int $by = null): Changed
    {
        $own = array_intersect_key($own, array_flip(Time::OWN));

        return $this->locked($event, function (Event $event) use ($day, $scope, $when, $own, $count, $by): Changed {
            $time = $this->date($event, $day);
            if ($scope === Scope::One && $time->unit !== null) {
                $one = $event->dates->firstWhere('day', $day) ?? new OneDate(['event_id' => $event->id, 'day' => $day]);
                $it = fn (): array => [$one->when() ?? $time->when()->once($day), $this->where($time, $one)];
                $was = $it();
                if ($when !== null) {
                    $one->setWhen($when->once($when->first)->is($time->when()->once($day)) ? null : $when->once($when->first));
                }
                foreach ($own as $what => $value) {
                    $others = $this->plain($what, $time->{$what} ?? ($what === 'title' ? $event->title : null));
                    $mine = $this->plain($what, $value);
                    $one->{$what} = $mine === $others || ($what === 'title' && $mine === '') ? null : $mine; // the same as everywhere else isn't its own
                }
                $one->isPlain() ? $one->delete() : $one->save();
                $this->told($event, $was, $it(), $day, $day, $by);

                return new Changed;
            }
            if ($time->unit === null && $event->times->count() === 1) {
                $was = $time->first_on;
                $before = [$time->when(), $this->where($time, null)];
                $time->fill($own)->fill(['count' => $when?->rule === null ? null : $count])->setWhen($this->counted($when ?? $time->when(), $count))->save();
                if ($time->first_on !== $was) {
                    Moving::follow($event->id, [$was => $time->first_on], $was, $time->first_on - $was);
                }
                $this->told($event, $before, [$time->when(), $this->where($time, null)], $time->first_on, $time->last_on, $by);

                return new Changed;
            }
            $from = $scope === Scope::All ? $this->notYetBegun($event) ?? $event->times->first()->first_on : $day;

            if ($when === null) {
                $later = $event->times->filter(fn (Time $t) => $t->last_on >= $from);
                if ($later->every(fn (Time $t) => collect($own)->every(fn (mixed $v, string $what) => $this->plain($what, $v) === $this->plain($what, $t->{$what})))) {
                    return new Changed; // it's like that already, so there's no reason to take it apart
                }
                $before = $this->where($time, null);
                $this->split($event, $from);
                foreach ($event->times()->where('first_on', '>=', Day::text($from))->get() as $later) {
                    $later->fill($own)->save();
                }
                $this->told($event, [null, $before], [null, $this->where($later, null)], $from, Day::FOREVER, $by);

                return new Changed;
            }

            return $this->replace($event, $from, $day, $when, $own, $count, $by);
        });
    }

    public function cancel(Event $event, int $day, Scope $scope, string $why, ?int $by): void
    {
        $canceled = ['canceled_at' => now(), 'canceled_by' => $by, 'canceled_why' => $why === '' ? null : mb_substr($why, 0, 500)];
        $this->locked($event, function (Event $event) use ($day, $scope, $canceled, $by): void {
            $time = $this->date($event, $day);
            $told = fn (int $from, int $to) => $event->draft || News::note($event->id, News::CANCELED, $from, $to, $by);
            if ($scope === Scope::All || ($time->unit === null && $event->times->count() === 1) || ($scope === Scope::Following && $day <= $event->times->first()->first_on)) {
                $event->forceFill($canceled)->save();
                $told($this->notYetBegun($event) ?? $event->times->first()->first_on, Day::FOREVER);
            } elseif ($scope === Scope::One) {
                ($event->dates->firstWhere('day', $day) ?? new OneDate(['event_id' => $event->id, 'day' => $day]))->fill($canceled)->save();
                $told($day, $day);
            } else {
                $this->split($event, $day);
                $event->times()->where('first_on', '>=', Day::text($day))->update($canceled);
                $told($day, Day::FOREVER);
            }
        });
    }

    /** Takes a cancellation back: of this date, of it and the later ones, or of the whole event, whichever it was. */
    public function bringBack(Event $event, int $day, ?int $by = null): void
    {
        $none = ['canceled_at' => null, 'canceled_by' => null, 'canceled_why' => null];
        $this->locked($event, function (Event $event) use ($day, $none, $by): void {
            $time = $this->date($event, $day);
            $one = $event->dates->firstWhere('day', $day);
            $told = fn (int $from, int $to) => $event->draft || News::note($event->id, News::BACK, $from, $to, $by);
            if ($event->canceled_at !== null) {
                $event->forceFill($none)->save();
                $told($this->notYetBegun($event) ?? $event->times->first()->first_on, Day::FOREVER);
            } elseif ($time->canceled_at !== null) {
                $time->fill($none)->save();
                $told($time->first_on, Day::FOREVER);
                $this->mend($event);
            } elseif ($one?->canceled_at !== null) {
                $one->fill($none);
                $one->isPlain() ? $one->delete() : $one->save();
                $told($day, $day);
            }
        });
    }

    /**
     * Whoever has signed up hears that it's at another time or somewhere else. Another title or text is no news.
     *
     * @param  array{mixed, list<string|bool>}  $was  when, and where()
     * @param  array{mixed, list<string|bool>}  $is
     */
    private function told(Event $event, array $was, array $is, int $from, int $to, ?int $by): void
    {
        $what = $was[0] != $is[0] ? News::MOVED : ($was[1] !== $is[1] ? News::PLACE : null);
        if ($what !== null && ! $event->draft && $event->canceled_at === null) {
            News::note($event->id, $what, $from, $to, $by);
        }
    }

    /**
     * @param  array<int, int|null>  $goes
     * @param  list<int>  $lost  who had signed up for a date that's gone
     */
    private function gone(int $event, array $goes, array $lost, ?int $by = null): void
    {
        $days = array_keys($goes, null, true);
        if ($lost !== [] && ($people = Moving::nowhere($event, $lost, min($days))) !== []) {
            News::note($event, News::GONE, min($days), max($days), $by, $people);
        }
    }

    /** @return list<string|bool> */
    private function where(Time $time, ?OneDate $one): array
    {
        return array_map(fn (string $what) => $this->plain($what, $one->{$what} ?? $time->{$what}), ['place', 'online', 'link']);
    }

    /** Empty means "as the others" for a single date, so what it doesn't have although the others do is written as "". */
    private function plain(string $what, mixed $value): string|bool
    {
        return match ($what) {
            'place_hidden', 'online' => (bool) $value,
            'link_hidden' => (bool) ($value ?? true),
            default => (string) $value,
        };
    }

    /**
     * What it is, and who runs it: the same for all of its dates.
     *
     * @param  array<string, mixed>|(Closure(Event): array<string, mixed>)  $about  the event's own columns, or what says them once nobody else can change it
     * @param  list<int>|null  $hosts
     */
    public function describe(Event $event, array|Closure $about, ?array $hosts = null): void
    {
        $this->locked($event, function (Event $event) use ($about, $hosts): void {
            $was = $event->draft;
            $event->fill($about instanceof Closure ? $about($event) : $about);
            if ($was && ! $event->draft) {
                News::note($event->id, News::FRESH, $event->times->first()->first_on, $event->times->last()->last_on, $event->user_id);
            }
            if ($hosts !== null && $hosts !== []) {
                $event->hosts()->sync(array_combine($hosts, array_map(fn (int $i) => ['position' => $i], array_keys($hosts))));
                $event->needs_host_at = null;
            }
            $event->save();
        });
    }

    /** From this date on it's a part of its own. Nobody sees a difference yet. */
    private function split(Event $event, int $day): void
    {
        $time = $this->date($event, $day);
        if ($time->first_on === $day) {
            return;
        }
        $next = $time->replicate(['count'])->setWhen($time->when()->startingOn($day));
        $time->setWhen($time->when()->until((int) $time->when()->rule?->before($time->first_on, $day)))->fill(['count' => null])->save();
        $next->save();
    }

    /**
     * Ends what was before $from, and goes on with the new times. $day is the date somebody changed, and $when its new "when".
     *
     * @param  array<string, mixed>  $own
     */
    private function replace(Event $event, int $from, int $day, When $when, array $own, ?int $count, ?int $by): Changed
    {
        $time = $this->date($event, $from);
        $front = $event->times->filter(fn (Time $t) => $t->first_on < $from);
        $old = $event->times->filter(fn (Time $t) => $t->last_on >= $from)->map(fn (Time $t) => $t->when())->values()->all();
        $before = $front->last()?->when();
        $before = $before?->rule === null ? $before?->first : $before->rule->before($before->first, min($from, $before->last + 1));
        $moved = $when->first - $day;
        if ($when->rule !== null && $from < $day) {
            $when = $when->startingOn($when->rule->since($when->first, max($from + $moved, ($before ?? $from + $moved - 1) + 1)));
        }
        if ($before !== null && $when->first <= $before) {
            throw new TooEarly($before);
        }
        if ($from !== $day && $count !== null) {
            $count = max(1, $count - iterator_count($this->row($front->map(fn (Time $t) => $t->when())->all(), 0, $from - 1)));
        }
        $new = $this->counted($when, $count);
        $next = $time->replicate(['count', 'canceled_at', 'canceled_by', 'canceled_why'])->fill($own)->setWhen($new)->fill(['count' => $new->rule === null ? null : $count]);

        foreach ($event->times->filter(fn (Time $t) => $t->last_on >= $from) as $t) {
            $t->first_on < $from ? $t->setWhen($t->when()->until((int) $before))->fill(['count' => null])->save() : $t->delete();
        }
        $next->save();

        $named = $event->dates->filter(fn (OneDate $d) => $d->day >= $from)->values();
        $all = $named->pluck('day')->merge(Moving::days($event->id, $from))->unique()->sort()->values()->all();
        $goes = $this->follow($all, $old, $new, $moved);
        $lost = Moving::follow($event->id, $goes, $from, $moved);
        $this->gone($event->id, $goes, $lost, $by);
        $renamed = array_filter($goes, fn (?int $to, int $name) => $to !== null && $to !== $name, ARRAY_FILTER_USE_BOTH);
        $gone = array_keys($goes, null, true);
        $this->rename($named, $renamed, $gone);
        // The same days and hours, only more or fewer of them: whoever goes to one that's still there has nothing to hear
        $clock = fn (When $w): array => [$w->from, $w->to, $w->days, $w->zone, $renamed];
        $this->told($event, [$renamed === [] ? $clock($old[0]) : null, $this->where($time, null)], [$clock($new), $this->where($next, null)], $new->first, Day::FOREVER, $by);

        return new Changed($renamed, $gone, $named->filter(fn (OneDate $d) => $d->moved_on !== null && $goes[$d->day] !== null)->map(fn (OneDate $d) => $goes[$d->day])->values()->all(), count($lost));
    }

    /**
     * Where each date goes when the others change around it. One that's still there stays: who's going on the 20th still goes on
     * the 20th, although there's a Thursday in between now. Otherwise it goes along with the change, to the new date that's in its
     * place. A date nothing takes the place of is gone.
     *
     * @param  list<int>  $names
     * @param  list<When>  $old
     * @param  int  $moved  by how many days the one that somebody changed was moved
     * @return array<int, int|null>
     */
    private function follow(array $names, array $old, When $new, int $moved): array
    {
        $gaps = array_map(fn (When $w) => $w->rule?->gap() ?? 7, [...$old, $new]);
        $near = (int) ceil(min($gaps) / 2);
        $goes = $taken = [];
        foreach ($names as $name) {
            $goes[$name] = [...$new->on($name, $name)][0] ?? null;
            if ($goes[$name] !== null) {
                continue;
            }
            foreach ($new->on($name + $moved - $near, $name + $moved + $near) as $to) {
                if (! isset($taken[$to]) && iterator_count($this->row($old, $to, $to)) === 0 && ($goes[$name] === null || abs($to - $name - $moved) < abs($goes[$name] - $name - $moved))) {
                    $goes[$name] = $to;
                }
            }
            $taken[$goes[$name] ?? -1] = true;
        }

        return $goes;
    }

    /**
     * All the days from here to there, through an event's parts.
     *
     * @param  array<When>  $parts
     * @return Generator<int, int>
     */
    private function row(array $parts, int $from, int $to): Generator
    {
        foreach ($parts as $when) {
            foreach ($when->on($from, $to) as $day) {
                yield $day;
            }
        }
    }

    /**
     * In one go, and away from each other's names: two dates of an event can't share a day, not even for a moment.
     *
     * @param  Collection<int, OneDate>  $named
     * @param  array<int, int>  $renamed
     * @param  list<int>  $gone
     */
    private function rename(Collection $named, array $renamed, array $gone): void
    {
        $touched = $named->filter(fn (OneDate $d) => isset($renamed[$d->day]) || in_array($d->day, $gone, true));
        if ($touched->isEmpty()) {
            return;
        }
        OneDate::query()->whereKey($touched->modelKeys())->delete();
        foreach ($touched as $date) {
            if (isset($renamed[$date->day])) {
                $copy = $date->replicate();
                $copy->day = $renamed[$date->day];
                $copy->save();
            }
        }
    }

    /** Two parts that go on in the same way are one again. */
    private function mend(Event $event): void
    {
        $before = null;
        foreach ($event->times()->get() as $time) {
            if ($before !== null && $before->canceled_at === null && $time->canceled_at === null && $before->only(Time::OWN) === $time->only(Time::OWN)
                && $before->when()->sameAs($time->when()) && $before->when()->until(Day::FOREVER)->after($before->last_on) === $time->first_on) {
                $before->setWhen($before->when()->until($time->last_on));
                $time->delete();
                $before->save();
            } else {
                $before = $time;
            }
        }
    }

    /** The first date that hasn't begun, whether or not it's been moved. Null when all of it is over, or none of it has begun. */
    private function notYetBegun(Event $event): ?int
    {
        $now = now()->getTimestamp();
        $first = $event->times->first();
        if ($first->when()->moments($first->first_on, 'UTC')[0] > $now) {
            return null;
        }
        foreach ($event->times as $time) {
            $when = $time->when();
            for ($day = $when->after(intdiv($now, 86400) - 2); $day !== null; $day = $when->after($day)) {
                if ($when->moments($day, 'UTC')[0] > $now) {
                    return $day;
                }
            }
        }

        return null;
    }

    private function counted(When $when, ?int $count): When
    {
        return $count === null ? $when : $when->times($count);
    }

    private function date(Event $event, int $day): Time
    {
        return $this->calendar->date($event, $day, 'UTC')->time ?? throw new InvalidArgumentException('The event isn’t on that day.');
    }

    /**
     * Two hosts can press Save at the same moment: the second one waits, and works with what the first one left.
     *
     * @template T
     *
     * @param  Closure(Event): T  $do
     * @return T
     */
    private function locked(Event $event, Closure $do): mixed
    {
        return DB::transaction(function () use ($event, $do): mixed {
            $locked = Event::query()->lockForUpdate()->findOrFail($event->id);
            $result = $do($locked->load(['times', 'dates']));
            $this->fresh($locked);

            return $result;
        }, 3);
    }

    private function fresh(Event $event): Event
    {
        $event = Event::query()->with(['times', 'dates'])->findOrFail($event->id);
        $this->upcoming->refresh($event, true);
        OnPage::changed();

        return $event->refresh();
    }
}
