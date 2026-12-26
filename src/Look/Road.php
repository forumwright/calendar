<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\OneDate;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Time;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * How far the calendar goes for a visitor: the months from the first event they may see to the last one. There's always a next week, and some
 * crawlers follow it whatever the link and robots.txt say. Outside of it nothing is a link, and an address answers "not found".
 * Members have no such end: whoever plans has to get ahead.
 */
final readonly class Road
{
    /** One that repeats goes on forever. That many days of it are enough to look at. */
    private const AHEAD = 366;

    /** A single event can be further away. One in 2150 is a typing mistake, and not a road. */
    private const FAR = 5 * 366;

    private function __construct(private Reader $reader, private int $from, private int $to) {}

    /**
     * @param  Builder<Event>  $events  what this reader may see
     * @param  bool  $others  other extensions give dates too, and can't say from when to when
     */
    public static function of(Reader $reader, Builder $events, bool $others = false): self
    {
        if ($reader->user !== null) {
            return new self($reader, Day::make(Spot::FIRST, 1, 1), Day::make(Spot::LAST, 12, 31));
        }
        $of = fn (string $model): Builder => $model::query()->whereIn('event_id', $events->clone()->select('id'));
        $times = $of(Time::class)->toBase()->selectRaw('min(first_on) as a, max(over_on) as b, max(case when unit is null then over_on end) as c')->first();
        $moved = $of(OneDate::class)->toBase()->selectRaw('min(moved_on) as a, max(moved_over_on) as c')->first();
        $day = fn (mixed $on): ?int => is_string($on) ? Day::of(substr($on, 0, 10)) : null;
        $today = $reader->today;
        $from = min(array_filter([$today, $day($times?->a), $day($moved?->a), $others ? $today - self::AHEAD : null], is_int(...)));
        $to = max(min($today + self::FAR, max($today, $day($times?->c), $day($moved?->c))), min($today + self::AHEAD, $others ? Day::FOREVER : ($day($times?->b) ?? $today)));
        // A day less and a day more: where the event is it can be another one than here
        [$year, $month] = Day::parts($from - 1);

        return new self($reader, Day::make($year, $month, 1), self::monthsEnd($to + 1));
    }

    /** How far one that repeats without an end goes, whatever else there is. */
    public static function ahead(Reader $reader): int
    {
        return $reader->user !== null ? Day::FOREVER : self::monthsEnd($reader->today + self::AHEAD + 1);
    }

    private static function monthsEnd(int $day): int
    {
        [$year, $month] = Day::parts($day);

        return Day::make($year, $month, Day::inMonth($year, $month));
    }

    /** @return array{from: int, to: int} */
    public function ends(): array
    {
        return ['from' => $this->from, 'to' => $this->to];
    }

    /** Is any of these days on it? */
    public function has(int $first, int $last): bool
    {
        return $last >= $this->from && $first <= $this->to;
    }

    public function leads(Spot $spot): bool
    {
        [$year, $month] = Day::parts($day = $spot->day);

        return $this->has(...match ($spot->view) {
            'year' => [Day::make($year, 1, 1), Day::make($year, 12, 31)],
            'month' => [Day::make($year, $month, 1), Day::make($year, $month, Day::inMonth($year, $month))],
            'week' => [$this->reader->week($day), $this->reader->week($day) + 6],
            'list' => [$day, $day + Spot::LISTED - 1],
            default => [$day, $day],
        });
    }

    /** What makes a link of an <a>, or nothing. A week has one address, whichever of its days it's asked for with. */
    public function link(?Spot $spot): HtmlString
    {
        return new HtmlString($spot === null || ! $this->leads($spot) ? '' : self::href(($spot->view === 'week' ? $spot->to('week', $this->reader->week($spot->day)) : $spot)->url()));
    }

    public static function href(string $url): string
    {
        return 'href="'.e($url).'" rel="nofollow"';
    }
}
