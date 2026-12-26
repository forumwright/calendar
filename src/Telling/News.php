<?php

namespace Forumwright\Calendar\Telling;

use Forumwright\Calendar\Dates\Day;
use Illuminate\Support\Facades\DB;

/**
 * What people have to hear about an event. It's written down in the same step as the change itself, so nothing is lost when a server
 * stops in between, and Telling tells it afterward: a minute later, so a slip that's put right at once never reaches anybody.
 */
final class News
{
    /** Dates that are at another time, or somewhere else */
    public const MOVED = 'moved';

    public const PLACE = 'place';

    public const CANCELED = 'canceled';

    public const BACK = 'back';

    /** There's no such date anymore. Whoever had signed up for it stands beside it, because their answer is gone, too */
    public const GONE = 'gone';

    /** They moved up from the waiting list, a host added them, or took them off */
    public const UP = 'up';

    public const ASKED = 'asked';

    public const OFF = 'off';

    /** A host wrote to everybody who's going */
    public const WROTE = 'wrote';

    /** There's a new event */
    public const FRESH = 'new';

    /**
     * @param  int  $from  the first date it's about, and the last one
     * @param  int|null  $by  who did it, and needs no telling
     * @param  list<int>  $people  only these; none: whoever has signed up for one of the dates by then
     */
    public static function note(int $event, string $what, int $from, int $to, ?int $by = null, array $people = [], ?string $text = null): void
    {
        if ($to < intdiv(now()->getTimestamp(), 86400) - 1) {
            return; // what has been is nobody's news
        }
        $table = fn () => DB::table('forumwright_calendar_news');
        $same = fn () => $table()->where('event_id', $event)->where('upto', 0)->where('day', Day::text($from))->where('last_day', Day::text($to));
        // What isn't out yet and isn't so anymore doesn't go out: canceled and back within a minute is nothing at all
        if ($what === self::BACK && $same()->where('what', self::CANCELED)->delete() > 0) {
            return;
        }
        if ($what === self::CANCELED) {
            $same()->whereIn('what', [self::MOVED, self::PLACE, self::BACK])->delete();
        }
        $row = in_array($what, [self::WROTE, self::GONE], true) ? null : $same()->where('what', $what)->value('id');
        if ($row === null) {
            $row = $table()->insertGetId(['event_id' => $event, 'what' => $what, 'day' => Day::text($from), 'last_day' => Day::text($to), 'by_id' => $by, 'text' => $text, 'at' => now()]);
        } elseif ($people === []) {
            $table()->where('id', $row)->update(['at' => now(), 'by_id' => $by]);
        }
        foreach (array_chunk($people, 500) as $some) {
            DB::table('forumwright_calendar_news_people')->insertOrIgnore(array_map(fn (int $id): array => ['news_id' => $row, 'user_id' => $id], $some));
        }
    }

    /** It isn't so anymore, and if nobody has heard of it yet, nobody does. */
    public static function forget(int $event, string $what, int $day, int $user): void
    {
        DB::table('forumwright_calendar_news_people')->where('user_id', $user)
            ->whereIn('news_id', DB::table('forumwright_calendar_news')->select('id')->where('event_id', $event)->where('what', $what)->where('day', Day::text($day))->where('upto', 0))->delete();
    }
}
