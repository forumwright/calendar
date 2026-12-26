<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Dates\Day;

/** Where in the calendar somebody is: which view, which day, and what's left out. All of it stands in the address. */
final readonly class Spot
{
    public const VIEWS = ['month', 'week', 'day', 'list', 'year'];

    /** The calendar has no end, but its addresses do: a search engine would follow "next" forever. */
    public const FIRST = 1970;

    public const LAST = 2199;

    /** How many days the list shows at once. */
    public const LISTED = 45;

    /**
     * @param  int  $day  a day in what's shown; for the list, its first one
     * @param  int|null  $picked  the day that's chosen in a month on a phone
     * @param  ''|'mine'|'groups'  $only  only what the reader goes to, or only events of their groups
     * @param  list<int>  $off  categories that are switched off
     */
    public function __construct(
        public string $view,
        public int $day,
        public ?int $picked = null,
        public string $only = '',
        public array $off = [],
        public string $search = '',
    ) {}

    /** "2027", "2027-03" or "2027-03-16" as a day, or null when there's no such one. */
    public static function read(string $on): ?int
    {
        if (preg_match('/^(\d{4})(?:-(\d\d)(?:-(\d\d))?)?$/D', $on, $m) !== 1 || $m[1] < self::FIRST || $m[1] > self::LAST || ! checkdate((int) ($m[2] ?? 1), (int) ($m[3] ?? 1), (int) $m[1])) {
            return null;
        }

        return Day::make((int) $m[1], (int) ($m[2] ?? 1), (int) ($m[3] ?? 1));
    }

    public function url(): string
    {
        $on = substr(Day::text($this->day), 0, ['year' => 4, 'month' => 7][$this->view] ?? 10);

        return route('calendar.view', array_filter([
            'view' => $this->view, 'on' => $on,
            'day' => $this->picked === null ? null : Day::text($this->picked),
            'only' => $this->only === '' ? null : $this->only,
            'off' => $this->off === [] ? null : implode('.', $this->off),
            'q' => $this->search === '' ? null : $this->search,
        ], fn (?string $v) => $v !== null));
    }

    /** @param  string  $view  another view of the same day */
    public function to(string $view, ?int $day = null): self
    {
        return new self($view, $day ?? $this->day, null, $this->only, $this->off, $view === 'list' ? $this->search : '');
    }

    public function pick(int $day): self
    {
        return new self($this->view, $this->day, $day, $this->only, $this->off, $this->search);
    }

    /** @param  ''|'mine'|'groups'  $which */
    public function only(string $which): self
    {
        return new self($this->view, $this->day, $this->picked, $which, $this->off, $this->search);
    }

    public function without(int $category): self
    {
        $off = in_array($category, $this->off, true) ? array_values(array_diff($this->off, [$category])) : [...$this->off, $category];
        sort($off);

        return new self($this->view, $this->day, $this->picked, $this->only, $off, $this->search);
    }

    /** One further, or one back. Null where the calendar's addresses end. */
    public function step(int $by): ?self
    {
        [$year, $month] = Day::parts($this->day);
        $day = match ($this->view) {
            'year' => Day::make($year + $by, 1, 1),
            'month' => Day::make($year + intdiv($month - 1 + $by + 1200, 12) - 100, ($month - 1 + $by + 1200) % 12 + 1, 1),
            'week' => $this->day + 7 * $by,
            'list' => $this->day + self::LISTED * $by,
            default => $this->day + $by,
        };
        $lands = Day::parts($day)[0];

        return $lands < self::FIRST || $lands > self::LAST ? null : $this->to($this->view, $day)->search($this->search);
    }

    public function search(string $words): self
    {
        return new self($this->view, $this->day, $this->picked, $this->only, $this->off, $words);
    }
}
