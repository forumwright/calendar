<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Dates\By;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\Rule;
use Forumwright\Calendar\Dates\Unit;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Words;
use Illuminate\Translation\Translator;

/**
 * Reads "Pizza night Friday 7 PM, every other week". What it finds is taken out, and what's left is the name.
 *
 * It never guesses. "5/6" can be May or June, and "at 7" morning or evening: then it asks, and nothing can be saved until
 * somebody has answered. The words are in resources/lang/…/sentence.php, one file for each language.
 */
final class Sentence
{
    /** How long something is when nobody said it. */
    public const LONG = 60;

    private string $rest = '';

    private Heard $heard;

    /** "every other week", with no weekday in it */
    private bool $anyDay = false;

    /** @var array<string, string> */
    private array $answers = [];

    /** @var array<string, mixed> */
    private array $words;

    public function __construct(private readonly Reader $reader, private readonly Words $say, private readonly Translator $lang)
    {
        $words = $this->lang->get('calendar::sentence');
        $this->words = is_array($words) ? $words : [];
    }

    /** Is there a file for this language? Without one people get the ordinary form. */
    public function speaks(string $locale): bool
    {
        return $this->lang->has('calendar::sentence', $locale, false);
    }

    /** @return list<string> */
    public function examples(): array
    {
        return array_values((array) ($this->words['examples'] ?? []));
    }

    /**
     * @param  array<string, string>  $answers  what was asked => what was picked
     * @param  int|null  $day  the day somebody pressed on; what's written counts more
     * @param  int|null  $from  the time they pulled over
     */
    public function read(string $text, array $answers = [], ?int $day = null, ?int $from = null, ?int $to = null): Heard
    {
        $this->heard = new Heard;
        $this->anyDay = false;
        $this->answers = $answers;
        $this->rest = ' '.trim((string) preg_replace('/\s+/u', ' ', mb_substr($text, 0, 300))).' ';

        $this->link();
        $this->places();
        $long = $this->length();
        $this->repeat();
        $this->time($long);
        $this->date();
        $this->place();

        $h = $this->heard;
        if ($h->from === null && $from !== null && ! $this->asksFor('hour')) {
            [$h->from, $h->to] = [$from, $from + ($long ?? ($to === null ? self::LONG : $to - $from))];
        }
        if ($h->day === null && ! $this->asksFor('date') && ! $this->asksFor('day')) {
            $h->day = $day ?? ($h->rule === null ? null : $this->reader->today + ($h->from !== null && $h->from <= $this->reader->minute ? 1 : 0));
        }
        if ($h->rule !== null && $h->day !== null) {
            if ($this->anyDay && $h->rule->unit === Unit::Week) { // it's on the weekday it begins with
                $h->rule = new Rule(Unit::Week, $h->rule->every, [Day::weekday($h->day)], weekStart: $h->rule->weekStart);
            }
            $h->day = $h->rule->begin($h->day);
        }
        $h->title = $this->title();

        return $h;
    }

    // ---- one after the other --------------------------------------------------------------------------------------------------

    private function link(): void
    {
        $this->take('~(?<=\s)https?://\S{4,900}~iu', function (array $m): void {
            $this->heard->link = rtrim($m[0], '.,;)');
            $this->heard->online = true;
        });
        if ($this->word('online') !== '' && $this->take('/'.$this->whole('online').'/iu', fn () => null)) {
            $this->heard->online = true;
        }
    }

    /** "max 30 people", "limit 30", "up to 12 people", "30 places" */
    private function places(): void
    {
        $many = function (array $m): ?bool {
            $n = (int) $m['n'];
            $this->heard->places = $n < 1 || $n > 50000 ? null : $n;

            return $this->heard->places === null ? false : null;
        };
        $people = $this->whole('people');
        $this->take("/{$this->whole('max')}\s+(?<n>\d{1,5})(?![\d:.])(?:\s+{$people})?/iu", $many)
            || $this->take("/(?:(?:{$this->whole('up_to')}|{$this->whole('for')})\s+)?(?<![\d:.])(?<n>\d{1,5})\s+{$people}/iu", $many);
    }

    /** "for 2 hours", "for 90 minutes", "for half an hour" */
    private function length(): ?int
    {
        $long = null;
        $for = $this->whole('for');
        $this->take("/{$for}\s+{$this->whole('half_hour')}/iu", function () use (&$long): void {
            $long = 30;
        }) || $this->take("/{$for}\s+(\d{1,3}(?:[.,]5)?|{$this->any('one')})\s*(?:({$this->any('hours')})|({$this->any('minutes')}))(?![\p{L}\d])/iu", function (array $m) use (&$long): ?bool {
            $n = is_numeric($n = str_replace(',', '.', $m[1])) ? (float) $n : 1.0;
            $long = (int) round($n * (($m[2] ?? '') !== '' ? 60 : 1));

            return $long >= 5 && $long <= 1440 * 14 ? null : false;
        });

        return $long;
    }

    private function repeat(): void
    {
        $every = $this->whole('every');
        $day = $this->day();
        $list = "{$day}(?:\s*(?:,|{$this->any('and')})\s*(?:{$this->any('and')}\s+)?{$day})*";
        $n = "(?:({$this->any('other')})|(\d{1,2}))";
        $nth = implode('|', array_map(fn (string $w) => $this->alternatives($w), array_filter((array) ($this->words['nth'] ?? []))));
        $units = (array) ($this->words['units'] ?? []);
        $of = "(?:\s+{$this->any('of')}\s+(?:{$this->any('every')}|{$this->any('the')})?\s*(?:{$this->alternatives((string) ($units['month'] ?? ''))}))";
        $step = fn (array $m, int $other, int $number): int => ($m[$other] ?? '') !== '' ? 2 : (int) (($m[$number] ?? '') !== '' ? $m[$number] : 1);
        $rule = function (Rule $rule): void {
            $this->heard->rule = $rule;
        };

        // "every last Friday", "first Monday of every month", "on the last day of the month"
        $found = $nth !== '' && ($this->take("/(?:{$this->whole('on')}\s+)?(?:{$every}\s+|{$this->whole('the')}\s+)?(?<nth>{$nth})\s+(?<day>{$day}){$of}(?![\p{L}])/iu", fn (array $m) => $this->nth($m['nth'], $m['day']))
            || $this->take("/{$every}\s+(?<nth>{$nth})\s+(?<day>{$day})(?![\p{L}])/iu", fn (array $m) => $this->nth($m['nth'], $m['day']))
            || $this->take("/(?:{$this->whole('on')}\s+)?(?:{$this->whole('the')}\s+)?(?:{$this->alternatives((string) ($this->words['nth'][-1] ?? ''))})\s+(?:{$this->alternatives((string) ($units['day'] ?? ''))}){$of}(?![\p{L}])/iu", fn () => $rule(new Rule(Unit::Month, by: By::LastDay))));
        // "every other Tuesday and Thursday", "every weekday", "every 3 weeks"
        $found = $found
            || $this->take("/{$every}\s+(?:{$n}\s+)?(?<days>{$list})(?![\p{L}])/iu", fn (array $m) => $rule($this->weekly($step($m, 1, 2) ?: 1, $this->days($m['days']))))
            || $this->take("/{$every}\s+{$this->any('weekday')}(?![\p{L}])/iu", fn () => $rule(new Rule(Unit::Week, 1, [1, 2, 3, 4, 5], weekStart: $this->reader->weekStart())));
        foreach ($found ? [] : $units as $unit => $words) {
            $found = $found || $this->take("/{$every}\s+(?:{$n}\s+)?(?:{$this->alternatives((string) $words)})(?![\p{L}])/iu", fn (array $m) => $this->every(Unit::from((string) $unit), $step($m, 1, 2)))
                || $this->take('/'.$this->bounded($this->alternatives((string) ($this->words['repeats'][$unit] ?? ''))).'/iu', fn () => $this->every(Unit::from((string) $unit), 1));
        }
        // "Tuesdays at 7"
        foreach ($found ? [] : (array) ($this->words['every_days'] ?? []) as $weekday => $words) {
            $found = $found || ((string) $words !== '' && $this->take('/'.$this->bounded($this->alternatives((string) $words)).'/iu', fn () => $rule(new Rule(Unit::Week, 1, [(int) $weekday], weekStart: $this->reader->weekStart()))));
        }
        if ($this->heard->rule === null) {
            return;
        }
        // "8 times", "until June 29"
        $this->take("/(?<![\d])(\d{1,3})\s+{$this->any('times')}(?![\p{L}])/iu", function (array $m): ?bool {
            $this->heard->times = (int) $m[1];

            return $m[1] >= 1 && $m[1] <= 500 ? null : false;
        }) || $this->take("/{$this->whole('until')}\s+(?:{$this->whole('the')}\s+)?(?:{$this->monthDay('u')})/iu", function (array $m): ?bool {
            $this->heard->ends = $this->named($m, 'u');

            return $this->heard->ends === null ? false : null;
        });
    }

    /** "every other week" takes its day from the date beside it, so the weekday is put in when that's known. */
    private function every(Unit $unit, int $n): ?bool
    {
        if ($n < 1 || $n > ['day' => 366, 'week' => 52, 'month' => 24, 'year' => 10][$unit->value]) {
            return false;
        }
        $this->anyDay = $unit === Unit::Week;
        $this->heard->rule = $unit === Unit::Week ? new Rule($unit, $n, range(0, 6), weekStart: $this->reader->weekStart()) : new Rule($unit, $n);

        return null;
    }

    /** @param  list<int>  $days */
    private function weekly(int $n, array $days): Rule
    {
        return $n === 1 && count($days) === 7 ? new Rule(Unit::Day) : new Rule(Unit::Week, $n, $days, weekStart: $this->reader->weekStart());
    }

    private function nth(string $which, string $day): ?bool
    {
        foreach ((array) $this->words['nth'] as $n => $words) {
            if ($this->is($which, (string) $words)) {
                $weekday = $this->days($day)[0];
                $this->heard->rule = new Rule(Unit::Month, by: By::Weekday, nth: (int) $n);
                // the rule takes its weekday from the first date: the next one like it, from today on
                $this->heard->day = $this->heard->rule->begin($this->reader->today + ($weekday - Day::weekday($this->reader->today) + 7) % 7);

                return null;
            }
        }

        return false;
    }

    private function time(?int $long): void
    {
        $h = $this->heard;
        $clock = fn (string $g): string => "(?<h{$g}>\d{1,2})(?:[:.](?<m{$g}>\d\d))?\s*(?<p{$g}>{$this->any('am')}|{$this->any('pm')})?";
        $lead = "(?:{$this->whole('from')}\s+|{$this->whole('at')}\s*)?";
        $end = '(?![\p{L}\d\/]|[.:]\d)';

        // "7 to 8:30 PM", "from 19:00 to 20:30". Bare numbers alone ("3-5") say nothing about a clock.
        $span = $this->take("/(?<![\p{L}\d\/.:-]){$lead}{$clock('a')}\s*{$this->any('to')}\s*{$clock('b')}{$end}/iu", function (array $m): ?bool {
            $says = ($m['pa'] ?? '') !== '' || ($m['pb'] ?? '') !== '' || ($m['ma'] ?? '') !== '' || ($m['mb'] ?? '') !== '' || preg_match("/^\s*(?:{$this->whole('from')}|{$this->whole('at')})/iu", $m[0]) === 1;
            if (! $says || ! $this->fits($m, 'a') || ! $this->fits($m, 'b')) {
                return false;
            }
            $this->between($m);

            return null;
        });
        if ($span) {
            return;
        }
        $one = $this->take("/(?<![\p{L}\d\/.:-]){$lead}{$clock('a')}{$end}/iu", function (array $m) use ($long): ?bool {
            $says = ($m['pa'] ?? '') !== '' || ($m['ma'] ?? '') !== '' || preg_match("/^\s*{$this->whole('at')}/iu", $m[0]) === 1;
            if (! $says || ! $this->fits($m, 'a')) {
                return false;
            }
            $this->at($this->hour($m, 'a'), $long);

            return null;
        });
        foreach ($one ? [] : ['noon' => 720, 'midnight' => 1440, 'tonight' => null] as $word => $minute) {
            if ($this->word($word) === '') {
                continue;
            }
            if ($word !== 'tonight') {
                $one = $one || $this->take("/(?:{$this->whole('at')}\s+)?{$this->whole($word)}/iu", fn () => $this->at($minute === 1440 ? 0 : $minute, $long));
            }
        }
        unset($h);
    }

    private function at(?int $minute, ?int $long): void
    {
        if ($minute !== null) {
            [$this->heard->from, $this->heard->to] = [$minute, $minute + ($long ?? self::LONG)];
        }
    }

    /** @param  array<int|string, string>  $m */
    private function between(array $m): void
    {
        [$a, $b] = [$this->hour($m, 'a', false), $this->hour($m, 'b', false)];
        $clear = fn (string $g): bool => $this->isClear($m, $g);
        $set = function (int $from, int $to): void {
            [$this->heard->from, $this->heard->to] = [$from, $to <= $from ? $to + 1440 : $to];
        };
        if ($clear('a') && $clear('b')) {
            $set((int) $a, (int) $b);
        } elseif ($clear('b')) { // "7 to 8:30 PM" is in the evening, "11 to 1 PM" begins in the morning
            [$late, $early] = [(int) $a % 720 + ($b >= 720 ? 720 : 0), (int) $a % 720 + ($b >= 720 ? 0 : 720)];
            $set($late < $b ? $late : $early, (int) $b);
        } elseif ($clear('a')) { // "7 PM to 9": the next nine o'clock there is
            $next = (int) $b % 720;
            while ($next <= $a) {
                $next += 720;
            }
            $set((int) $a, $next);
        } else {
            $morning = (int) $a % 720;
            $length = ((int) $b % 720 - $morning + 720) % 720 ?: 720;
            $key = "hour:{$m['ha']}:".($m['ma'] ?? '')."-{$m['hb']}:".($m['mb'] ?? '');
            $picked = $this->ask($key, ['am' => $this->say->span($morning, $morning + $length), 'pm' => $this->say->span($morning + 720, $morning + 720 + $length)]);
            if ($picked !== null) {
                $start = $morning + ($picked === 'pm' ? 720 : 0);
                $set($start, $start + $length);
            }
        }
    }

    /**
     * Minutes since midnight. An hour that could be morning or evening is asked about; until there's an answer it's null.
     *
     * @param  array<int|string, string>  $m
     */
    private function hour(array $m, string $g, bool $ask = true): ?int
    {
        [$hour, $minute, $half] = [(int) $m['h'.$g], (int) ($m['m'.$g] ?? 0), $m['p'.$g] ?? ''];
        if ($half !== '') {
            return $hour % 12 * 60 + $minute + ($this->is($half, $this->word('pm')) ? 720 : 0);
        }
        if (! $ask || $this->isClear($m, $g)) {
            return $hour % 24 * 60 + $minute;
        }
        $picked = $this->ask("hour:{$m['h'.$g]}:".($m['m'.$g] ?? ''), ['am' => $this->say->clock($hour % 12 * 60 + $minute), 'pm' => $this->say->clock($hour % 12 * 60 + $minute + 720)]);

        return $picked === null ? null : $hour % 12 * 60 + $minute + ($picked === 'pm' ? 720 : 0);
    }

    /**
     * "19:00", "07:00" and "7 PM" say it all. "7" and "7:30" don't, in a language that has morning and evening.
     *
     * @param  array<int|string, string>  $m
     */
    private function isClear(array $m, string $g): bool
    {
        return ($m['p'.$g] ?? '') !== '' || (int) $m['h'.$g] > 12 || (int) $m['h'.$g] === 0 || (str_starts_with($m['h'.$g], '0') && ($m['m'.$g] ?? '') !== '') || $this->word('pm') === '';
    }

    /** @param  array<int|string, string>  $m */
    private function fits(array $m, string $g): bool
    {
        return (int) $m['h'.$g] <= (($m['p'.$g] ?? '') !== '' ? 12 : 23) && (($m['p'.$g] ?? '') === '' || (int) $m['h'.$g] >= 1) && (int) ($m['m'.$g] ?? 0) <= 59;
    }

    private function date(): void
    {
        $h = $this->heard;
        $today = $this->reader->today;
        if ($h->day !== null) {
            return; // "the first Monday of every month" has said it
        }
        foreach (['today' => 0, 'tonight' => 0, 'tomorrow' => 1] as $word => $more) {
            if ($this->word($word) !== '' && $this->take('/'.$this->whole($word).'/iu', fn () => null)) {
                $h->day = $today + $more;
                if ($word === 'tonight' && $h->from === null && ! $this->asksFor('hour')) {
                    $this->at(1140, null);
                }

                return;
            }
        }
        $on = "(?:{$this->whole('on')}\s+)?(?:{$this->whole('the')}\s+)?";
        $weekday = "(?:{$this->day()},?\s+)?"; // "Friday, March 19": the date counts
        // "March 20 to 22", "March 30 to April 2", "20 March", "March 20, 2027"
        if ($this->take("/{$on}{$weekday}(?:{$this->monthDay('a')})(?:\s*{$this->any('to')}\s*(?:(?:{$this->monthDay('b')})|(?<last>\d{1,2})(?:{$this->any('ordinals')})?))?(?![\p{L}\d:])/iu", function (array $m) use ($h): ?bool {
            $h->day = $this->named($m, 'a');
            if ($h->day === null) {
                return false;
            }
            [$year, $month] = Day::parts($h->day);
            $last = ($m['last'] ?? '') !== '' ? ((int) $m['last'] <= Day::inMonth($year, $month) ? Day::make($year, $month, (int) $m['last']) : null) : (($m['b1'] ?? '').($m['b2'] ?? '') !== '' ? $this->named($m, 'b', $h->day) : null);
            $h->until = $last !== null && $last > $h->day && $last - $h->day < 62 ? $last : null;

            return null;
        })) {
            return;
        }
        // "2027-03-20"
        if ($this->take("/(?<![\d\/-]){$on}(20\d\d)-(\d\d)-(\d\d)(?![\d\/-])/u", function (array $m) use ($h): ?bool {
            $h->day = checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? Day::make((int) $m[1], (int) $m[2], (int) $m[3]) : null;

            return $h->day === null ? false : null;
        })) {
            return;
        }
        // "5/6": May or June
        if ($this->take("/(?<![\d\/.-]){$on}{$weekday}(\d{1,2})[\/.](\d{1,2})(?:[\/.](\d{4}|\d\d))?\.?(?![\d\/:]|\s*%)/iu", fn (array $m) => $this->slashed((int) $m[1], (int) $m[2], $m[3] ?? ''))) {
            return;
        }
        $this->weekday($on);
        // "the 15th"
        if ($h->day === null && ! $this->asksFor('day') && $this->any('ordinals') !== $this->never()) {
            $this->take("/{$on}(?<![\d])(\d{1,2})(?:{$this->any('ordinals')})(?![\p{L}])/iu", function (array $m) use ($h, $today): ?bool {
                [$year, $month] = Day::parts($today);
                for ($i = 0; $i < 12; $i++) {
                    [$y, $mo] = [$year + intdiv($month - 1 + $i, 12), ($month - 1 + $i) % 12 + 1];
                    if ((int) $m[1] >= 1 && (int) $m[1] <= Day::inMonth($y, $mo) && ($day = Day::make($y, $mo, (int) $m[1])) >= $today) {
                        $h->day = $day;

                        return null;
                    }
                }

                return false;
            });
        }
    }

    private function slashed(int $a, int $b, string $year): ?bool
    {
        $read = function (int $month, int $day) use ($year): ?int {
            if ($month < 1 || $month > 12 || $day < 1 || $day > Day::inMonth($year === '' ? 2028 : 2000 + (int) $year % 100, $month)) {
                return null;
            }

            return $this->next($month, $day, $year === '' ? null : 2000 + (int) $year % 100);
        };
        $first = $read($a, $b); // the month in front, as in "5/6" for May 6
        $second = $a === $b ? null : $read($b, $a);
        if ($first === null && $second === null) {
            return false;
        }
        if ($first === null || $second === null) {
            $this->heard->day = $first ?? $second;

            return null;
        }
        $picked = $this->ask("date:{$a}/{$b}/{$year}", ['m' => $this->say->dated($first), 'd' => $this->say->dated($second)]);
        $this->heard->day = $picked === null ? null : ($picked === 'm' ? $first : $second);

        return null;
    }

    private function weekday(string $on): void
    {
        $h = $this->heard;
        $today = $this->reader->today;
        $this->take("/{$on}(?:(?<next>{$this->any('next')})\s+|(?<this>{$this->any('this')})\s+)?(?<day>{$this->day()})(?![\p{L}])/iu", function (array $m) use ($h, $today): void {
            $weekday = $this->days($m['day'])[0];
            $away = ($weekday - Day::weekday($today) + 7) % 7;
            $over = $h->from !== null && $h->from <= $this->reader->minute; // today at 9 when it's noon isn't today
            if (($m['next'] ?? '') !== '') {
                // On a Wednesday, "next Friday" is in two days for some and in nine for others
                $h->day = $away === 0 ? $today + 7 : $this->pick("day:next:{$weekday}", $today + $away, $today + $away + 7);
            } elseif ($away === 0 && ($m['this'] ?? '') === '') {
                $h->day = $over ? $today + 7 : $this->pick("day:{$weekday}", $today, $today + 7);
            } else {
                $h->day = $today + $away;
            }
        });
    }

    private function place(): void
    {
        $h = $this->heard;
        if ($this->word('place') !== '') {
            $this->take("/(?<![\p{L}\d])(?i:{$this->any('place')})\s+((?:\p{Ll}{1,3}\s+)?\p{Lu}[\p{L}\d’'.&-]*(?:,?\s+(?:\p{Lu}[\p{L}\d’'.&-]*|\d+\p{L}?|\p{Ll}{1,3}(?=\s+\p{Lu})))*)/u", function (array $m) use ($h): void {
                $h->place = mb_substr(rtrim($m[1], ' ,.'), 0, 200);
            });
        }
    }

    private function title(): string
    {
        $rest = trim((string) preg_replace(['/\s+/u', '/\s+([,.;])/u', '/([,;])(?:\s*[,;])+/u'], [' ', '$1', '$1'], $this->rest));
        // "Dinner at": the word belonged to something that was taken out
        $loose = implode('|', array_filter(array_map(fn (string $w) => $this->word($w) === '' ? '' : $this->alternatives($this->word($w)), ['on', 'at', 'from', 'and', 'until', 'for'])));
        do {
            $before = $rest;
            $rest = (string) preg_replace('/^[\s,;.–-]+|[\s,;–-]+$/u', '', $rest);
            $rest = $loose === '' ? $rest : (string) preg_replace("/\s(?:{$loose})$/iu", '', $rest);
        } while ($rest !== $before);

        return mb_substr($rest, 0, 120);
    }

    // ---- questions ----------------------------------------------------------------------------------------------------------------

    /** @param  array<string, string>  $choices */
    private function ask(string $key, array $choices): ?string
    {
        if (isset($this->answers[$key], $choices[$this->answers[$key]])) {
            return $this->answers[$key];
        }
        $this->heard->asks[$key] = $choices;

        return null;
    }

    private function pick(string $key, int $first, int $second): ?int
    {
        return match ($this->ask($key, ['a' => $this->say->dated($first), 'b' => $this->say->dated($second)])) {
            'a' => $first, 'b' => $second, default => null,
        };
    }

    private function asksFor(string $what): bool
    {
        foreach (array_keys($this->heard->asks) as $key) {
            if (str_starts_with($key, $what.':')) {
                return true;
            }
        }

        return false;
    }

    // ---- words into patterns --------------------------------------------------------------------------------------------------------

    /** Takes out what fits and hands it on. When that says false, it stays where it was, and the next one is tried: "chapters 4 to 6, 8 PM". */
    private function take(string $pattern, callable $do): bool
    {
        $at = 0;
        while (preg_match($pattern, $this->rest, $m, PREG_OFFSET_CAPTURE, $at) === 1) {
            if ($do(array_map(fn (array $x) => (string) $x[0], $m)) !== false) {
                $this->rest = substr_replace($this->rest, ' ', $m[0][1], strlen($m[0][0]));

                return true;
            }
            $at = $m[0][1] + max(1, strlen($m[0][0]));
        }

        return false;
    }

    private function word(string $key): string
    {
        return is_string($this->words[$key] ?? null) ? $this->words[$key] : '';
    }

    /** "a|an|one" as a pattern, the longest first. A translator writes words, so nothing in them means anything to a pattern. */
    private function alternatives(string $words): string
    {
        $list = array_filter(array_map(trim(...), explode('|', $words)), fn (string $w) => $w !== '');
        usort($list, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return $list === [] ? $this->never() : implode('|', array_map(fn (string $w) => str_replace('\ ', '\s+', str_replace(' ', '\ ', preg_quote($w, '/'))), $list));
    }

    private function never(): string
    {
        return '(?!)';
    }

    private function any(string $key): string
    {
        return '(?:'.$this->alternatives($this->word($key)).')';
    }

    private function bounded(string $alternatives): string
    {
        return "(?<![\p{L}\d])(?:{$alternatives})(?![\p{L}\d])";
    }

    private function whole(string $key): string
    {
        return $this->bounded($this->alternatives($this->word($key)));
    }

    private function day(): string
    {
        return '(?:'.implode('|', array_map(fn (mixed $w) => $this->alternatives((string) $w), (array) ($this->words['days'] ?? []))).')';
    }

    /** "March 20th, 2027" or "20 March". The groups are named after $g. */
    private function monthDay(string $g): string
    {
        $month = implode('|', array_map(fn (mixed $w) => $this->alternatives((string) $w), (array) ($this->words['months'] ?? [])));
        $th = "(?:{$this->any('ordinals')}|\.)?";
        $year = "(?:,?\s+(?<y{$g}>20\d\d))?";

        return "(?<![\p{L}\d])(?:(?<{$g}1>{$month})\.?\s+(?<{$g}d1>\d{1,2}){$th}|(?<{$g}d2>\d{1,2}){$th}\s+(?:{$this->any('of')}\s+)?(?<{$g}2>{$month}))(?![\p{L}\d:]){$year}";
    }

    /** @param  array<int|string, string>  $m */
    private function named(array $m, string $g, ?int $from = null): ?int
    {
        $said = ($m[$g.'1'] ?? '') !== '' ? $m[$g.'1'] : ($m[$g.'2'] ?? '');
        $day = (int) (($m[$g.'d1'] ?? '') !== '' ? $m[$g.'d1'] : ($m[$g.'d2'] ?? 0));
        foreach ((array) ($this->words['months'] ?? []) as $i => $words) {
            if ($this->is($said, (string) $words)) {
                return $day < 1 || $day > Day::inMonth(($m['y'.$g] ?? '') !== '' ? (int) $m['y'.$g] : 2028, (int) $i + 1) ? null : $this->next((int) $i + 1, $day, ($m['y'.$g] ?? '') !== '' ? (int) $m['y'.$g] : null, $from);
            }
        }

        return null;
    }

    /** The next March 20 there is. A year that was written counts as it is. */
    private function next(int $month, int $day, ?int $year, ?int $from = null): ?int
    {
        if ($year !== null) {
            return $day <= Day::inMonth($year, $month) ? Day::make($year, $month, $day) : null;
        }
        $from ??= $this->reader->today;
        for ($y = Day::parts($from)[0], $i = 0; $i < 9; $i++) { // February 29 can be eight years away
            if ($day <= Day::inMonth($y + $i, $month) && ($found = Day::make($y + $i, $month, $day)) >= $from) {
                return $found;
            }
        }

        return null;
    }

    /** @return list<int> the weekdays named in a piece of text, 0 is Sunday */
    private function days(string $text): array
    {
        $found = [];
        foreach ((array) ($this->words['days'] ?? []) as $i => $words) {
            if (preg_match('/'.$this->bounded($this->alternatives((string) $words)).'/iu', $text) === 1) {
                $found[] = (int) $i;
            }
        }

        return $found === [] ? [Day::weekday($this->reader->today)] : $found;
    }

    private function is(string $said, string $words): bool
    {
        return preg_match('/^(?:'.$this->alternatives($words).')$/iu', trim($said)) === 1;
    }
}
