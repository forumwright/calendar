<?php

namespace Forumwright\Calendar\Pages;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Cards;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Road;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\Making\Sentence;
use Forumwright\Calendar\Making\Waiting;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Sources\Sources;
use Forumwright\Calendar\Words;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Month, week, day, list and year. */
final class CalendarController
{
    /** Rows in a list. A day isn't cut in two, so it can be a few more. */
    private const ROWS = 60;

    /** Of one day beside or below a view. The day itself shows all. */
    private const BESIDE = 40;

    public function __construct(
        private readonly Calendar $calendar,
        private readonly Seen $seen,
        private readonly Reader $reader,
        private readonly Words $words,
        private readonly Categories $categories,
        private readonly Art $art,
        private readonly May $may,
        private readonly Sentence $sentence,
        private readonly Crowd $crowd,
        private readonly Cards $cards,
        private readonly Sources $sources,
    ) {}

    /** The calendar itself opens where somebody was last. */
    public function index(Request $request): View|RedirectResponse|Response
    {
        $view = $request->session()->get('calendar.view');

        return $this->show($request, in_array($view, Spot::VIEWS, true) ? $view : 'month');
    }

    public function show(Request $request, string $view, ?string $on = null): View|RedirectResponse|Response
    {
        if (! $this->seen->open($this->reader->user)) {
            return $this->reader->user === null ? redirect()->guest(route('login')) : abort(404);
        }
        $spot = $this->spot($request, $view, $on);
        $road = Road::of($this->reader, $this->seen->events($this->reader->user), $this->sources->any());
        if (! $road->leads($spot)) {
            return $this->beyond($road, $spot);
        }
        $request->session()->put('calendar.view', $view);

        $data = ['spot' => $spot, 'road' => $road, 'part' => $request->boolean('part')] + match ($view) {
            'month' => $this->month($spot),
            'year' => $this->year($spot),
            'list' => $this->list($spot),
            default => $this->days($spot),
        } + $this->head() + $this->shared();
        $data += $this->people($data);
        // Nothing here and nothing ahead: has there ever been anything?
        $data['canAdd'] = $this->may->addAnywhere($this->reader->user);
        // One sentence only where it can read the language, and for whoever may add for everybody. Others get the form.
        $data['quick'] = $data['canAdd'] && $this->may->add($this->reader->user) && $this->sentence->speaks(app()->getLocale());
        // Do they hear about new events? null: a guest
        $data['hears'] = $this->reader->user === null ? null : (bool) DB::table('forumwright_calendar_members')->where('user_id', $this->reader->user->id)->value('new_events');
        $data['bringsIn'] = $this->may->setsUp($this->reader->user) && $this->reader->user?->can('admin.access') === true;
        $looks = $this->may->manages($this->reader->user);
        $data['waiting'] = $looks ? Waiting::all()->limit(100)->get(['id', 'title']) : new Collection;
        $data['changed'] = $looks ? Waiting::changed()->limit(100)->get(['id', 'title']) : new Collection;
        $data['empty'] = $data['bare'] && $data['now'] === null && $data['next'] === null && $spot->off === [] && $spot->search === '' && $spot->only === '' && ! $this->seen->events($this->reader->user)->exists();

        return view($data['part'] ? 'calendar::body' : 'calendar::page', $data);
    }

    /** Not found, for a person who followed a link into a far week: why, and the way back. Before anything on a page is asked for. */
    private function beyond(Road $road, Spot $spot): Response
    {
        ['from' => $from, 'to' => $to] = $road->ends();
        $early = $spot->day < $from;
        redirect()->setIntendedUrl($spot->url()); // a member who signs in from here has no such end

        return response()->view('calendar::beyond', ['early' => $early, 'month' => $this->words->day($early ? $from : $to, 'MMMMy')], 404);
    }

    /** Everything on one day, for "+5 more". */
    public function all(Request $request, string $on): Response
    {
        abort_unless($this->seen->open($this->reader->user), 404);
        $spot = $this->spot($request, 'day', $on);
        $dates = $this->byDay($this->dates($spot, $spot->day, $spot->day))[$spot->day] ?? [];

        return $this->fragment('calendar::all', ['spot' => $spot, 'dates' => $dates, 'said' => $this->crowd->said($dates, $this->reader->user)]);
    }

    /** One event, shortly. */
    public function short(Request $request, int $event, string $day): Response
    {
        $event = Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail($event);
        abort_unless($this->seen->may($event, $this->reader->user), 404);
        $o = $this->calendar->date($event, Spot::read($day) ?? abort(404), $this->reader->zone) ?? abort(404);

        return $this->fragment('calendar::short', ['o' => $o, 'runs' => $this->seen->runs($event, $this->reader->user), 'card' => $this->cards->of($o, $this->reader->user)]);
    }

    /** @param  array<string, mixed>  $data */
    private function fragment(string $view, array $data): Response
    {
        return response()->view($view, $data + $this->shared())->header('X-Robots-Tag', 'noindex');
    }

    private function spot(Request $request, string $view, ?string $on): Spot
    {
        $day = $on === null ? $this->reader->today : (Spot::read($on) ?? abort(404));
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? $value : '';
        $off = array_values(array_unique(array_filter(array_map(intval(...), explode('.', $text('off'))), fn (int $id) => $this->categories->shown()->has($id))));

        return new Spot($view, $day, Spot::read($text('day')), $this->reader->user !== null && in_array($text('only'), ['mine', 'groups'], true) ? $text('only') : '', $off, $view === 'list' ? mb_substr(trim($text('q')), 0, 80) : '');
    }

    /** @return Builder<Event> */
    private function events(Spot $spot): Builder
    {
        $like = '%'.addcslashes($spot->search, '%_\\').'%';

        return $this->seen->events($this->reader->user, $spot->only === 'mine')
            ->when($spot->only === 'groups', fn (Builder $q) => $q->whereNotNull('group_id'))
            ->when($spot->only === 'mine' && $this->reader->user !== null, fn (Builder $q) => $q->whereIn('id', $this->crowd->plans($this->reader->user)))
            ->when($spot->off !== [], fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('category_id')->orWhereNotIn('category_id', $spot->off)))
            ->when($spot->search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereLike('title', $like)->orWhereLike('line', $like)
                // An address that's only for people who are going isn't found either: a search that finds it has said where it is.
                ->orWhereHas('times', fn ($q) => $q->where(fn ($q) => $q->whereLike('title', $like)->orWhereLike('area', $like)
                    ->orWhere(fn ($q) => $q->whereLike('place', $like)->where(fn ($q) => $q->whereNull('place_hidden')->orWhere('place_hidden', false)))))));
    }

    /** @return list<Occurrence> */
    private function dates(Spot $spot, int $from, int $to): array
    {
        $dates = $this->calendar->between($this->events($spot), $from, $to, $this->reader->zone);
        if ($spot->only === 'mine') {
            $said = $this->crowd->said($dates, $this->reader->user);
            $dates = array_values(array_filter($dates, fn (Occurrence $o) => in_array(($said[Crowd::key($o)] ?? null)?->says(), ['going', 'waiting'], true)));
        }
        $others = $this->others($spot, $from, $to);

        return $others === [] ? $dates : Calendar::sorted([...$dates, ...$others]);
    }

    /** @return list<Occurrence> what other extensions have on these days */
    private function others(Spot $spot, int $from, int $to): array
    {
        return $spot->only === 'groups' ? [] : $this->sources->between($from, $to, $this->reader, $spot->off, $spot->only === 'mine', $spot->search);
    }

    /** @return array{array<int, int>, array<string, int>} */
    private function perDay(Spot $spot, int $from, int $to): array
    {
        // One person's plans are few enough to look at one by one, and so is what others have
        $mine = $spot->only === 'mine';
        [$days, $months] = $mine ? [[], []] : $this->calendar->perDay($this->events($spot), $from, $to, $this->reader->zone);
        foreach ($mine ? $this->dates($spot, $from, $to) : $this->others($spot, $from, $to) as $o) {
            $seen = [];
            for ($day = max($from, $o->first); $day <= min($to, $o->shownUntil()) && ! $o->isCanceled(); $day++) {
                $days[$day] = ($days[$day] ?? 0) + 1;
                $seen[substr(Day::text($day), 0, 7)] = true;
            }
            foreach (array_keys($seen) as $month) {
                $months[$month] = ($months[$month] ?? 0) + 1;
            }
        }

        return [$days, $months];
    }

    /**
     * What the reader said about the dates on this page, and in the list how many come, and who.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function people(array $data): array
    {
        $head = array_values(array_filter([$data['now'], $data['next']]));
        $rows = array_merge($data['onNow'] ?? [], ...array_values($data['days'] ?? []));

        return $this->cards->around($rows, $this->reader->user, [...$head, ...($data['dates'] ?? $rows)], array_filter([$data['now']]));
    }

    /** @return array<string, mixed> */
    private function month(Spot $spot): array
    {
        [$year, $month] = Day::parts($spot->day);
        $one = Day::make($year, $month, 1);
        $last = $one + Day::inMonth($year, $month) - 1;
        $first = $this->reader->week($one);
        $weeks = intdiv($last - $first, 7) + 1;
        $dates = $this->dates($spot, $first, $first + $weeks * 7 - 1);
        $picked = $spot->picked !== null && $spot->picked >= $first && $spot->picked < $first + $weeks * 7 ? $spot->picked : ($this->reader->today >= $one && $this->reader->today <= $last ? $this->reader->today : $one);

        return ['label' => $this->words->day($one, 'MMMMy'), 'first' => $first, 'weeks' => $weeks, 'one' => $one, 'last' => $last, 'dates' => $dates, 'bare' => $dates === []] + $this->picked($dates, $picked);
    }

    /** @return array<string, mixed> a week or a day */
    private function days(Spot $spot): array
    {
        $week = $this->reader->week($spot->day);
        // The days above a phone's timetable have dots, so a day asks for its whole week. The small month beside it asks once more.
        $dates = $this->dates($spot, $week, $week + 6);
        // A phone has room for three of the seven days. A week's address is that of its first day, so without a chosen one it opens on today, when that's in it
        $within = fn (?int $day): bool => $day !== null && $day >= $week && $day < $week + 7;
        $picked = match (true) {
            $spot->view === 'week' && $within($spot->picked) => (int) $spot->picked,
            $spot->view === 'week' && $spot->day === $week && $within($this->reader->today) => $this->reader->today,
            default => $spot->day,
        };
        $more = [];
        if ($spot->view === 'day') {
            [$year, $month] = Day::parts($spot->day);
            $one = Day::make($year, $month, 1);
            $more = ['small' => $this->words->short($spot->day), 'one' => $one, 'heat' => $this->perDay($spot, $one, $one + Day::inMonth($year, $month) - 1)[0]];
        }

        return $more + ['label' => $spot->view === 'day' ? $this->words->long($spot->day) : $this->words->days($week, $week + 6), 'week' => $week, 'dates' => $dates, 'bare' => $dates === []] + $this->picked($dates, $picked);
    }

    /** @return array<string, mixed> */
    private function year(Spot $spot): array
    {
        [$year] = Day::parts($spot->day);
        [$heat, $months] = $this->perDay($spot, Day::make($year, 1, 1), Day::make($year, 12, 31));

        return ['label' => (string) $year, 'year' => $year, 'heat' => $heat, 'months' => $months, 'bare' => $heat === []];
    }

    /** @return array<string, mixed> */
    private function list(Spot $spot): array
    {
        $from = $spot->day;
        $dates = $this->dates($spot, $from, $from + Spot::LISTED - 1);
        $now = array_values(array_filter($dates, fn (Occurrence $o) => $o->isOn($this->reader->now)));
        $days = [];
        foreach ($dates as $o) {
            // One that only runs past midnight into the first day stands on the page before
            if (! in_array($o, $now, true) && $o->shownUntil() >= $from && $o->end > ($from >= $this->reader->today ? $this->reader->now : 0)) {
                $days[max($o->first, $from)][] = $o;
            }
        }
        ksort($days);
        $rows = 0;
        $further = $spot->step(1);
        foreach (array_keys($days) as $day) {
            if ($rows >= self::ROWS) {
                $further = $spot->to('list', $day)->search($spot->search);
                $days = array_filter($days, fn (int $d) => $d < $day, ARRAY_FILTER_USE_KEY);
                break;
            }
            $rows += count($days[$day]);
        }

        return ['label' => $from === $this->reader->today ? __('calendar::messages.coming_up') : $this->words->days($from, ($further->day ?? $from + Spot::LISTED) - 1), 'onNow' => $now, 'days' => $days, 'further' => $further, 'bare' => $dates === []];
    }

    /**
     * @param  list<Occurrence>  $dates
     * @return array<string, mixed>
     */
    private function picked(array $dates, int $day): array
    {
        $byDay = $this->byDay($dates);
        $on = $byDay[$day] ?? [];

        return ['byDay' => $byDay, 'picked' => $day, 'onPicked' => array_slice($on, 0, self::BESIDE), 'left' => max(0, count($on) - self::BESIDE)];
    }

    /**
     * @param  list<Occurrence>  $dates
     * @return array<int, list<Occurrence>>
     */
    private function byDay(array $dates): array
    {
        $days = [];
        foreach ($dates as $o) {
            for ($day = $o->first; $day <= $o->shownUntil(); $day++) {
                $days[$day][] = $o;
            }
        }

        return $days;
    }

    /**
     * What's on right now, and what comes next: always on top, whatever is shown below. For whoever has plans, it's the next one of theirs.
     *
     * @return array{now: Occurrence|null, next: Occurrence|null, forYou: bool}
     */
    private function head(): array
    {
        $at = date('Y-m-d H:i:s', $this->reader->now);
        $all = fn () => $this->seen->events($this->reader->user)->where('next_until', '>', $at);
        // More than the first one ahead: a whole day begins there as soon as it does anywhere on Earth, up to 26 hours before it does here
        $found = $all()->where('next_at', '<=', $at)->orderByDesc('next_at')->limit(12)->get()->concat($all()->where('next_at', '>', $at)->orderBy('next_at')->limit(12)->get());
        $plans = $this->reader->user === null ? [] : $all()->whereIn('id', $this->crowd->plans($this->reader->user))->orderBy('next_at')->limit(40)->get()->all();
        $now = $next = $yours = null;
        $theirs = [];
        foreach ($found->concat($plans)->unique('id')->pipe(fn ($e) => Event::query()->getModel()->newCollection($e->all())->load(['times', 'dates'])) as $event) {
            foreach ($this->calendar->coming($event, $this->reader->now, 8, $this->reader->zone) as $o) {
                if ($o->isOn($this->reader->now)) {
                    $now = $now === null || $o->start > $now->start ? $o : $now;
                } elseif (! $o->isCanceled() && $o->start > $this->reader->now) {
                    $next = $next === null || $o->start < $next->start ? $o : $next;
                    $theirs[] = $o;
                }
            }
        }
        foreach ($this->sources->between($this->reader->today - 1, $this->reader->today + 14, $this->reader) as $o) {
            if ($o->isOn($this->reader->now)) {
                $now = $now === null || $o->start > $now->start ? $o : $now;
            } elseif (! $o->isCanceled() && $o->start > $this->reader->now) {
                $next = $next === null || $o->start < $next->start ? $o : $next;
                $yours = $o->event->yours && ($yours === null || $o->start < $yours->start) ? $o : $yours;
            }
        }
        $said = $plans === [] ? [] : $this->crowd->said($theirs, $this->reader->user);
        foreach ($theirs as $o) {
            if (($said[Crowd::key($o)] ?? null)?->comes() && ($yours === null || $o->start < $yours->start)) {
                $yours = $o;
            }
        }

        return ['now' => $now, 'next' => $yours ?? $next, 'forYou' => $yours !== null];
    }

    /** @return array<string, mixed> */
    private function shared(): array
    {
        return ['reader' => $this->reader, 'words' => $this->words, 'categories' => $this->categories, 'art' => $this->art, 'groups' => $this->seen->groups($this->reader->user)];
    }
}
