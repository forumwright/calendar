<?php

namespace Forumwright\Calendar\Sources;

use DateTimeInterface;
use InvalidArgumentException;

/** One date of a Source. */
final readonly class Entry
{
    /**
     * @param  string  $url  where a tap leads: an address on this site ("/courses/…") or a whole one
     * @param  bool  $yours  it's one of this reader's own plans, so it's under "I'm going" and can be "Next for you"
     */
    private function __construct(
        public string $title, public string $url, public ?DateTimeInterface $start, public ?DateTimeInterface $end, public ?string $day, public int $days,
        public ?string $place, public bool $online, public bool $yours, public bool $canceled,
    ) {
        if (trim($title) === '' || preg_match('~^(https?://|/(?!/))~i', $url) !== 1) {
            throw new InvalidArgumentException('A date needs a title, and an address that begins with / or https://.');
        }
    }

    /** From one moment to another. Everybody reads it on their own clock. */
    public static function at(string $title, string $url, DateTimeInterface $start, DateTimeInterface $end, ?string $place = null, bool $online = false, bool $yours = false, bool $canceled = false): self
    {
        if ($end <= $start) {
            throw new InvalidArgumentException('"'.$title.'" has to end after it begins.');
        }

        return new self($title, $url, $start, $end, null, 0, $place, $online, $yours, $canceled);
    }

    /** Whole days, the same ones for everybody: a deadline, a week of something. $day is "2027-03-16". */
    public static function days(string $title, string $url, string $day, int $days = 1, ?string $place = null, bool $online = false, bool $yours = false, bool $canceled = false): self
    {
        if (preg_match('/^\d{4}-\d\d-\d\d$/D', $day) !== 1 || $days < 1) {
            throw new InvalidArgumentException('"'.$title.'" needs a day such as 2027-03-16.');
        }

        return new self($title, $url, null, null, $day, $days, $place, $online, $yours, $canceled);
    }
}
