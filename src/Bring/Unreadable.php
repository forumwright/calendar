<?php

namespace Forumwright\Calendar\Bring;

use RuntimeException;

/** Something in a file that the calendar can't take. It says why, and the rest of the file comes in all the same. */
final class Unreadable extends RuntimeException
{
    public const WHY = [
        'file' => 'This isn’t a calendar file. They end in .ics.',
        'start' => 'It says no day that a calendar knows.',
        'rule' => 'It repeats in a way this calendar doesn’t know.',
        'gaps' => 'Too many of its dates are left out or added.',
        'long' => 'It’s longer than 62 days.',
        'zone' => 'It’s in a time zone nobody knows.',
    ];

    public function __construct(public readonly string $why)
    {
        parent::__construct(self::WHY[$why]);
    }
}
