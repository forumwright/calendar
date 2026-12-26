<?php

namespace Forumwright\Calendar\Pages;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Going\Cards;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Road;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Words;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Illuminate\Support\Collection;

/** A group's own events, as a tab on its page. Core asks for it only when this reader may see the group. */
final class InGroup
{
    public const TAB = 'events';

    /** A day isn't cut in two, so it can be a few more. */
    private const ROWS = 20;

    public function __construct(
        private readonly Calendar $calendar,
        private readonly Seen $seen,
        private readonly Reader $reader,
        private readonly Words $words,
        private readonly Categories $categories,
        private readonly Art $art,
        private readonly May $may,
        private readonly Cards $cards,
        private readonly GroupAccess $members,
    ) {}

    public static function url(Group $group, ?int $from = null): string
    {
        return $group->url().'?tab='.self::TAB.($from === null ? '' : '&from='.Day::text($from).'#cal-events');
    }

    /** How many are on or ahead. It stands on every page of the group, so it's one question. */
    public function count(Group $group): int
    {
        return $this->seen->inGroup($group, null)->where('next_until', '>', now())->count();
    }

    /** @return array<string, mixed> */
    public function page(Group $group): array
    {
        $user = $this->reader->user;
        $asked = request()->query('from');
        $picked = is_string($asked) ? Spot::read($asked) : null;
        $road = Road::of($this->reader, $this->seen->inGroup($group, $user));
        if ($picked === $this->reader->today || ($picked !== null && ! $road->leads(new Spot('list', $picked)))) {
            $picked = null; // a tab can't answer "not found": Forumwright would take it for a fault of ours, and write it down each time
        }
        $from = $picked ?? $this->reader->today;
        $next = $this->next($group);
        $lead = $picked === null ? $next : null; // whoever looks at another time has seen it

        $to = $from + Spot::LISTED - 1;
        $rows = [];
        $further = $this->seen->inGroup($group, $user)->whereHas('times', fn ($q) => $q->where('over_on', '>', Day::text($to)))->exists() ? $to + 1 : null;
        foreach ($this->calendar->between($this->seen->inGroup($group, $user), $from, $to, $this->reader->zone) as $o) {
            $over = $picked === null && $o->end <= $this->reader->now;
            $before = $o->shownUntil() < $from && ! $o->isOn($this->reader->now); // it only runs past midnight into these days
            if ($over || $before || ($lead !== null && Crowd::key($o) === Crowd::key($lead))) {
                continue;
            }
            if (count($rows) >= self::ROWS && $o->first > max($from, end($rows)->first)) {
                $further = $o->first;
                break;
            }
            $rows[] = $o;
        }

        [$year, $month] = Day::parts($picked ?? $lead->first ?? $from);
        $one = Day::make($year, $month, 1);
        $last = $one + Day::inMonth($year, $month) - 1;
        $month = fn (int $first, int $last): bool => Spot::read(Day::text($first)) !== null && $road->has($first, $last);
        $previous = Day::make(...[...array_slice(Day::parts($one - 1), 0, 2), 1]);
        $runs = $this->members->canModerate($user, $group);

        return [
            'group' => $group, 'groups' => new Collection, 'spot' => new Spot('list', $from, null, '', [], ''), 'reader' => $this->reader, 'words' => $this->words, 'categories' => $this->categories, 'art' => $this->art,
            'lead' => $lead, 'rows' => $rows, 'picked' => $picked, 'further' => $further,
            'one' => $one, 'road' => $road, 'before' => $month($previous, $one - 1) ? $previous : null, 'after' => $month($last + 1, $last + 1) ? $last + 1 : null,
            'heat' => $this->calendar->perDay($this->seen->inGroup($group, $user), $one, $last, $this->reader->zone)[0],
            'bare' => $next === null && $rows === [] && $picked === null && ! $this->seen->inGroup($group, $user)->exists(),
            'canAdd' => $this->may->add($user, $group), 'runs' => $runs, 'everyone' => $this->may->everyone($group),
            'staff' => $this->members->isMember($user, $group) && ! $runs ? $this->staff($group) : [],
        ] + $this->cards->around($lead === null ? $rows : [$lead, ...$rows], $user);
    }

    /** What's on now, else what comes next. Of several, because a whole day begins in the table as soon as it does anywhere on Earth. */
    private function next(Group $group): ?Occurrence
    {
        $next = null;
        foreach ($this->seen->inGroup($group, null)->where('next_until', '>', date('Y-m-d H:i:s', $this->reader->now))->orderBy('next_at')->orderBy('id')->with(['times', 'dates'])->limit(12)->get() as $event) {
            foreach ($this->calendar->coming($event, $this->reader->now, 8, $this->reader->zone) as $o) {
                if (! $o->isCanceled()) {
                    $next = $next === null || $o->start < $next->start ? $o : $next;
                    break;
                }
            }
        }

        return $next;
    }

    /** @return list<string> the first few of those who run it, its owner in front */
    private function staff(Group $group): array
    {
        return GroupMember::query()->where('group_id', $group->id)->where('state', 'active')->whereIn('role', [GroupMember::OWNER, GroupMember::MODERATOR])->with('user:id,display_name')
            ->orderByRaw('case when role = ? then 0 else 1 end', [GroupMember::OWNER])->orderBy('id')->limit(3)->get()->map(fn (GroupMember $m): ?string => $m->user?->display_name)->filter()->values()->all();
    }
}
