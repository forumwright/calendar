<?php

namespace Forumwright\Calendar\Making;

use Closure;
use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\OneDate;
use Forumwright\Calendar\Planning;
use Forumwright\Calendar\Talk\Discussion;
use Forumwright\Calendar\Telling\ToHosts;
use Forumwright\Calendar\Time;
use Forumwright\Calendar\Words;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Events somebody suggested. Until the team says yes one is a draft that asks: only whoever runs it and the team see it. A no goes back
 * to them with the reason, and they can change it and ask again.
 */
final class Waiting
{
    /** What the team said yes to, and wants to know about when it's different. */
    public const WHAT = ['title', 'text', 'picture', 'when', 'place', 'link', 'why'];

    /** Nobody reads these on an event's page: what the calendar keeps for itself, and what the team has said. */
    private const ASIDE = ['id', 'event_id', 'draft', 'asked_at', 'refused', 'changed_at', 'changed_by', 'changed_what', 'needs_host_at', 'turn', 'post_id', 'next_at', 'next_until', 'created_at', 'updated_at'];

    public function __construct(private readonly May $may, private readonly Planning $planning, private readonly Discussion $discussion) {}

    /** @return Builder<Event> the one that waits longest first */
    public static function all(): Builder
    {
        return Event::query()->where('draft', true)->whereNotNull('asked_at')->orderBy('asked_at')->orderBy('id');
    }

    /** @return Builder<Event> on the calendar, and different since the team's yes */
    public static function changed(): Builder
    {
        return Event::query()->whereNotNull('changed_at')->orderBy('changed_at')->orderBy('id');
    }

    /** How many the team has to look at. */
    public static function count(): int
    {
        return self::all()->count() + self::changed()->count();
    }

    /**
     * What people read of an event, on all of its dates.
     *
     * @return array<string, mixed>
     */
    public static function reads(Event $event): array
    {
        $event = Event::query()->with(['times', 'dates'])->findOrFail($event->id);
        $all = $event->times->concat($event->dates);
        $of = fn (string ...$columns): array => $all->map(fn (Time|OneDate $t): array => array_values($t->only($columns)))->unique()->values()->all();

        return [
            'title' => [$event->title, $of('title')], 'text' => [$event->line, $event->body], 'picture' => $event->picture, 'when' => $all->map(fn (Time|OneDate $t) => $t->when())->all(),
            'place' => $of('place', 'area'), 'link' => $of('link'), 'why' => [$event->canceled_why, $of('canceled_why')],
        ];
    }

    /**
     * The dates on which people read something that the page of this one doesn't show. "April 6 and all later ones" is one line, and a
     * date has one of its own only when it's different from those.
     *
     * @return list<array{Occurrence, bool, list<string>}> in order; whether it's for all later ones, too; and what's different, see unlike()
     */
    public static function elsewhere(Occurrence $o, string $zone): array
    {
        $out = [];
        foreach ($o->event->times as $time) {
            $part = new Occurrence($o->event, $time, null, $time->first_on, false, $time->when(), $time->first_on, $zone);
            $out[] = [$part, $time->unit !== null, $part->unlike($o)];
        }
        foreach ($o->event->dates as $one) {
            $date = (new Calendar)->date($o->event, $one->day, $zone);
            if ($date !== null && $date->unlike($date->planned($zone)) !== []) {
                $out[] = [$date, false, $date->unlike($o)];
            }
        }
        $out = array_values(array_filter($out, fn (array $line): bool => $line[2] !== []));
        usort($out, fn (array $a, array $b): int => $a[0]->start <=> $b[0]->start);

        return $out;
    }

    /**
     * All of an event as one short mark, for the page that shows it. It comes back with the team's yes, so that's a yes to what was on
     * the screen, and to nothing else.
     */
    public static function mark(Event $event): string
    {
        $event->loadMissing(['times', 'dates', 'hosts']);
        $own = fn (Model $m): array => array_map(fn (mixed $v): ?string => $v === null ? null : (string) $v, array_diff_key($m->getRawOriginal(), array_flip(self::ASIDE)));

        return hash('sha256', serialize([$own($event), $event->times->map($own)->all(), $event->dates->map($own)->all(), $event->hosts->sortBy('id')->modelKeys()]));
    }

    /**
     * Somebody changes an event, and $do does it. Nobody else gets in between, so what's different afterward was either there before the
     * team's yes, or the team hears about it.
     *
     * @template T
     *
     * @param  string|null  $mark  of what was on their screen
     * @param  Closure(Event): T  $do
     * @return T
     */
    public function changing(Event $event, User $by, ?string $mark, Closure $do): mixed
    {
        return DB::transaction(function () use ($event, $by, $mark, $do): mixed {
            $now = Event::query()->lockForUpdate()->findOrFail($event->id);
            [$was, $seen] = $now->draft ? [null, false] : [self::reads($now), $mark === self::mark($now)];
            $result = $do($now);
            $event->refresh();
            if ($was !== null) {
                $this->look($event, $was, $by, $seen);
            }

            return $result;
        }, 3);
    }

    /**
     * It's on the calendar, and somebody has changed it. When they can only suggest, the team gets it to look at again: it stays where it
     * is, but nobody makes something else out of an event that had its yes without anybody noticing.
     *
     * @param  array<string, mixed>  $was  what reads() said before
     * @param  bool  $seen  did they have all of it on their screen?
     */
    private function look(Event $event, array $was, User $by, bool $seen): void
    {
        if ($event->group_id !== null) {
            return;
        }
        if ($this->may->freely($by)) {
            $this->may->manages($by) && $seen && $this->clear($event);
        } else {
            $is = self::reads($event);
            $what = array_filter(self::WHAT, fn (string $w): bool => $was[$w] != $is[$w] || in_array($w, explode(',', (string) $event->changed_what), true));
            $new = array_filter(self::WHAT, fn (string $w): bool => $was[$w] != $is[$w]);
            if ($new !== []) {
                $event->newQuery()->whereKey($event->id)->toBase()->update(['changed_at' => now(), 'changed_by' => $by->id, 'changed_what' => implode(',', $what)]);
            }
        }
    }

    /**
     * The team has looked at what's different.
     *
     * @throws Unread
     */
    public function fine(Event $event, ?string $mark): void
    {
        DB::transaction(function () use ($event, $mark): void {
            $now = Event::query()->lockForUpdate()->findOrFail($event->id);
            if ($now->changed_at !== null) { // otherwise somebody else was faster
                $mark === self::mark($now) ? $this->clear($now) : throw new Unread;
            }
        }, 3);
    }

    private function clear(Event $event): void
    {
        $event->newQuery()->whereKey($event->id)->toBase()->update(['changed_at' => null, 'changed_by' => null, 'changed_what' => null]);
    }

    /** "the title and the link" */
    public static function says(Event $event): string
    {
        return Words::and(array_map(fn (string $w): string => __('calendar::make.changed_what.'.$w), array_values(array_intersect(self::WHAT, explode(',', (string) $event->changed_what)))));
    }

    /**
     * Puts a draft on the calendar, or asks for it: whichever this member may.
     *
     * @param  string|null  $mark  of what was on their screen, for a yes to somebody's suggestion
     * @return string what to tell them
     *
     * @throws Unread
     */
    public function publish(Event $event, User $me, ?string $mark = null): string
    {
        $up = $freely = $asked = false;
        $this->planning->describe($event, function (Event $now) use ($me, $mark, &$up, &$freely, &$asked): array {
            [$up, $freely, $asked] = [! $now->draft, $this->may->freely($me, $now->group), $now->asked_at !== null];

            return match (true) {
                $up => [], // somebody else was faster
                ! $freely => ['asked_at' => now(), 'refused' => null],
                $asked && $mark !== self::mark($now) => throw new Unread,
                default => ['draft' => false, 'asked_at' => null, 'refused' => null],
            };
        });
        if ($up || ! $freely) {
            return __('calendar::make.'.($up ? 'made' : 'asked'));
        }
        if ($asked) {
            ToHosts::answer($event, ToHosts::YES, $me);
        }
        // The discussion is opened by whoever suggested the event, not by the one who said yes
        $by = $asked ? ($event->user ?? $me) : $me;

        return trim(__('calendar::make.made').' '.($event->refresh()->talk ? $this->discussion->open($event, $by, $event->tag_id) : null));
    }

    /** @return bool false when somebody else of the team has said something already */
    public function refuse(Event $event, string $why, User $me): bool
    {
        $waits = false;
        $this->planning->describe($event, function (Event $now) use ($why, &$waits): array {
            $waits = $now->draft && $now->asked_at !== null;

            return $waits ? ['asked_at' => null, 'refused' => mb_substr(trim($why), 0, 500)] : [];
        });
        if ($waits) {
            ToHosts::answer($event, ToHosts::NO, $me);
        }

        return $waits;
    }
}
