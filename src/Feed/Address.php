<?php

namespace Forumwright\Calendar\Feed;

use Forumwright\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The secret address under which a member's own calendar program finds what they see here. A program can't sign in, so whoever has the
 * address reads along: that's why there's one for each purpose, and a new one can be made at any time.
 */
final class Address
{
    /** What they're going to, or everything they may see. */
    public const WHAT = ['mine', 'all'];

    /** Theirs, or a first one. */
    public static function of(User $me, string $what): string
    {
        $kept = DB::table('forumwright_calendar_feeds')->where('user_id', $me->id)->where('what', $what)->value('secret');
        try {
            return self::url($what, $kept === null ? self::renew($me, $what) : Crypt::decryptString($kept));
        } catch (DecryptException) {
            return self::url($what, self::renew($me, $what)); // the site's key was changed: the old one can't be read anymore, not even to show it
        }
    }

    /** From now on the old one leads nowhere. */
    public static function renew(User $me, string $what): string
    {
        $secret = Str::random(40);
        DB::table('forumwright_calendar_feeds')->upsert(
            [['user_id' => $me->id, 'what' => $what, 'secret' => Crypt::encryptString($secret), 'mark' => self::mark($secret), 'made_at' => now(), 'asked_at' => null]],
            ['user_id', 'what'], ['secret', 'mark', 'made_at', 'asked_at'],
        );

        return $secret;
    }

    /** Whose it is, for a program that asks. Once a day that's noted: so the owner knows how many calendars follow along. */
    public static function whose(string $what, string $secret): ?User
    {
        $kept = DB::table('forumwright_calendar_feeds')->where('mark', self::mark($secret))->where('what', $what)->first(['id', 'user_id', 'asked_at']);
        if ($kept !== null && ($kept->asked_at === null || $kept->asked_at < now()->subDay()->toDateTimeString())) {
            DB::table('forumwright_calendar_feeds')->where('id', $kept->id)->update(['asked_at' => now()]);
        }

        return $kept === null ? null : User::query()->find($kept->user_id);
    }

    /** Looked up by this, so nobody who reads the database finds an address in it. */
    private static function mark(string $secret): string
    {
        return hash('sha256', $secret);
    }

    private static function url(string $what, string $secret): string
    {
        return route('calendar.feed', ['what' => $what, 'secret' => $secret]);
    }
}
