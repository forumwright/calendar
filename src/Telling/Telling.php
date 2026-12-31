<?php

namespace Forumwright\Calendar\Telling;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Signing;
use Forumwright\Calendar\Look\Mailed;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Models\User;
use Forumwright\Notifications\Tell;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tells people what stands in News, and reminds them, once a minute and for a few seconds at most. A few people at a time, each time in
 * one step with how far it is: stopped anywhere, it goes on there, and nobody hears anything twice or not at all.
 */
final class Telling
{
    private const SECONDS = 20.0;

    /** People in one step */
    private const AT_ONCE = 25;

    /** The question to whoever a host added and who hasn't answered. In "sent" it stands where the minutes do. */
    private const ASK = 0;

    /** Whole days begin at nine in the morning, by the site's clock: nobody wants to hear of a holiday at midnight. */
    private const MORNING = 540;

    private const KINDS = [News::MOVED => 'changed', News::PLACE => 'changed', News::CANCELED => 'changed', News::BACK => 'changed', News::GONE => 'changed', News::WROTE => 'changed',
        News::UP => 'place', News::OFF => 'place', News::ASKED => 'asked', News::FRESH => 'new'];

    private float $stop = 0;

    public function __construct(private readonly Calendar $calendar, private readonly Signing $signing) {}

    public function run(float $seconds = self::SECONDS): void
    {
        $this->stop = microtime(true) + $seconds;
        $this->news();
        $this->reminders();
        DB::table('forumwright_calendar_sent')->where('starts_at', '<', now()->subDays(2))->delete();
    }

    // ---- news ---------------------------------------------------------------------------------------------------------------------------------

    private function news(): void
    {
        foreach (DB::table('forumwright_calendar_news')->where('done', false)->where('at', '<=', now()->subMinute())->orderBy('id')->limit(200)->pluck('id') as $id) {
            while ($this->some('forumwright_calendar_news', $id, fn (\stdClass $row): Collection => $this->who($row), $this->tell(...))) {
                if (microtime(true) > $this->stop) {
                    return;
                }
            }
        }
    }

    /**
     * The next few people a row is for.
     *
     * @return Collection<int, int>
     */
    private function who(\stdClass $row): Collection
    {
        $people = match ($row->what) {
            News::UP, News::OFF, News::ASKED, News::GONE => DB::table('forumwright_calendar_news_people')->where('news_id', $row->id)->select('user_id'),
            News::FRESH => self::hearOfNew((int) $row->event_id),
            default => $this->signedUp((int) $row->event_id, (string) $row->day, (string) $row->last_day, $row->what === News::WROTE),
        };

        return DB::query()->fromSub($people, 'people')->where('user_id', '>', $row->upto)->when($row->by_id !== null, fn (Builder $q) => $q->where('user_id', '!=', $row->by_id))
            ->distinct()->orderBy('user_id')->limit($row->what === News::FRESH ? Tell::MOST : self::AT_ONCE)->pluck('user_id')->map(intval(...));
    }

    /**
     * Who hears about a new event: this is the one place that decides it. Whoever asked to, and the members of its group, but nobody who
     * has muted that group. Should Forumwright tell them about the event's discussion one day, they can be left out here.
     */
    public static function hearOfNew(int $event): Builder
    {
        $group = DB::table('forumwright_calendar_events as e')->join('groups as g', 'g.id', '=', 'e.group_id')->where('e.id', $event)->first(['g.id', 'g.visibility']);
        $asked = DB::table('forumwright_calendar_members')->where('new_events', true)->select('user_id');
        if ($group === null) {
            return $asked;
        }
        $muted = DB::table('member_mutes')->where('kind', 'group')->where('value', (string) $group->id)->select('user_id');
        $members = DB::table('group_members')->where('group_id', $group->id)->where('state', 'active')->whereNotIn('user_id', $muted)->select('user_id');

        return $group->visibility === 'private' ? $members : $asked->whereNotIn('user_id', $muted)->union($members);
    }

    /** Whoever comes to one of these dates, waits for a place or may come. $in: only who has a place. */
    private function signedUp(int $event, string $from, string $to, bool $in): Builder
    {
        $from = max(substr($from, 0, 10), Day::text(intdiv(now()->getTimestamp(), 86400) - 1));
        $answers = DB::table('forumwright_calendar_answers')->where('event_id', $event)->whereBetween('day', [$from, substr($to, 0, 10)]);
        $regulars = DB::table('forumwright_calendar_regulars as r')->where('r.event_id', $event)->where('r.since', '<=', substr($to, 0, 10))->where('r.until', '>=', $from)->when($in, fn (Builder $q) => $q->where('r.waiting', false));
        if (substr($to, 0, 10) === $from) { // what somebody said about this date counts more than "every time"
            $regulars->whereNotExists(fn (Builder $q) => $q->from('forumwright_calendar_answers as a')->whereColumn('a.event_id', 'r.event_id')->whereColumn('a.user_id', 'r.user_id')->where('a.day', $from));
        }

        return $answers->when($in, fn (Builder $q) => $q->where('answer', 'going')->where('waiting', false), fn (Builder $q) => $q->where('answer', '!=', 'no'))->select('user_id')->union($regulars->select('r.user_id'));
    }

    /** @param  Collection<int, int>  $people */
    private function tell(\stdClass $row, Collection $people): void
    {
        $day = Day::of(substr((string) $row->day, 0, 10));
        $about = $row->event_id.'@'.Day::text($day).':'.$row->what.($row->what === News::WROTE ? ':'.$row->id : '');
        $kind = 'forumwright-calendar.'.self::KINDS[$row->what];
        $tell = app(Tell::class);
        $event = Event::query()->with(['times', 'dates'])->find($row->event_id);
        $o = $event === null ? null : $this->calendar->date($event, $day, Reader::site());
        if ($row->what === News::FRESH) {
            $tell->members($people->all(), $kind, $about, $o === null ? null : Carbon::createFromTimestamp($o->start));

            return;
        }
        // Whoever muted the host still has to know that the door is closed: so nobody's name stands beside a change. A host's own words
        // and invitations are from somebody, and there Forumwright keeps the two apart
        $by = in_array($row->what, [News::WROTE, News::ASKED], true) && $row->by_id !== null ? User::query()->find($row->by_id) : null;
        $until = $o !== null && (string) $row->day === (string) $row->last_day ? Carbon::createFromTimestamp($o->end) : null;
        foreach ($people as $user) {
            $tell->member($user, $kind, $about, $by, until: $until);
        }
    }

    // ---- reminders ------------------------------------------------------------------------------------------------------------------------------

    private function reminders(): void
    {
        $due = $this->due();
        // Most are out already: one question for all of them
        $out = $due === [] ? [] : DB::table('forumwright_calendar_sent')->where('done', true)->get(['event_id', 'starts_at', 'lead'])->mapWithKeys(fn (object $r) => [$r->event_id.'|'.$r->starts_at.'|'.$r->lead => true])->all();
        foreach ($due as [$o, $start, $lead]) {
            $key = ['event_id' => $o->event->id, 'starts_at' => date('Y-m-d H:i:s', $start), 'lead' => $lead];
            if (isset($out[implode('|', $key)])) {
                continue;
            }
            DB::table('forumwright_calendar_sent')->insertOrIgnore($key);
            $id = DB::table('forumwright_calendar_sent')->where($key)->where('done', false)->value('id');
            // An email takes a few minutes to go out. Ten minutes before, that's too late: then it's only for the site and a push
            $at = $lead === 10 ? now()->addMinute() : Carbon::createFromTimestamp($start);
            if ($id !== null && $lead !== self::ASK) {
                app(Mailed::class)->prepare($o->event);
            }
            while ($id !== null && $this->some('forumwright_calendar_sent', $id, fn (\stdClass $row): Collection => $this->reminded($o, $lead, (int) $row->upto), function (\stdClass $row, Collection $people) use ($o, $lead, $at): void {
                foreach ($people as $user => $wants) {
                    if ($wants) {
                        app(Tell::class)->member($user, 'forumwright-calendar.'.($lead === self::ASK ? 'asked' : 'reminder'), $o->event->id.'@'.Day::text($o->day).($lead === self::ASK ? ':'.News::ASKED : ''), until: $at);
                    }
                }
            })) {
                if (microtime(true) > $this->stop) {
                    return;
                }
            }
        }
    }

    /**
     * The reminders whose time has come, and isn't long over: one that would be late by more than half its lead isn't sent at all.
     *
     * @return list<array{Occurrence, int, int}> the date, when it begins, and minutes before
     */
    private function due(): array
    {
        $now = now()->getTimestamp();
        $site = Reader::site();
        [$today] = Clock::local($now, $site);
        $said = DB::table('forumwright_calendar_answers')->select('event_id')->where('day', '>=', Day::text($today - 1))->union(DB::table('forumwright_calendar_regulars')->select('event_id')->where('until', '>=', Day::text($today)));
        $events = Event::query()->where('draft', false)->whereNull('canceled_at')->where('next_until', '>', now())->where('next_at', '<=', now()->addDays(9))->whereIn('id', $said)->with(['times', 'dates'])->get();
        $due = [];
        foreach ($events as $event) {
            foreach ($this->calendar->of($event, $today, $today + 8, $site) as $o) {
                if ($o->isCanceled()) {
                    continue;
                }
                $start = $o->isWhole() ? Clock::at($o->first, self::MORNING, $site) : $o->start;
                foreach (Reminders::LEADS as $lead) {
                    $late = $now - ($start - $lead * 60);
                    if ($late >= 0 && $late < $lead * 30 && ! ($o->isWhole() && $lead < 1440)) {
                        $due[] = [$o, $start, $lead];
                    }
                }
                $answer = min($start, $this->signing->closes($o));
                if ($now >= $answer - 86400 && $now < $answer) {
                    $due[] = [$o, $start, self::ASK];
                }
            }
        }
        usort($due, fn (array $a, array $b) => [$a[1], $a[2]] <=> [$b[1], $b[2]]);

        return $due;
    }

    /**
     * The next few who have a place and said so themselves, and whether they want this one. Or those who haven't answered yet.
     *
     * @return Collection<int, bool> by their numbers
     */
    private function reminded(Occurrence $o, int $lead, int $upto): Collection
    {
        $day = Day::text($o->day);
        $answers = DB::table('forumwright_calendar_answers')->where('event_id', $o->event->id)->where('day', $day)->where('answer', 'going')->select('user_id');
        if ($lead === self::ASK) {
            return $answers->whereNotNull('said_by')->where('user_id', '>', $upto)->orderBy('user_id')->limit(self::AT_ONCE)->pluck('user_id')->mapWithKeys(fn ($id) => [(int) $id => true]);
        }
        $regulars = DB::table('forumwright_calendar_regulars as r')->where('r.event_id', $o->event->id)->where('r.since', '<=', $day)->where('r.until', '>=', $day)->where('r.waiting', false)->select('r.user_id')
            ->whereNotExists(fn (Builder $q) => $q->from('forumwright_calendar_answers as a')->whereColumn('a.event_id', 'r.event_id')->whereColumn('a.user_id', 'r.user_id')->where('a.day', $day));

        return DB::query()->fromSub($answers->whereNull('said_by')->where('waiting', false)->union($regulars), 'p')->where('p.user_id', '>', $upto)
            ->leftJoin('forumwright_calendar_members as m', 'm.user_id', '=', 'p.user_id')
            ->leftJoin('forumwright_calendar_reminds as o', fn (JoinClause $j) => $j->on('o.user_id', '=', 'p.user_id')->where('o.event_id', $o->event->id))
            ->orderBy('p.user_id')->limit(self::AT_ONCE)->get(['p.user_id', 'm.remind as usual', 'o.remind as own'])
            ->mapWithKeys(fn (object $r) => [(int) $r->user_id => in_array($lead, Reminders::read($r->own ?? $r->usual), true)]);
    }

    /**
     * One step: the next few of a row are told, and how far it is stands there in the same moment. The row is ours meanwhile, whoever
     * else is at work.
     *
     * @param  callable(\stdClass): Collection<int, mixed>  $who
     * @param  callable(\stdClass, Collection<int, mixed>): void  $tell
     * @return bool whether there may be more
     */
    private function some(string $table, int $id, callable $who, callable $tell): bool
    {
        return DB::transaction(function () use ($table, $id, $who, $tell): bool {
            $row = DB::table($table)->where('id', $id)->where('done', false)->lockForUpdate()->first();
            if ($row === null) {
                return false;
            }
            $people = $who($row);
            if ($people->isEmpty()) {
                // News that everybody has heard goes. What a host wrote is read again whenever somebody looks at it
                ($row->what ?? News::WROTE) === News::WROTE ? DB::table($table)->where('id', $id)->update(['done' => true]) : DB::table($table)->where('id', $id)->delete();

                return false;
            }
            $tell($row, $people);
            DB::table($table)->where('id', $id)->update(['upto' => $table === 'forumwright_calendar_sent' ? $people->keys()->max() : $people->max()]);

            return true;
        }, 3);
    }
}
