<?php

namespace Forumwright\Calendar\Bring;

use Forumwright\Calendar\Dates\When;

/** One event of a file, as the calendar keeps events. */
final readonly class Found
{
    /**
     * @param  string  $uid  the file's own mark for it, which stays the same in the next file
     * @param  list<When>  $parts  in order: a repeating event has more than one where dates are left out or added
     * @param  array<int, array{when: When|null, title: string|null, place: string|null, canceled: bool}>  $dates  those that differ, by the day the rule gives
     */
    public function __construct(
        public string $uid,
        public string $title,
        public ?string $line,
        public ?string $body,
        public ?string $place,
        public ?string $link,
        public bool $canceled,
        public array $parts,
        public array $dates,
    ) {}

    /** What it's looked up by. The marks of some programs are longer than a database can look up. */
    public function key(): string
    {
        return hash('sha256', $this->uid);
    }

    /** Changes when anything about it does. */
    public function print(): string
    {
        return hash('xxh128', serialize([$this->title, $this->line, $this->body, $this->place, $this->link, $this->canceled, $this->parts, $this->dates]));
    }
}
