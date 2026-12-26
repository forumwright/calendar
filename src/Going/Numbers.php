<?php

namespace Forumwright\Calendar\Going;

/** How many come to one date. */
final readonly class Numbers
{
    /**
     * @param  int  $going  with whoever they bring
     * @param  int  $waiting  members, without their guests
     */
    public function __construct(public int $going = 0, public int $waiting = 0, public int $maybe = 0) {}
}
