<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Dates\Rule;
use Forumwright\Calendar\Dates\When;

/** What was understood of a sentence. All of it is shown before anything is saved. */
final class Heard
{
    public string $title = '';

    public ?int $day = null;

    /** The last day, when several were named: "March 20 to 22". */
    public ?int $until = null;

    /** Minutes since midnight; null: whole days. */
    public ?int $from = null;

    /** More than 1440 is the next day. */
    public ?int $to = null;

    public ?Rule $rule = null;

    public ?int $ends = null;

    public ?int $times = null;

    /** "max 30 people" */
    public ?int $places = null;

    public bool $online = false;

    public ?string $link = null;

    public ?string $place = null;

    /**
     * Where it could be one thing or another: a key that says what was written, and the choices. It never picks one itself.
     *
     * @var array<string, array<string, string>>
     */
    public array $asks = [];

    public function isReady(): bool
    {
        return $this->title !== '' && $this->day !== null && $this->asks === [];
    }

    public function when(string $zone): ?When
    {
        if ($this->day === null) {
            return null;
        }
        $when = $this->from === null
            ? When::whole($this->day, max(1, min(When::LONGEST, ($this->until ?? $this->day) - $this->day + 1)), $this->rule)
            : When::timed($this->day, $this->from, (int) $this->to, $zone, $this->rule);

        return match (true) {
            $this->rule === null => $when,
            $this->times !== null => $when->times($this->times),
            $this->ends !== null => $when->until($this->ends),
            default => $when,
        };
    }
}
