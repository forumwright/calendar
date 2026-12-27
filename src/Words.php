<?php

namespace Forumwright\Calendar;

use Closure;
use Forumwright\Calendar\Dates\By;
use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\Rule;
use Forumwright\Calendar\Dates\Unit;
use Forumwright\Calendar\Going\Person;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use Locale;
use NumberFormatter;
use ResourceBundle;

/**
 * Days and times as people say them, in the reader's language. Order, names and numerals come from the language itself (ICU), so
 * a translation has only the few words between them.
 */
final class Words
{
    /** @var array<string, IntlDateFormatter> */
    private array $formats = [];

    private readonly string $locale;

    private ?NumberFormatter $numbers = null;

    public function __construct(private readonly Reader $reader)
    {
        $this->locale = self::locale();
    }

    /** The site's language as PHP knows it. An owner's folder can have a name of its own, and PHP refuses those: then it's English dates. */
    public static function locale(): string
    {
        $own = app()->getLocale();

        return in_array(Locale::getPrimaryLanguage($own), ResourceBundle::getLocales(''), true) ? $own : 'en';
    }

    /** @param  string  $parts  what it should have, as in ICU skeletons: "EEEEMMMMd" is Tuesday, March 16 */
    public function day(int $day, string $parts): string
    {
        return (string) $this->format($parts)->format($day * 86400);
    }

    public function long(int $day): string
    {
        return $this->day($day, 'EEEEMMMMd');
    }

    public function short(int $day): string
    {
        return $this->day($day, 'EEEMMMd');
    }

    public function number(int $n): string
    {
        return (string) ($this->numbers ??= new NumberFormatter($this->locale, NumberFormatter::DECIMAL))->format($n);
    }

    /** The long one, with the year when it isn't this one. */
    public function dated(int $day): string
    {
        return substr(Day::text($day), 0, 4) === substr(Day::text($this->reader->today), 0, 4) ? $this->long($day) : $this->day($day, 'yEEEEMMMMd');
    }

    /** "7 PM", "7:30 PM", "19:00". */
    public function clock(int $minute): string
    {
        $said = (string) $this->format('jmm')->format((($minute % 1440) + 1440) % 1440 * 60);

        return (string) preg_replace(['/\x{202F}/u', '/^(\d+):00( [AP]M)$/u'], [' ', '$1$2'], $said);
    }

    /** "7 to 8:30 PM", "11 AM to 1 PM", "19:00 to 20:30". */
    public function span(int $from, int $to): string
    {
        [$a, $b] = [$this->clock($from), $this->clock($to)];
        if (preg_match('/^(.+)( [AP]M)$/', $a, $m) === 1 && str_ends_with($b, $m[2])) {
            $a = $m[1];
        }

        return __('calendar::messages.from_to', ['from' => $a, 'to' => $b]);
    }

    /** "March 15 to 21", or one long day. */
    public function days(int $first, int $last): string
    {
        if ($last <= $first) {
            return $this->long($first);
        }
        // "March 15 to 21" only where the day comes after the month and nothing follows it
        $together = substr(Day::text($first), 0, 7) === substr(Day::text($last), 0, 7) && preg_match('/\bd+$/', $this->pattern('MMMMd')) === 1;

        return __('calendar::messages.from_to', ['from' => $together ? $this->day($first, 'MMMMd') : $this->short($first), 'to' => $together ? $this->day($last, 'd') : $this->short($last)]);
    }

    /** "Today", "Tomorrow", or nothing. */
    public function near(int $day): ?string
    {
        return match ($day - $this->reader->today) {
            0 => __('calendar::messages.today'),
            1 => __('calendar::messages.tomorrow'),
            default => null,
        };
    }

    /** "1 hour, 30 minutes" */
    public function lasts(int $minutes): string
    {
        $say = fn (string $what, int $n): ?string => $n === 0 ? null : trans_choice('calendar::messages.'.$what, $n, ['count' => $this->number($n)]);

        return implode(', ', array_filter([$say('days', intdiv($minutes, 1440)), $say('hours', intdiv($minutes % 1440, 60)), $say('minutes', $minutes % 60)]));
    }

    /**
     * "Aiko, Ben and Ines"
     *
     * @param  list<string>  $names
     */
    public static function and(array $names): string
    {
        $last = (string) array_pop($names);

        return $names === [] ? $last : __('calendar::messages.rule.and', ['days' => implode(', ', $names), 'last' => $last]);
    }

    public function times(int $n): string
    {
        return trans_choice('calendar::messages.times', $n, ['count' => $this->number($n)]);
    }

    /** "16th" */
    public function ordinal(int $n): string
    {
        return (string) (new NumberFormatter($this->locale, NumberFormatter::ORDINAL))->format($n);
    }

    /** "today", "yesterday", "on March 9", inside a sentence. */
    public function ago(int $moment): string
    {
        $day = Clock::local($moment, $this->reader->zone)[0];

        return match ($this->reader->today - $day) {
            0 => __('calendar::messages.ago.today'),
            1 => __('calendar::messages.ago.yesterday'),
            default => __('calendar::messages.ago.on', ['day' => $this->day($day, substr(Day::text($day), 0, 4) === substr(Day::text($this->reader->today), 0, 4) ? 'MMMMd' : 'yMMMMd')]),
        };
    }

    /** "tomorrow, 6 PM", "Mon, Mar 15, 6 PM" */
    public function moment(int $moment): string
    {
        [$day, $minute] = Clock::local($moment, $this->reader->zone);

        return ($this->near($day) ?? $this->short($day)).', '.$this->clock($minute);
    }

    /**
     * "You, Priya and 36 others", with as many names as there's room for.
     *
     * @param  list<Person>  $people
     * @param  int  $going  all of them, and whoever they bring
     */
    public function crowd(array $people, int $going, int $most = 3): string
    {
        $names = array_map(fn (Person $p) => $p->user->id === $this->reader->user?->id ? __('calendar::going.you') : $p->user->display_name, array_slice($people, 0, $most));
        $others = $going - count($names);
        if ($names === []) {
            return trans_choice('calendar::going.going_label', $going, ['count' => $this->number($going)]);
        }
        if ($others > 0) {
            return trans_choice('calendar::going.names_others', $others, ['names' => implode(', ', $names), 'count' => $this->number($others)]);
        }

        return self::and($names);
    }

    /** The same in two words, for a list: "moved from Tuesday". On its own day it's only "moved". */
    public function movedFrom(Occurrence $o): string
    {
        $was = $o->planned($this->reader->zone)->first;

        return $was === $o->first ? __('calendar::messages.moved') : __('calendar::messages.moved_from', ['day' => $this->day($was, 'EEEE')]);
    }

    /** What's different about a date that was moved: the day, or only the time. */
    public function moved(Occurrence $o): string
    {
        $was = $o->planned($this->reader->zone);
        if ($was->first !== $o->first || ($was->isWhole() && $o->isWhole())) {
            return __('calendar::messages.moved_help', ['day' => $this->days($was->first, $was->isWhole() ? $was->last : $was->first)]);
        }

        return $was->isWhole() ? __('calendar::messages.moved_whole') : __('calendar::messages.moved_time', ['time' => $this->span((int) $was->from, (int) $was->to)]);
    }

    /**
     * The whole "when" of one date for this reader. A time that may not be theirs names its place, see Reader::$own. $large: for the large
     * line on a page, where the place stands beside it and no date or time breaks apart.
     */
    public function when(Occurrence $o, bool $large = false): string
    {
        if ($o->isWhole()) {
            return $o->last > $o->first ? $this->days($o->first, $o->last) : $this->long($o->first).' · '.__('calendar::messages.all_day');
        }
        $tie = fn (string $s): string => $large ? str_replace(' ', "\u{a0}", $s) : $s;
        $said = $o->isLong() ? $this->across([$o->first, (int) $o->from], Clock::local($o->end, $this->reader->zone), $tie) : $tie($this->long($o->first)).' · '.$tie($this->span((int) $o->from, (int) $o->to));

        return $large || $this->reader->own ? $said : $said.' ('.Reader::city($this->reader->zone).')';
    }

    /** The same without its day, under a line that has it. */
    public function time(Occurrence $o): string
    {
        return $o->isWhole() ? __('calendar::messages.all_day') : $this->span((int) $o->from, (int) $o->to).($this->reader->own ? '' : ' ('.Reader::city($this->reader->zone).')');
    }

    /**
     * "Mon, Dec 21, 9 AM to Tue, Jan 5, 5 PM", each a day and a minute of it. "To midnight" is 12 AM of the day after, not of the last one.
     *
     * @param  array{int, int}  $from
     * @param  array{int, int}  $to
     */
    private function across(array $from, array $to, ?Closure $tie = null): string
    {
        $tie ??= fn (string $s): string => $s;

        return __('calendar::messages.from_to', ['from' => $tie($this->short($from[0]).', '.$this->clock($from[1])), 'to' => $tie($this->short($to[0]).', '.$this->clock($to[1]))]);
    }

    /**
     * What the wall shows where it is, when that's another time than here: "7 to 8:30 PM in New York". $always: also when it's the same,
     * for a browser that knows better where its reader is.
     */
    public function there(Occurrence $o, bool $always = false): ?string
    {
        $zone = $o->when->zone;
        if ($o->isWhole() || $zone === null) {
            return null;
        }
        [$day, $from] = Clock::local($o->start, $zone);
        if (! $always && $day === $o->first && $from === $o->from) {
            return null;
        }
        $to = Clock::local($o->end, $zone);
        $said = __('calendar::messages.in_city', ['when' => $o->isLong() ? $this->across([$day, $from], $to) : $this->span($from, $to[1]), 'city' => Reader::city($zone)]);

        return $o->isLong() || $day === $o->first ? $said : $said.', '.$this->short($day);
    }

    /** "Until 5 PM" for one that's on. With the day instead when that's neither today nor within half a day: nobody should read it as tonight. */
    public function ends(Occurrence $o): string
    {
        return __('calendar::messages.until', ['time' => $o->last > $this->reader->today && $o->end - $this->reader->now > 43200 ? $this->short($o->last) : $this->clock((int) $o->to)]);
    }

    /** "3 days", "1 day, 4 hours", "20 minutes". */
    public function until(int $moment): string
    {
        $minutes = max(1, (int) ceil(($moment - $this->reader->now) / 60));
        $hours = intdiv($minutes, 60);
        $days = intdiv($hours, 24);
        $say = fn (string $what, int $n): string => trans_choice('calendar::messages.'.$what, $n, ['count' => $this->number($n)]);

        return match (true) {
            $days > 1 => $say('days', $days),
            $days === 1 => $say('days', 1).($hours % 24 > 0 ? ', '.$say('hours', $hours % 24) : ''),
            $hours > 0 => $say('hours', $hours),
            default => $say('minutes', $minutes),
        };
    }

    /** A repeat as one sentence: "Every other Tuesday and Thursday", "On the last Friday of every month". */
    public function rule(Rule $rule, int $first): string
    {
        $say = fn (string $what, array $with = []): string => trans_choice('calendar::messages.rule.'.$what, min(3, $rule->every), $with + ['count' => $this->number($rule->every)]);
        if ($rule->unit === Unit::Day) {
            return $say('day');
        }
        if ($rule->unit === Unit::Week) {
            $names = array_map(fn (int $d) => $this->day(3 + $d, 'EEEE'), $rule->weekdays); // January 4, 1970 was a Sunday
            $last = array_pop($names);

            return $say(count($rule->weekdays) === 5 && ! array_intersect([0, 6], $rule->weekdays) ? 'weekdays' : 'week', ['days' => $names === [] ? $last : __('calendar::messages.rule.and', ['days' => implode(', ', $names), 'last' => $last])]);
        }
        $month = $this->day($first, 'MMMM');
        $which = match ($rule->by) {
            By::LastDay => __('calendar::messages.rule.last_day'),
            By::Weekday => __('calendar::messages.rule.nth.'.($rule->nth === -1 ? 'last' : $rule->nth), ['day' => $this->day($first, 'EEEE')]),
            By::Date => $rule->unit === Unit::Year ? '' : __('calendar::messages.rule.date', ['date' => $this->ordinal(Day::parts($first)[2])]),
        };
        if ($rule->unit === Unit::Year) {
            return $rule->by === By::Date ? $say('year', ['day' => $this->day($first, 'MMMMd')]) : $say('year_which', ['which' => $which, 'month' => $month]);
        }

        return $say('month', ['which' => $which]);
    }

    private function format(string $parts): IntlDateFormatter
    {
        return $this->formats[$parts] ??= new IntlDateFormatter($this->locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::GREGORIAN, $this->pattern($parts));
    }

    private function pattern(string $parts): string
    {
        // Alone, a month or a weekday has a form of its own in some languages
        return match ($parts) {
            'MMMM' => 'LLLL', 'MMM' => 'LLL', 'EEEE' => 'cccc', 'EEE' => 'ccc', 'EEEEE' => 'ccccc', 'd' => 'd', 'y' => 'y',
            default => (string) (new IntlDatePatternGenerator($this->locale))->getBestPattern($parts),
        };
    }
}
