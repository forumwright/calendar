<?php

namespace Forumwright\Calendar\Dates;

/** What stays the same from month to month, or from year to year. */
enum By: string
{
    /** "the 16th" */
    case Date = 'date';

    /** "the third Tuesday", "the last Friday" */
    case Weekday = 'weekday';

    /** "the last day of the month" */
    case LastDay = 'last';
}
