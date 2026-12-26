<?php

namespace Forumwright\Calendar\Telling;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Models\User;
use Forumwright\Notifications\Tell;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/** What whoever runs an event hears about it: after the page is sent, so nobody waits for that. */
final class ToHosts
{
    /** What they hear. The words are in Kinds\Hosts, a class that's only there when Forumwright can notify. */
    public const SIGNED = 'signed';

    public const LEFT = 'left';

    public const LISTED = 'listed';

    public const THANKS = 'thanks';

    public const YES = 'yes';

    public const NO = 'no';

    private const KIND = 'forumwright-calendar.hosts';

    public static function tell(Event $event, int $day, string $what, User $by): void
    {
        $about = $event->id.'@'.Day::text($day).':'.$what;
        defer(function () use ($event, $about, $by): void {
            foreach (DB::table('forumwright_calendar_hosts')->where('event_id', $event->id)->pluck('user_id') as $host) {
                app(Tell::class)->member((int) $host, self::KIND, $about, $by); // nobody hears of what they did themselves
            }
        });
    }

    /** What the team said to an event somebody suggested. */
    public static function answer(Event $event, string $what, User $by): void
    {
        $day = $event->times()->first()?->first_on;
        if ($day !== null && $event->user_id !== null && $event->user_id !== $by->id) {
            app(Tell::class)->member($event->user_id, self::KIND, $event->id.'@'.Day::text($day).':'.$what); // the team said it, and not one of them
        }
    }
}
