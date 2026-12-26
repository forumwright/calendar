<?php

namespace Forumwright\Calendar\Going;

use Forumwright\Calendar\Dates\Day;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Answers are kept by a date's name. When the dates change, the answers go along: whoever signed up stays signed up. */
final class Moving
{
    /** @return list<int> the days from here on that somebody said something about */
    public static function days(int $event, int $from): array
    {
        $said = self::rows('answers', $event)->select('day')->where('day', '>=', Day::text($from));
        $since = self::rows('regulars', $event)->select('since as day')->where('since', '>=', Day::text($from));

        return $said->union($since)->pluck('day')->map(fn (string $d) => Day::of($d))->unique()->sort()->values()->all();
    }

    /**
     * @param  array<int, int|null>  $goes  the old day => the new one, or null when there's none anymore
     * @param  int  $moved  by how many days the date that somebody changed was moved
     * @return list<int> who had signed up for dates that are gone
     */
    public static function follow(int $event, array $goes, int $from, int $moved): array
    {
        $gone = array_map(Day::text(...), array_keys($goes, null, true));
        $lost = $gone === [] ? [] : self::rows('answers', $event)->whereIn('day', $gone)->where('answer', Answer::Going->value)->distinct()->orderBy('user_id')->pluck('user_id')->map(intval(...))->all();
        if ($gone !== []) {
            self::rows('answers', $event)->whereIn('day', $gone)->delete();
        }
        self::rename('answers', 'day', $event, array_filter($goes, fn (?int $to) => $to !== null));

        // Those who come every time begin and end on days, too. A day that isn't a date anymore moves by as much as the others did.
        $since = [];
        foreach (self::rows('regulars', $event)->where('since', '>=', Day::text($from))->distinct()->pluck('since') as $day) {
            $since[Day::of($day)] = $goes[Day::of($day)] ?? Day::of($day) + $moved;
        }
        self::rename('regulars', 'since', $event, $since);
        if ($moved !== 0) {
            foreach (self::rows('regulars', $event)->where('until', '>=', Day::text($from))->where('until', '<', Day::text(Day::FOREVER))->get(['id', 'until']) as $row) {
                self::rows('regulars', $event)->where('id', $row->id)->update(['until' => Day::text(Day::of($row->until) + $moved)]);
            }
        }

        return $lost;
    }

    /**
     * Those of them who don't come to any other date from here on either.
     *
     * @param  list<int>  $people
     * @return list<int>
     */
    public static function nowhere(int $event, array $people, int $from): array
    {
        $still = $people === [] ? [] : self::rows('answers', $event)->where('day', '>=', Day::text($from))->where('answer', Answer::Going->value)->whereIn('user_id', $people)->select('user_id')
            ->union(self::rows('regulars', $event)->where('until', '>=', Day::text($from))->whereIn('user_id', $people)->select('user_id'))->pluck('user_id')->map(intval(...))->all();

        return array_values(array_diff($people, $still));
    }

    /**
     * No two can meet: a date that's still there keeps its name, and nothing moves to where one was.
     *
     * @param  array<int, int>  $goes
     */
    private static function rename(string $table, string $column, int $event, array $goes): void
    {
        foreach ($goes as $day => $to) {
            if ($to !== $day) {
                self::rows($table, $event)->where($column, Day::text($day))->update([$column => Day::text($to)]);
            }
        }
    }

    private static function rows(string $table, int $event): Builder
    {
        return DB::table('forumwright_calendar_'.$table)->where('event_id', $event);
    }
}
