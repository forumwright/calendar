<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Day;
use InvalidArgumentException;

/** "This one and all later ones" can't begin before the date that stays in front of them. */
final class TooEarly extends InvalidArgumentException
{
    /** @param  int  $before  the date that's in the way */
    public function __construct(public readonly int $before)
    {
        parent::__construct('The date before is '.Day::text($before).'.');
    }
}
