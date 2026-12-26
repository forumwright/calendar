<?php

namespace Forumwright\Calendar\Bring;

use Forumwright\Calendar\Dates\By;
use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\Rule;
use Forumwright\Calendar\Dates\Unit;
use Forumwright\Calendar\Dates\When;
use Forumwright\Members\Zones;
use InvalidArgumentException;

/**
 * Reads a calendar file into events. What it doesn't take, on purpose: who is invited, what's marked private, reminders, and the
 * address of a video call, which was for the people it was sent to.
 */
final class Reading
{
    /** @var list<Found> */
    public array $events = [];

    /** @var list<array{title: string, why: string}> */
    public array $unread = [];

    /** How many are marked private in the file, and stay out. */
    public int $private = 0;

    public readonly string $name;

    /** Gaps and extra dates an event may have. */
    private const PARTS = 120;

    /** Without an end an event would last no time at all. */
    private const LASTS = 60;

    private readonly Ics $file;

    /** @var array<string, string|null> */
    private array $zones = [];

    /** @param  string  $site  the site's zone, for times that don't say where they are */
    public function __construct(string $file, private readonly string $site)
    {
        $this->file = new Ics($file);
        $this->name = $this->file->name;
        $own = $masters = [];
        foreach ($this->file->events as $i => $e) {
            if (in_array(strtoupper($this->value($e, 'CLASS')), ['PRIVATE', 'CONFIDENTIAL'], true)) {
                $this->private++;

                continue;
            }
            $uid = $this->value($e, 'UID');
            $uid = $uid === '' ? 'none:'.$this->value($e, 'DTSTART').'|'.$this->value($e, 'SUMMARY') : $uid;
            if (isset($e['RECURRENCE-ID'])) {
                $own[$uid][] = $e;
            } else {
                // Two with one mark: it's a mistake, and both are meant. The later ones are told apart by when they begin
                $masters[isset($masters[$uid]) ? $uid.'#'.$this->value($e, 'DTSTART') : $uid] = $e;
            }
        }
        foreach ($masters as $uid => $e) {
            $this->take($e, fn (): Found => $this->event((string) $uid, $e, $own[$uid] ?? []));
            unset($own[$uid]);
        }
        foreach ($own as $uid => $alone) { // one date out of a series, and the series isn't in the file
            foreach ($alone as $e) {
                $this->take($e, fn (): Found => $this->event($uid.'#'.$this->value($e, 'RECURRENCE-ID'), $e, []));
            }
        }
        usort($this->events, fn (Found $a, Found $b) => $a->parts[0]->first <=> $b->parts[0]->first);
    }

    /** @param  array<string, list<array{array<string, string>, string}>>  $e */
    private function take(array $e, callable $read): void
    {
        try {
            $this->events[] = $read();
        } catch (Unreadable $no) {
            $this->unread[] = ['title' => $this->title($e), 'why' => $no->getMessage()];
        }
    }

    /**
     * @param  array<string, list<array{array<string, string>, string}>>  $e
     * @param  list<array<string, list<array{array<string, string>, string}>>>  $own
     */
    private function event(string $uid, array $e, array $own): Found
    {
        $when = $this->when($e, isset($e['RRULE']));
        $parts = $this->parts($e, $when);
        [$place, $link] = $this->place($e);
        $dates = [];
        foreach ($own as $o) {
            $day = $this->moment($o['RECURRENCE-ID'][0], $when->zone)[0];
            if (! $this->isOn($parts, $day)) {
                $this->take($o, fn (): Found => $this->event($uid.'#'.$this->value($o, 'RECURRENCE-ID'), $o, []));

                continue;
            }
            $its = $this->when($o, false);
            $dates[$day] = [
                'when' => $its->is($when->once($day)) ? null : $its,
                'title' => $this->title($o) === $this->title($e) ? null : $this->title($o),
                'place' => $this->place($o)[0] === $place ? null : (string) $this->place($o)[0],
                'canceled' => strtoupper($this->value($o, 'STATUS')) === 'CANCELLED',
            ];
            if ($dates[$day] === ['when' => null, 'title' => null, 'place' => null, 'canceled' => false]) {
                unset($dates[$day]);
            }
        }
        ksort($dates);
        $text = $this->words($e);
        $short = $text !== '' && mb_strlen($text) <= 200 && preg_match('/[\n<]/', $text) !== 1;

        return new Found($uid, $this->title($e), $short ? $text : null, $short || $text === '' ? null : mb_substr($text, 0, 20000), $place, $link, strtoupper($this->value($e, 'STATUS')) === 'CANCELLED', $parts, $dates);
    }

    // ---- when -------------------------------------------------------------------------------------------------------------------------------

    /** @param  array<string, list<array{array<string, string>, string}>>  $e */
    private function when(array $e, bool $repeats): When
    {
        [$day, $minute, $zone] = $this->moment($e['DTSTART'][0] ?? throw new Unreadable('start'), null, $repeats);
        $lasts = isset($e['DURATION']) ? $this->lasts($e['DURATION'][0][1]) : null;
        try {
            if ($minute === null) {
                $days = isset($e['DTEND']) ? $this->moment($e['DTEND'][0], null)[0] - $day : intdiv($lasts ?? 1440, 1440);

                return When::whole($day, $this->notTooLong(max(1, $days) * 1440, max(1, $days)));
            }
            $to = $minute + ($lasts ?? 0);
            if (isset($e['DTEND'])) {
                [$last, $end] = $this->moment($e['DTEND'][0], $zone);
                $to = ($last - $day) * 1440 + (int) $end;
            }

            return When::timed($day, $minute, $this->notTooLong($to - $minute, $to > $minute ? $to : $minute + self::LASTS), (string) $zone);
        } catch (InvalidArgumentException) {
            throw new Unreadable('start');
        }
    }

    private function notTooLong(int $minutes, int $value): int
    {
        return $minutes > When::LONGEST * 1440 ? throw new Unreadable('long') : $value;
    }

    /**
     * A day, and minutes since midnight or none, on the wall in some zone.
     *
     * @param  array{array<string, string>, string}  $line
     * @param  string|null  $there  the zone it should be said in; null: its own
     * @return array{int, int|null, string|null}
     */
    private function moment(array $line, ?string $there, bool $repeats = false): array
    {
        [$about, $value] = $line;
        if (preg_match('/^\s*(\d{4})-?(\d\d)-?(\d\d)(?:T(\d\d):?(\d\d)(?::?\d\d)?(Z)?)?\s*$/iD', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $m[1] < 1970 || $m[1] > 2199) {
            throw new Unreadable('start');
        }
        $day = Day::make((int) $m[1], (int) $m[2], (int) $m[3]);
        if (! isset($m[4])) {
            return [$day, null, null];
        }
        $minute = min(1439, (int) $m[4] * 60 + (int) $m[5]);
        $zone = isset($m[6]) ? 'UTC' : (isset($about['TZID']) ? $this->zone($about['TZID']) : ($this->file->zone === null ? $this->site : $this->zone($this->file->zone)));
        // A time in UTC only says when, not where. One that repeats has to stay there, or it would move when the clocks change
        $there ??= $zone === 'UTC' && ! $repeats ? $this->site : $zone;
        if ($there !== $zone) {
            [$day, $minute] = Clock::local(Clock::at($day, $minute, $zone), $there);
        }

        return [$day, $minute, $there];
    }

    /** "America/New_York", Outlook's "Eastern Standard Time", or a name of the file's own that it explains itself. */
    private function zone(string $name): string
    {
        $known = fn (?string $n): ?string => $n === null || $n === '' ? null : (Zones::find(trim($n)) ?? (preg_match('~([A-Za-z_]+/[A-Za-z_]+(?:/[A-Za-z_]+)?)$~D', $n, $m) === 1 ? Zones::find($m[1]) : null));

        return ($this->zones[$name] ??= $known($name) ?? $known($this->file->zones[$name] ?? null) ?? $known($this->file->zone)) ?? throw new Unreadable('zone');
    }

    /** P1DT2H30M */
    private function lasts(string $value): int
    {
        if (preg_match('/^\+?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:\d+S)?)?$/iD', trim($value), $m) !== 1) {
            return 0;
        }

        return ((int) ($m[1] ?? 0) * 7 + (int) ($m[2] ?? 0)) * 1440 + (int) ($m[3] ?? 0) * 60 + (int) ($m[4] ?? 0);
    }

    // ---- again and again ----------------------------------------------------------------------------------------------------------------------

    /**
     * The event's parts: up to a date that's left out, and on from the next one.
     *
     * @param  array<string, list<array{array<string, string>, string}>>  $e
     * @return list<When>
     */
    private function parts(array $e, When $when): array
    {
        if (count($e['RRULE'] ?? []) > 1 || isset($e['EXRULE'])) {
            throw new Unreadable('rule');
        }
        $when = isset($e['RRULE']) ? $this->repeating($when, $this->pairs($e['RRULE'][0][1])) : $when;
        $out = $this->days($e, 'EXDATE', $when->zone);
        $more = array_filter($this->days($e, 'RDATE', $when->zone), fn (int $d) => ! $this->isOn([$when], $d) && ! in_array($d, $out, true));
        if (count($out) + count($more) > self::PARTS) {
            throw new Unreadable('gaps');
        }
        $parts = [];
        $rest = $when;
        $days = array_merge($out, $more);
        sort($days);
        foreach ($days as $day) {
            if (in_array($day, $out, true) && ($rest === null || ! $this->isOn([$rest], $day))) {
                continue; // there's nothing on that day anyway
            }
            if ($rest !== null && $rest->first <= $day && ($rest->first === $day || $rest->rule !== null)) {
                $before = $rest->first === $day ? null : $rest->rule?->before($rest->first, min($day, $rest->last + 1));
                if ($before !== null) {
                    $parts[] = $rest->until($before);
                }
                $next = $rest->after($day);
                $rest = $next === null ? null : $rest->startingOn($next);
            }
            if (in_array($day, $more, true)) {
                $parts[] = $when->once($day);
            }
        }
        if ($rest !== null) {
            $parts[] = $rest;
        }
        usort($parts, fn (When $a, When $b) => $a->first <=> $b->first);

        return $parts === [] ? throw new Unreadable('start') : $parts;
    }

    /**
     * @param  array<string, list<array{array<string, string>, string}>>  $e
     * @return list<int>
     */
    private function days(array $e, string $what, ?string $zone): array
    {
        $days = [];
        foreach ($e[$what] ?? [] as [$about, $values]) {
            foreach (array_filter(explode(',', $values)) as $value) {
                $days[] = $this->moment([$about, strstr($value, '/', true) ?: $value], $zone)[0];
            }
        }

        return array_values(array_unique($days));
    }

    /** @param  array<string, string>  $r */
    private function repeating(When $when, array $r): When
    {
        $first = $when->first;
        $by = array_diff_key(array_filter($r, fn (string $name) => str_starts_with($name, 'BY'), ARRAY_FILTER_USE_KEY), $when->isWhole() ? [] : ['BYHOUR' => 1, 'BYMINUTE' => 1, 'BYSECOND' => 1]);
        $every = max(1, (int) ($r['INTERVAL'] ?? 1));
        $start = $this->weekday($r['WKST'] ?? 'MO') ?? 1;
        $weekdays = array_map($this->weekday(...), isset($by['BYDAY']) ? explode(',', $by['BYDAY']) : []);
        try {
            $rule = match (strtoupper($r['FREQ'] ?? '')) {
                // "Daily, on Mondays to Fridays" is weekly, on those days
                'DAILY' => $by === [] ? new Rule(Unit::Day, $every) : ($every === 1 && array_keys($by) === ['BYDAY'] && ! in_array(null, $weekdays, true) ? new Rule(Unit::Week, 1, $weekdays, weekStart: $start) : null),
                'WEEKLY' => array_diff(array_keys($by), ['BYDAY']) === [] && ! in_array(null, $weekdays, true) ? new Rule(Unit::Week, $every, $weekdays ?: [Day::weekday($first)], weekStart: $start) : null,
                'MONTHLY' => $this->monthly(Unit::Month, $every, $by, $first, $start),
                'YEARLY' => $this->monthly(Unit::Year, $every, $by, $first, $start),
                default => null,
            } ?? throw new Unreadable('rule');
            $when = $when->isWhole() ? When::whole($first, $when->days, $rule) : When::timed($first, (int) $when->from, (int) $when->to, (string) $when->zone, $rule);
        } catch (InvalidArgumentException) {
            throw new Unreadable('rule');
        }
        if (isset($r['UNTIL']) && (int) substr($r['UNTIL'], 0, 4) < 2200) { // later than that is never
            [$last, $minute] = $this->moment([[], $r['UNTIL']], $when->zone);
            $last = $minute !== null && $minute < (int) $when->from ? $last - 1 : $last;

            return $last < $when->first ? $when->once($when->first) : $when->until($last);
        }

        return isset($r['COUNT']) && (int) $r['COUNT'] <= 10000 ? $when->times(max(1, (int) $r['COUNT'])) : $when;
    }

    /**
     * On a date, on the last day, or on the second Tuesday, every month or year. The event's first day moves to the rule's first one.
     *
     * @param  array<string, string>  $by
     */
    private function monthly(Unit $unit, int $every, array $by, int &$first, int $start): ?Rule
    {
        $months = isset($by['BYMONTH']) ? array_map(intval(...), explode(',', $by['BYMONTH'])) : [];
        unset($by['BYMONTH']);
        if (count($months) > 1 || ($months !== [] && ($unit === Unit::Month || $months[0] < 1 || $months[0] > 12))) {
            return null;
        }
        $fits = null;
        if ($by === []) {
            $rule = new Rule($unit, $every, weekStart: $start);
        } elseif (array_keys($by) === ['BYMONTHDAY'] && preg_match('/^(-1|\+?\d\d?)$/D', $by['BYMONTHDAY']) === 1) {
            $date = (int) $by['BYMONTHDAY'];
            $rule = new Rule($unit, $every, by: $date === -1 ? By::LastDay : By::Date, weekStart: $start);
            $fits = $date === -1 ? null : fn (int $day): bool => Day::parts($day)[2] === $date;
        } else {
            $nth = $by['BYSETPOS'] ?? null;
            if (array_diff(array_keys($by), ['BYDAY', 'BYSETPOS']) !== [] || preg_match('/^([+-]?\d)?([A-Z]{2})$/iD', $by['BYDAY'] ?? '', $m) !== 1 || ($m[1] === '') === ($nth === null) || ($unit === Unit::Year && $months === [])) {
                return null;
            }
            $weekday = $this->weekday($m[2]);
            $rule = new Rule($unit, $every, by: By::Weekday, nth: (int) ($nth ?? $m[1]), weekStart: $start);
            $fits = fn (int $day): bool => Day::weekday($day) === $weekday;
        }
        for ($i = 0; $i < 1500; $i++) { // a February 29 can be four years away
            if (($months === [] || Day::parts($first + $i)[1] === $months[0]) && ($fits === null || $fits($first + $i))) {
                $first += $i;

                return $rule;
            }
        }

        return null;
    }

    private function weekday(string $name): ?int
    {
        $day = array_search(strtoupper(trim($name)), ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'], true);

        return $day === false ? null : $day;
    }

    /** @param  list<When>  $parts */
    private function isOn(array $parts, int $day): bool
    {
        foreach ($parts as $when) {
            if ([...$when->on($day, $day)] !== []) {
                return true;
            }
        }

        return false;
    }

    // ---- words ----------------------------------------------------------------------------------------------------------------------------------

    /** @param  array<string, list<array{array<string, string>, string}>>  $e */
    private function title(array $e): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', Ics::text($this->value($e, 'SUMMARY'))));

        return $title === '' ? 'No name' : (mb_strlen($title) > 120 ? mb_substr($title, 0, 119).'…' : $title);
    }

    /**
     * Its text, and the address of its own page.
     *
     * @param  array<string, list<array{array<string, string>, string}>>  $e
     */
    private function words(array $e): string
    {
        $text = Ics::text($this->value($e, 'DESCRIPTION'));
        $url = $this->link(Ics::text($this->value($e, 'URL')));

        return $url === null || str_contains($text, $url) ? $text : ltrim($text.(str_contains($text, '<') ? '<p>'.e($url).'</p>' : "\n\n".$url));
    }

    /**
     * Where it is. An address on the web is a link.
     *
     * @param  array<string, list<array{array<string, string>, string}>>  $e
     * @return array{string|null, string|null}
     */
    private function place(array $e): array
    {
        $place = trim((string) preg_replace('/\s*\n\s*/', ', ', Ics::text($this->value($e, 'LOCATION'))));
        $link = $this->link($place);

        return [$place === '' || $link !== null ? null : mb_substr($place, 0, 200), $link];
    }

    private function link(string $value): ?string
    {
        return strlen($value) <= 1000 && preg_match('~^https?://[^\s"<>]+$~iD', $value) === 1 ? $value : null;
    }

    /** @param  array<string, list<array{array<string, string>, string}>>  $e */
    private function value(array $e, string $name): string
    {
        return trim($e[$name][0][1] ?? '');
    }

    /** @return array<string, string> */
    private function pairs(string $rule): array
    {
        $out = [];
        foreach (explode(';', $rule) as $pair) {
            [$name, $value] = [...explode('=', $pair, 2), ''];
            $out[strtoupper(trim($name))] = strtoupper(trim($value));
        }

        return $out;
    }
}
