<?php

namespace Forumwright\Calendar\Sources;

use Carbon\CarbonImmutable;
use Forumwright\Models\User;

/**
 * Dates from another extension: live lessons, matches, deadlines. They stay its own. The calendar shows them beside its events, and
 * whoever taps one goes to the address it gives.
 *
 * For extensions: this and Entry stay as they are within a major version.
 */
interface Source
{
    /**
     * What this reader may see between two moments, also when it began before or ends after. It's asked two or three times for a page:
     * for the days that are shown, for the next two weeks, and for a small month. A year at a glance asks for all of it. Make a fixed
     * number of queries, however many dates there are. The calendar takes the first 500, and keeps none of it for the next reader.
     * Its block on built pages is drawn for many at once: it asks as a guest, and that drawing is kept for a minute.
     *
     * @param  CarbonImmutable  $from  midnight before the reader's first day, in their zone
     * @param  CarbonImmutable  $to  midnight after their last one
     * @param  User|null  $reader  null: a guest
     * @return iterable<Entry>
     */
    public function dates(CarbonImmutable $from, CarbonImmutable $to, ?User $reader): iterable;
}
