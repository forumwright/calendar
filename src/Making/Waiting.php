<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\May;
use Forumwright\Calendar\OneDate;
use Forumwright\Calendar\Planning;
use Forumwright\Calendar\Talk\Discussion;
use Forumwright\Calendar\Telling\ToHosts;
use Forumwright\Calendar\Time;
use Forumwright\Calendar\Words;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Events somebody suggested. Until the team says yes one is a draft that asks: only whoever runs it and the team see it. A no goes back
 * to them with the reason, and they can change it and ask again.
 */
final class Waiting
{
    /** What the team said yes to, and wants to know about when it's different. */
    public const WHAT = ['title', 'text', 'picture', 'when', 'place', 'link', 'why'];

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
     * Somebody has changed an event that's on the calendar. When they can only suggest, the team gets it to look at again: it stays where it
     * is, but nobody makes something else out of an event that had its yes without anybody noticing.
     *
     * @param  array<string, mixed>  $was  what reads() said before
     */
    public function look(Event $event, array $was, User $by): void
    {
        if ($event->draft || $event->group_id !== null) {
            return;
        }
        if ($this->may->freely($by)) {
            $this->may->manages($by) && $this->fine($event); // they have just seen all of it
        } else {
            $is = self::reads($event);
            $what = array_filter(self::WHAT, fn (string $w): bool => $was[$w] != $is[$w] || in_array($w, explode(',', (string) $event->changed_what), true));
            $new = array_filter(self::WHAT, fn (string $w): bool => $was[$w] != $is[$w]);
            if ($new !== []) {
                $event->newQuery()->whereKey($event->id)->toBase()->update(['changed_at' => now(), 'changed_by' => $by->id, 'changed_what' => implode(',', $what)]);
            }
        }
    }

    /** The team has looked. */
    public function fine(Event $event): void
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
     * @return string what to tell them
     */
    public function publish(Event $event, User $me): string
    {
        if (! $this->may->freely($me, $event->group)) {
            $this->planning->describe($event, ['asked_at' => now(), 'refused' => null]);

            return __('calendar::make.asked');
        }
        // The discussion is opened by whoever suggested the event, not by the one who said yes
        $by = $event->asked_at === null ? $me : ($event->user ?? $me);
        $asked = $event->asked_at !== null;
        $this->planning->describe($event, ['draft' => false, 'asked_at' => null, 'refused' => null]);
        if ($asked) {
            ToHosts::answer($event, ToHosts::YES, $me);
        }

        return trim(__('calendar::make.made').' '.($event->refresh()->talk ? $this->discussion->open($event, $by, $event->tag_id) : null));
    }

    public function refuse(Event $event, string $why, User $me): void
    {
        $this->planning->describe($event, ['asked_at' => null, 'refused' => mb_substr(trim($why), 0, 500)]);
        ToHosts::answer($event, ToHosts::NO, $me);
    }
}
