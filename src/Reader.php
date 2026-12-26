<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Support\Carbon;
use IntlCalendar;

/** Who's looking, by which clock, and what day it is there. One for each page. */
final class Reader
{
    public readonly string $zone;

    /** The zone is the reader's own. Otherwise it's the site's, and the page says so. */
    public readonly bool $own;

    public readonly int $now;

    public readonly int $today;

    /** Minutes since midnight. */
    public readonly int $minute;

    public function __construct(public readonly ?User $user, private readonly Settings $settings)
    {
        $this->zone = app(Zones::class)->of($user);
        $this->own = $user !== null && Zones::known($user->getAttribute('time_zone')) !== null;
        $this->now = Carbon::now()->getTimestamp();
        [$this->today, $this->minute] = Clock::local($this->now, $this->zone);
    }

    /** The site's own clock. */
    public static function site(): string
    {
        return app(Zones::class)->site();
    }

    /** "New York" for America/New_York, in the reader's language. */
    public static function city(string $zone): string
    {
        return Zones::city($zone);
    }

    /** What a browser says about where it is, when that's a zone. */
    public static function fromBrowser(string $said): ?string
    {
        return Zones::fromBrowser($said);
    }

    /** 0 is Sunday. The owner's choice, else what's usual in the reader's language. */
    public function weekStart(): int
    {
        $chosen = $this->settings->get('forumwright-calendar.week_start');
        if (is_numeric($chosen) && $chosen >= 0 && $chosen <= 6) {
            return (int) $chosen;
        }

        return (IntlCalendar::createInstance(null, Words::locale())->getFirstDayOfWeek() ?: IntlCalendar::DOW_MONDAY) - 1;
    }

    /** The first day of the week this day is in. */
    public function week(int $day): int
    {
        return $day - (Day::weekday($day) - $this->weekStart() + 7) % 7;
    }
}
