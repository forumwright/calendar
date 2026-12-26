<?php

namespace Forumwright\Calendar;

use Forumwright\Access\AccessResolver;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may see what. Every page, box, feed and email asks here and nowhere else, so none of them can show more than another.
 */
final class Seen
{
    /** @var array<int, Collection<int, Group>> */
    private array $groups = [];

    public function __construct(private readonly Settings $settings, private readonly AccessResolver $access, private readonly GroupAccess $members, private readonly Visible $visible) {}

    /** May this reader open the calendar at all? */
    public function open(?User $reader): bool
    {
        return $this->access->can($reader, 'forum.view') && ($reader !== null || (bool) $this->settings->get('forumwright-calendar.guests', true));
    }

    /**
     * All events this reader finds on the calendar: those for everybody, and those of groups they'd see in the feed too. A draft is
     * only there for whoever runs it.
     *
     * @return Builder<Event>
     */
    public function events(?User $reader): Builder
    {
        $groups = $this->groups($reader)->modelKeys();

        return Event::query()->where(fn (Builder $q) => $q->whereNull('group_id')->when($groups !== [], fn (Builder $q) => $q->orWhereIn('group_id', $groups)))
            ->where(fn (Builder $q) => $this->ready($q, $reader));
    }

    /**
     * Those of one group, on its own page: also when the reader has muted it. Only ask for somebody who may see the group.
     *
     * @return Builder<Event>
     */
    public function inGroup(Group $group, ?User $reader): Builder
    {
        return Event::query()->where('group_id', $group->id)->where(fn (Builder $q) => $this->ready($q, $reader));
    }

    /**
     * @param  Builder<Event>  $q
     * @return Builder<Event>
     */
    private function ready(Builder $q, ?User $reader): Builder
    {
        return $q->where('draft', false)->when($reader !== null, fn (Builder $q) => $q->orWhereIn('id', DB::table('forumwright_calendar_hosts')->select('event_id')->where('user_id', $reader?->id)));
    }

    /**
     * The groups with events that this reader may see.
     *
     * @return Collection<int, Group>
     */
    public function groups(?User $reader): Collection
    {
        return $this->groups[$reader->id ?? 0] ??= $this->ask($reader);
    }

    /** One event by its address. The site's moderators can open those of a private group too, as they can the group. */
    public function may(Event $event, ?User $reader): bool
    {
        if (! $this->open($reader) || ($event->draft && ! $this->runs($event, $reader) && ! $this->looks($event, $reader))) {
            return false;
        }
        if ($event->group_id === null) {
            return true;
        }

        return $event->group !== null && $event->group->course_id === null && $this->members->canView($reader, $event->group);
    }

    /** A draft that waits for a yes is there for those who can say it. */
    private function looks(Event $event, ?User $reader): bool
    {
        return $event->asked_at !== null && $reader !== null && $this->access->can($reader, May::MANAGE);
    }

    /** Whoever runs it reads the hidden address and the link. */
    public function runs(Event $event, ?User $reader): bool
    {
        return $reader !== null && $event->hosts->contains($reader->id);
    }

    /** @return Collection<int, Group> */
    private function ask(?User $reader): Collection
    {
        $with = DB::table('forumwright_calendar_events')->whereNotNull('group_id')->distinct()->pluck('group_id')->map(intval(...))->all();

        return $with === [] ? new Collection : $this->visible->for($reader, array_values($with))['groups'];
    }
}
