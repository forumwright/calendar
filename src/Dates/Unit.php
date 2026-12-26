<?php

namespace Forumwright\Calendar\Dates;

/** Every … */
enum Unit: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
}
