<?php

namespace Forumwright\Calendar\Telling;

use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * How long before an event somebody is reminded of it: a day and an hour, until they choose. For one event they can choose something
 * else on its page.
 */
final class Reminders
{
    /** A week, a day, three hours, an hour, ten minutes. */
    public const LEADS = [10080, 1440, 180, 60, 10];

    public const USUAL = [1440, 60];

    /** @return list<int> for all events */
    public static function of(User $user): array
    {
        return self::read(DB::table('forumwright_calendar_members')->where('user_id', $user->id)->value('remind'));
    }

    /** @return list<int>|null for this one, or null when it's as for all */
    public static function only(int $event, User $user): ?array
    {
        $own = DB::table('forumwright_calendar_reminds')->where('event_id', $event)->where('user_id', $user->id)->value('remind');

        return $own === null ? null : self::read($own);
    }

    /** @param  array<mixed>  $leads */
    public static function choose(User $user, array $leads): void
    {
        DB::table('forumwright_calendar_members')->upsert([['user_id' => $user->id, 'remind' => self::write($leads)]], ['user_id'], ['remind']);
    }

    /** @param  array<mixed>|null  $leads  null: as for all others again */
    public static function chooseOnly(int $event, User $user, ?array $leads): void
    {
        if ($leads === null || self::write($leads) === self::write(self::of($user))) {
            DB::table('forumwright_calendar_reminds')->where('event_id', $event)->where('user_id', $user->id)->delete();
        } else {
            DB::table('forumwright_calendar_reminds')->upsert([['event_id' => $event, 'user_id' => $user->id, 'remind' => self::write($leads)]], ['event_id', 'user_id'], ['remind']);
        }
    }

    /** @return list<int> */
    public static function read(?string $kept): array
    {
        return $kept === null ? self::USUAL : array_values(array_intersect(self::LEADS, array_map(intval(...), explode(',', $kept))));
    }

    /** @param  array<mixed>  $leads */
    private static function write(array $leads): string
    {
        return implode(',', array_intersect(self::LEADS, array_map(fn (mixed $l): int => is_numeric($l) ? (int) $l : 0, $leads)));
    }
}
