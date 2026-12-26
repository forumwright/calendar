<?php

/*
 * The words the calendar understands in "Pizza night Friday 7 PM, every other week".
 *
 * To translate: write what people really type, several words for one thing with | between them. Big and small letters don't
 * matter. Leave out what your language doesn't have ('' is fine). A language without this file gets the ordinary form.
 */
return [
    'days' => ['sunday|sun', 'monday|mon', 'tuesday|tues|tue', 'wednesday|wed', 'thursday|thurs|thur|thu', 'friday|fri', 'saturday|sat'],
    // Said like this it's every week: "Tuesdays at 7"
    'every_days' => ['sundays', 'mondays', 'tuesdays', 'wednesdays', 'thursdays', 'fridays', 'saturdays'],
    'months' => ['january|jan', 'february|feb', 'march|mar', 'april|apr', 'may', 'june|jun', 'july|jul', 'august|aug', 'september|sept|sep', 'october|oct', 'november|nov', 'december|dec'],

    'today' => 'today',
    'tonight' => 'tonight|this evening',
    'tomorrow' => 'tomorrow',
    'this' => 'this|this coming',
    'next' => 'next',
    'noon' => 'noon|midday',
    'midnight' => 'midnight',

    // Behind an hour. Leave both empty where nobody says it: hours then go to 24, and a bare 7 is seven in the morning
    'am' => 'am|a.m.|a.m',
    'pm' => 'pm|p.m.|p.m',

    // Between and in front of days and times: "from 7 to 9", "on March 20 at 7"
    'from' => 'from',
    'to' => 'to|until|till|-|–',
    'at' => 'at|@',
    'on' => 'on',
    'the' => 'the',
    'and' => 'and|&',
    'of' => 'of|of the',

    // Behind a day's number: "March 20th"
    'ordinals' => 'st|nd|rd|th',

    'every' => 'every|each',
    'other' => 'other|second|2nd',
    'units' => ['day' => 'day|days', 'week' => 'week|weeks', 'month' => 'month|months', 'year' => 'year|years'],
    'repeats' => ['day' => 'daily', 'week' => 'weekly', 'month' => 'monthly', 'year' => 'yearly|annually'],
    'weekday' => 'weekday|weekdays',
    'nth' => [1 => 'first|1st', 2 => 'second|2nd', 3 => 'third|3rd', 4 => 'fourth|4th', 5 => 'fifth|5th', -1 => 'last'],
    'until' => 'until|till|through',
    'times' => 'times',

    'for' => 'for',
    'half_hour' => 'half an hour',
    'one' => 'a|an|one',
    'hours' => 'hour|hours|hrs|hr|h',
    'minutes' => 'minutes|minute|mins|min',

    // How many can come: "max 30 people", "up to 12 people", "30 places"
    'max' => 'max|max.|maximum|limit|limited to',
    'up_to' => 'up to|at most',
    'people' => 'people|persons|places|seats|spots',

    'online' => 'online',
    // In front of a place, which begins with a capital letter: "at Lakeside Park"
    'place' => 'at|in',

    // Shown below the line, to try
    'examples' => ['Pizza night Friday 7 PM, every other week', 'Office hours every Tuesday 5 to 6 PM online', 'Picnic March 20 at Lakeside Park, max 30 people'],
];
