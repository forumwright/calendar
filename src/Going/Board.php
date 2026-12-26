<?php

namespace Forumwright\Calendar\Going;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who comes to an event, from a day on: the line of those who come every time, and a line of its own for each date where that's
 * different. All other dates are as the first one, however many there are.
 *
 * It's read, changed and kept while the event is locked, see Signing.
 */
final class Board
{
    /** @var array<int, Line> by day */
    public array $dates = [];

    /**
     * @param  Line  $every  those who come every time
     * @param  Collection<int, \stdClass>  $regulars  their rows, also those that have ended since
     * @param  Collection<string, \stdClass>  $answers  by "day@member"
     * @param  int  $next  the first date that hasn't begun: what has been stays as it was
     */
    private function __construct(private readonly int $event, public readonly Line $every, private Collection $regulars, private readonly Collection $answers, public readonly int $next) {}

    /**
     * @param  int|null  $only  one member's rows are enough where there's no limit: nobody's answer changes another's place
     */
    public static function of(Event $event, int $from, int $next, ?int $only = null): self
    {
        $rows = fn (string $table) => DB::table('forumwright_calendar_'.$table)->where('event_id', $event->id)->when($only !== null, fn ($q) => $q->where('user_id', $only));
        $regulars = $rows('regulars')->where('until', '>=', Day::text(min($from, $next)))->orderBy('since')->get()->each(function (object $r): void {
            [$r->since, $r->until] = [Day::of(substr((string) $r->since, 0, 10)), Day::of(substr((string) $r->until, 0, 10))];
        });
        $answers = $rows('answers')->where('day', '>=', Day::text(min($from, $next)))->get()->each(function (object $a): void {
            $a->day = Day::of(substr((string) $a->day, 0, 10));
        })->keyBy(fn (object $a) => $a->day.'@'.$a->user_id);

        $every = [];
        foreach ($regulars as $r) {
            if ($r->until === Day::FOREVER) {
                $every[(int) $r->user_id] = self::place($r, true);
            }
        }
        $board = new self($event->id, new Line($event->places, $every), $regulars, $answers, $next);
        foreach ($answers->pluck('day')->unique()->sort() as $day) {
            $board->on((int) $day);
        }

        return $board;
    }

    /** The line of one date. Asked for, it's one of its own. */
    public function on(int $day): Line
    {
        if (isset($this->dates[$day])) {
            return $this->dates[$day];
        }
        $people = $this->usual($day);
        foreach ($this->answers as $a) {
            if ($a->day === $day) {
                $people[(int) $a->user_id] = self::place($a, (bool) $a->regular);
            }
        }

        return $this->dates[$day] = new Line($this->every->places, $people);
    }

    /** @return list<int> the dates with a line of their own that haven't begun */
    public function ahead(): array
    {
        return array_values(array_filter(array_keys($this->dates), fn (int $day) => $day >= $this->next));
    }

    /** Whoever waits moves up where there's room now, on every date that hasn't begun. */
    public function settle(string $now): void
    {
        $this->every->settle($now);
        foreach ($this->ahead() as $day) {
            $this->dates[$day]->settle($now);
        }
    }

    /**
     * Who has moved up just now, and to which date. Whoever comes every time: to the next one.
     *
     * @return array<int, int> member => day
     */
    public function movedUp(string $now): array
    {
        $up = [];
        foreach ([[$this->next, $this->every], ...array_map(null, array_keys($this->dates), $this->dates)] as [$day, $line]) {
            foreach ($day === Day::FOREVER ? [] : $line->people as $user => $place) {
                if ($place->upAt === $now && $place->isIn()) {
                    $up[$user] = min($day, $up[$user] ?? $day);
                }
            }
        }

        return $up;
    }

    /**
     * Writes down what's different now.
     *
     * @param  int  $since  from which date on somebody comes who said "every time" just now
     */
    public function keep(string $now, int $since): void
    {
        $this->keepRegulars($now, $since);
        foreach ($this->dates as $day => $line) {
            $usual = $this->usual($day);
            $gone = $new = [];
            foreach ($this->answers as $a) {
                if ($a->day === $day && ! isset($line->people[(int) $a->user_id])) {
                    $gone[] = $a->id;
                }
            }
            foreach ($line->people as $user => $place) {
                $was = $this->answers->get($day.'@'.$user);
                $before = $was === null ? ($usual[$user] ?? null) : self::place($was, (bool) $was->regular);
                if ($before === null || ! $place->sameAs($before) || $place->regular !== $before->regular) {
                    $new[] = ['event_id' => $this->event, 'day' => Day::text($day), 'user_id' => $user, 'answer' => $place->answer->value, 'regular' => $place->regular, 'said_by' => $place->by,
                        'at' => $before !== null && $was !== null && [$before->answer, $before->by] === [$place->answer, $place->by] ? $was->at : $now] + self::row($place);
                }
            }
            if ($gone !== []) {
                DB::table('forumwright_calendar_answers')->whereIn('id', $gone)->delete();
            }
            foreach (array_chunk($new, 200) as $some) {
                DB::table('forumwright_calendar_answers')->upsert($some, ['event_id', 'day', 'user_id'], ['answer', 'regular', 'said_by', 'guests', 'waiting', 'turn', 'up_at', 'at']);
            }
        }
    }

    private function keepRegulars(string $now, int $since): void
    {
        $table = fn () => DB::table('forumwright_calendar_regulars');
        $new = [];
        foreach ($this->regulars as $i => $r) {
            if ($r->until !== Day::FOREVER) {
                continue;
            }
            $place = $this->every->people[(int) $r->user_id] ?? null;
            if ($place !== null && $place->sameAs(self::place($r, true))) {
                continue;
            }
            if ($r->since < $this->next) { // it has been so until now
                $table()->where('id', $r->id)->update(['until' => Day::text($this->next - 1)]);
                $r->until = $this->next - 1;
                $from = $this->next;
            } else {
                $table()->where('id', $r->id)->delete();
                $this->regulars->forget($i);
                $from = $r->since;
            }
            if ($place !== null) {
                $new[] = [$place, $from, $r->at];
            }
        }
        $there = $this->regulars->filter(fn (object $r) => $r->until === Day::FOREVER)->pluck('user_id')->map(intval(...))->concat(array_map(fn (array $n) => $n[0]->user, $new))->flip();
        foreach ($this->every->people as $user => $place) {
            if (! $there->has($user)) {
                $new[] = [$place, $since, $now];
            }
        }
        foreach ($new as [$place, $from, $at]) {
            $row = ['event_id' => $this->event, 'user_id' => $place->user, 'since' => Day::text($from), 'until' => Day::text(Day::FOREVER), 'at' => $at] + self::row($place);
            $table()->insert($row);
            $this->regulars->push((object) (['since' => $from, 'until' => Day::FOREVER] + $row));
        }
    }

    /** @return array<int, Place> whoever comes every time, on this day */
    private function usual(int $day): array
    {
        $people = [];
        foreach ($this->regulars as $r) {
            if ($r->since <= $day && $r->until >= $day) {
                $people[(int) $r->user_id] = self::place($r, true);
            }
        }

        return $people;
    }

    private static function place(object $row, bool $regular): Place
    {
        return new Place((int) $row->user_id, Answer::from($row->answer ?? 'going'), (int) $row->guests, (bool) $row->waiting, (int) $row->turn, $regular, $row->up_at, isset($row->said_by) ? (int) $row->said_by : null);
    }

    /** @return array<string, mixed> */
    private static function row(Place $place): array
    {
        return ['guests' => $place->guests, 'waiting' => $place->waiting, 'turn' => $place->turn, 'up_at' => $place->upAt];
    }
}
