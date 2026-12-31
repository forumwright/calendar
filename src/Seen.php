<?php

namespace Forumwright\Calendar;

use Forumwright\Access\AccessResolver;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Members\Mutes;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Pages\Audience;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

/**
 * Who may see what. Every page, box, feed and email asks here and nowhere else, so none of them can show more than another.
 */
final class Seen
{
    /** @var array<int, Collection<int, Group>> */
    private array $groups = [];

    public function __construct(private readonly Settings $settings, private readonly AccessResolver $access, private readonly GroupAccess $members, private readonly Visible $visible, private readonly Mutes $mutes) {}

    /** May this reader open the calendar at all? */
    public function open(?User $reader): bool
    {
        return $this->access->can($reader, 'forum.view') && ($reader !== null || (bool) $this->settings->get('forumwright-calendar.guests', true));
    }

    /**
     * All events this reader finds on the calendar: those for everybody, and those of groups they'd see in the feed too. A draft is
     * only there for whoever runs it. Of a group they've muted there's only what they have to do with themselves.
     *
     * @param  bool  $plans  it's for their own plans: those don't go with a group that's muted
     * @return Builder<Event>
     */
    public function events(?User $reader, bool $plans = false): Builder
    {
        $groups = $this->groups($reader)->modelKeys();
        $muted = $reader === null || $plans || $groups === [] ? [] : array_values(array_intersect($groups, array_map(intval(...), $this->mutes->of($reader)['group'])));

        return Event::query()->where(fn (Builder $q) => $q->whereNull('group_id')->when($groups !== [], fn (Builder $q) => $q->orWhereIn('group_id', $groups)))
            ->when($reader !== null && $muted !== [], fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('group_id')->orWhereNotIn('group_id', $muted)->orWhereIn('id', self::theirs((int) $reader?->id))))
            ->where(fn (Builder $q) => $this->ready($q, $reader));
    }

    /** What a member runs, and what's ahead that they come to, may come to, or were added to. */
    private static function theirs(int $member): Query
    {
        $of = fn (string $table): Query => DB::table('forumwright_calendar_'.$table.' as a')->select('a.event_id')->where('a.user_id', $member);
        $from = Day::text(intdiv(now()->getTimestamp(), 86400) - 1); // yesterday can still be today for them
        // A date keeps its name when it's moved, so one that's ahead can be called March 9
        $moved = fn (Query $q) => $q->from('forumwright_calendar_dates as d')->whereColumn('d.event_id', 'a.event_id')->whereColumn('d.day', 'a.day')->where('d.moved_over_on', '>=', $from);

        return $of('hosts')->union($of('regulars')->where('a.until', '>=', $from))
            ->union($of('answers')->where('a.answer', '!=', 'no')->where(fn (Query $q) => $q->where('a.day', '>=', $from)->orWhereExists($moved)));
    }

    /**
     * May all of these open it, for whom a built page is drawn at once? They see the same tags and groups, and that's all we know of them. So where
     * guests may not, members only do when everybody may just by being one: a role that takes it away takes away every tag and every group, too.
     */
    public function openTo(Audience $who): bool
    {
        return $this->open(null) || (! $who->is('guests') && ($who->tags() !== [] || $who->groups()->isNotEmpty())
            && array_filter(range(0, 4), fn (int $trust): bool => ! $this->access->can(TagAccess::newcomer()->forceFill(['trust_level' => $trust]), 'forum.view')) === []);
    }

    /**
     * What all of them find on the calendar. Nobody's own draft is in it.
     *
     * @return Builder<Event>
     */
    public function forAll(Audience $who): Builder
    {
        return Event::query()->where('draft', false)->where(fn (Builder $q) => $q->whereNull('group_id')->orWhereIn('group_id', $who->groups()->modelKeys()));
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
