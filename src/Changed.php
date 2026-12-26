<?php

namespace Forumwright\Calendar;

/** What became of the dates that something had happened to, when the others changed around them. */
final readonly class Changed
{
    /**
     * @param  array<int, int>  $renamed  day => day: the third Tuesday is the third Wednesday now. For everything that's kept by a date's name, such as who's going
     * @param  list<int>  $gone  days that have no date anymore
     * @param  list<int>  $kept  days that had been moved by themselves, and stay where they were put
     * @param  int  $lost  how many people had signed up for days that are gone
     */
    public function __construct(public array $renamed = [], public array $gone = [], public array $kept = [], public int $lost = 0) {}
}
