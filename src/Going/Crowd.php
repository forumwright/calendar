<?php

namespace Forumwright\Calendar\Going;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Occurrence;
use Forumwright\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How many come to the dates on a page, who, and what one member said about them. As many questions to the database for one date as
 * for sixty.
 *
 * It says what is, and not who may know it: names are only for whoever May::names() says.
 */
final class Crowd
{
    /** What a picture and a name need of a member. */
    public const WHO = ['id', 'handle', 'display_name', 'avatar_path'];

    public function __construct(private readonly Known $known) {}

    /**
     * What this member said, for each date they said something about.
     *
     * @param  list<Occurrence>  $dates
     * @return array<string, Place> by key()
     */
    public function said(array $dates, ?User $user): array
    {
        if ($user === null || $dates === []) {
            return [];
        }
        $days = array_map(fn (Occurrence $o) => $o->day, $dates);
        [$from, $to] = [Day::text(min($days)), Day::text(max($days))];
        $every = $out = [];
        // By the member and not by the events: a month can have thousands of those, and one person's answers are few
        foreach (DB::table('forumwright_calendar_regulars')->where('user_id', $user->id)->where('until', '>=', $from)->where('since', '<=', $to)->get() as $r) {
            $every[$r->event_id][] = [Day::of((string) $r->since), Day::of((string) $r->until), new Place($user->id, Answer::Going, (int) $r->guests, (bool) $r->waiting, (int) $r->turn, true, $r->up_at)];
        }
        foreach ($every === [] ? [] : $dates as $o) {
            foreach ($every[$o->event->id] ?? [] as [$since, $until, $place]) {
                if ($since <= $o->day && $until >= $o->day) {
                    $out[self::key($o)] = $place;
                }
            }
        }
        foreach (DB::table('forumwright_calendar_answers')->where('user_id', $user->id)->whereBetween('day', [$from, $to])->get() as $a) {
            $out[$a->event_id.'@'.Day::of((string) $a->day)] = new Place($user->id, Answer::from($a->answer), (int) $a->guests, (bool) $a->waiting, (int) $a->turn, (bool) $a->regular, $a->up_at, self::by($a));
        }

        return $out;
    }

    /**
     * The events this member said they come to, or wait for, on any date. Not what a host put them on.
     *
     * @return Builder of their numbers
     */
    public function plans(User $user): Builder
    {
        return DB::table('forumwright_calendar_answers')->select('event_id')->where('user_id', $user->id)->where('answer', Answer::Going->value)->whereNull('said_by')
            ->union(DB::table('forumwright_calendar_regulars')->select('event_id')->where('user_id', $user->id));
    }

    /** Do they come every time, whatever they said about one date? */
    public function comesEveryTime(Occurrence $o, User $user): bool
    {
        return DB::table('forumwright_calendar_regulars')->where('event_id', $o->event->id)->where('user_id', $user->id)->where('until', Day::text(Day::FOREVER))->exists();
    }

    /**
     * @param  list<Occurrence>  $dates
     * @return array<string, Numbers> by key(), for each of them
     */
    public function numbers(array $dates): array
    {
        if ($dates === []) {
            return [];
        }
        $sums = 'sum(case when answer = ? and not waiting then 1 + %1$s else 0 end) as going, sum(case when answer = ? and waiting then 1 else 0 end) as waiting, sum(case when answer = ? then 1 else 0 end) as maybe';
        $said = $this->near('answers', $dates)->select('event_id', 'day')->selectRaw(sprintf($sums, 'guests'), ['going', 'going', 'maybe'])->groupBy('event_id', 'day')->get()
            ->keyBy(fn (object $r) => $r->event_id.'@'.Day::of((string) $r->day));
        $every = $this->near('regulars', $dates)->select('event_id', 'since', 'until')
            ->selectRaw('sum(case when waiting then 0 else 1 + guests end) as going, sum(case when waiting then 1 else 0 end) as waiting')->groupBy('event_id', 'since', 'until')->get()->groupBy('event_id');
        // Whoever comes every time and said something about this date counts once
        $twice = $every->isEmpty() ? new Collection : $this->both($dates)->select('a.event_id', 'a.day')
            ->selectRaw(strtr('sum(case when R.waiting then 0 else 1 + R.guests end) as going, sum(case when R.waiting then 1 else 0 end) as waiting', ['R.waiting' => $this->wrap('r.waiting'), 'R.guests' => $this->wrap('r.guests')]))
            ->groupBy('a.event_id', 'a.day')->get()->keyBy(fn (object $r) => $r->event_id.'@'.Day::of((string) $r->day));
        $out = [];
        foreach ($dates as $o) {
            $key = self::key($o);
            $here = ($every->get($o->event->id) ?? new Collection)->filter(fn (object $r) => Day::of((string) $r->since) <= $o->day && Day::of((string) $r->until) >= $o->day);
            $out[$key] = new Numbers(
                (int) ($said[$key]->going ?? 0) + (int) $here->sum('going') - (int) ($twice[$key]->going ?? 0),
                (int) ($said[$key]->waiting ?? 0) + (int) $here->sum('waiting') - (int) ($twice[$key]->waiting ?? 0),
                (int) ($said[$key]->maybe ?? 0),
            );
        }

        return $out;
    }

    /**
     * Some of those who are going, for a row of pictures: first the ones this reader knows.
     *
     * @param  list<Occurrence>  $dates
     * @param  bool  $asked  also whoever a host added and who hasn't answered yet: that's for the hosts
     * @return array<string, list<Person>> by key()
     */
    public function faces(array $dates, ?User $reader, int $each = 5, bool $asked = false): array
    {
        if ($dates === []) {
            return [];
        }
        $rank = $this->known->ids($reader);
        // The reader first, then who has just moved up, then the ones they know, then as they came. In the database already, so nobody
        // of them is left out of a long list.
        $friends = array_slice(array_keys($rank), 0, 500);
        $recent = date('Y-m-d H:i:s', now()->getTimestamp() - 86400);
        $order = 'case when '.$this->wrap('user_id').' = ? then 0 when '.$this->wrap('up_at').' > ? then 1'
            .($friends === [] ? '' : ' when '.$this->wrap('user_id').' in ('.implode(', ', array_fill(0, count($friends), '?')).') then 2').' else 3 end, '.$this->wrap('turn');
        $bind = [$reader->id ?? 0, $recent, ...$friends];
        $first = fn (Builder $q, string $by, int $most): Collection => DB::query()->fromSub($q->selectRaw('row_number() over (partition by '.$by.' order by '.$order.') as place', $bind), 'ranked')->where('place', '<=', $most)->orderBy('place')->get();
        $said = $first($this->near('answers', $dates)->where('answer', 'going')->where('waiting', false)->when(! $asked, fn (Builder $q) => $q->whereNull('said_by'))->select('event_id', 'day', 'user_id', 'guests', 'up_at', 'turn', 'said_by'), $this->wrap('event_id').', '.$this->wrap('day'), $each);
        // A few more of those who come every time, because some of them said no to one of the dates
        $every = $first($this->near('regulars', $dates)->where('waiting', false)->select('event_id', 'since', 'until', 'user_id', 'guests', 'up_at', 'turn'), $this->wrap('event_id'), $each * 3);
        $not = $every->isEmpty() ? [] : $this->near('answers', $dates)->whereIn('user_id', $every->pluck('user_id')->unique()->values()->all())->get(['event_id', 'day', 'user_id'])
            ->mapWithKeys(fn (object $a) => [$a->event_id.'@'.Day::of((string) $a->day).'@'.$a->user_id => true])->all();
        $people = User::query()->whereKey($said->concat($every)->pluck('user_id')->unique()->values()->all())->get(self::WHO)->keyBy('id');
        $out = [];
        foreach ($dates as $o) {
            $key = self::key($o);
            $here = $said->filter(fn (object $a) => $a->event_id.'@'.Day::of((string) $a->day) === $key)
                ->concat($every->filter(fn (object $r) => (int) $r->event_id === $o->event->id && Day::of((string) $r->since) <= $o->day && Day::of((string) $r->until) >= $o->day && ! isset($not[$key.'@'.$r->user_id])))
                ->filter(fn (object $p) => $people->has($p->user_id))->sortBy(fn (object $p) => [(int) $p->user_id !== $reader?->id, ($p->up_at ?? '') <= $recent, ! isset($rank[(int) $p->user_id]), (int) $p->turn])->take($each);
            $out[$key] = $here->map(fn (object $p) => new Person($people->get($p->user_id), (int) $p->guests, $p->up_at, self::by($p) !== null))->values()->all();
        }

        return $out;
    }

    /** How many a host added who haven't said yet whether they come: their places are held, and somebody may be waiting for one. */
    public function unanswered(Occurrence $o): int
    {
        return $this->near('answers', [$o])->where('answer', Answer::Going->value)->whereNotNull('said_by')->count();
    }

    /** Who waits for a place, the first one first. */
    public function line(Occurrence $o): Builder
    {
        return DB::query()->fromSub($this->near('answers', [$o])->select('user_id', 'guests', 'turn', 'said_by')->where('answer', Answer::Going->value)->where('waiting', true)
            ->unionAll($this->near('regulars', [$o])->select('user_id', 'guests', 'turn')->selectRaw('null')->where('waiting', true)->whereNotIn('user_id', $this->near('answers', [$o])->select('user_id'))), 'line')->orderBy('turn');
    }

    /**
     * @param  bool  $asked  may this reader know whom a host added? If not, their place in the line has no name, and nobody's number is wrong
     * @return list<Person>
     */
    public function waiting(Occurrence $o, int $most, ?User $reader, bool $asked): array
    {
        $line = $this->line($o)->limit($most)->get();
        $people = User::query()->whereKey($line->pluck('user_id')->all())->get(self::WHO)->keyBy('id');

        return $line->filter(fn (object $p) => $people->has($p->user_id))->map(fn (object $p) => new Person($people->get($p->user_id), (int) $p->guests, null, self::by($p) !== null, self::by($p) !== null && ! $asked && (int) $p->user_id !== $reader?->id))->values()->all();
    }

    /**
     * One date's people, by what they said. Those who wait stand in their order, all others begin with the ones this reader knows.
     *
     * @return array<string, Collection<int, Place>> by Place::state()
     */
    public function places(Occurrence $o, ?User $reader): array
    {
        $said = $this->near('answers', [$o])->get(['user_id', 'answer', 'guests', 'waiting', 'turn', 'regular', 'up_at', 'said_by']);
        $every = $this->near('regulars', [$o])->get(['user_id', 'guests', 'waiting', 'turn', 'up_at']);
        $people = [];
        foreach ($every->concat($said) as $r) { // what they said about this date counts more, so it comes last
            $people[(int) $r->user_id] = new Place((int) $r->user_id, Answer::from($r->answer ?? 'going'), (int) $r->guests, (bool) $r->waiting, (int) $r->turn, (bool) ($r->regular ?? true), $r->up_at, self::by($r));
        }
        $rank = $this->known->ids($reader);
        $order = fn (Place $p) => $p->isWaiting() ? [$p->turn] : [$p->user !== $reader?->id, ! isset($rank[$p->user]), $p->turn];

        return (new Collection($people))->groupBy(fn (Place $p) => $p->state())->map(fn (Collection $some) => $some->sortBy($order)->values())->all();
    }

    public static function key(Occurrence $o): string
    {
        return $o->event->id.'@'.$o->day;
    }

    /** @param  list<Occurrence>  $dates */
    private function near(string $table, array $dates): Builder
    {
        $q = DB::table('forumwright_calendar_'.$table)->whereIn('event_id', array_values(array_unique(array_map(fn (Occurrence $o) => $o->event->id, $dates))));
        $days = array_map(fn (Occurrence $o) => $o->day, $dates);

        return $table === 'answers' ? $q->whereIn('day', array_values(array_unique(array_map(Day::text(...), $days)))) : $q->where('since', '<=', Day::text(max($days)))->where('until', '>=', Day::text(min($days)));
    }

    /** @param  list<Occurrence>  $dates */
    private function both(array $dates): Builder
    {
        return DB::table('forumwright_calendar_answers as a')
            ->join('forumwright_calendar_regulars as r', fn ($j) => $j->on('r.event_id', '=', 'a.event_id')->on('r.user_id', '=', 'a.user_id')->on('r.since', '<=', 'a.day')->on('r.until', '>=', 'a.day'))
            ->whereIn('a.event_id', array_values(array_unique(array_map(fn (Occurrence $o) => $o->event->id, $dates))))
            ->whereIn('a.day', array_values(array_unique(array_map(fn (Occurrence $o) => Day::text($o->day), $dates))));
    }

    private static function by(object $row): ?int
    {
        return isset($row->said_by) ? (int) $row->said_by : null;
    }

    private function wrap(string $name): string
    {
        return DB::getQueryGrammar()->wrap($name);
    }
}
