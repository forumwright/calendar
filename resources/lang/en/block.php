<?php

// The block for the page builder
return [
    'layouts' => ['cards' => 'Cards', 'compact' => 'List'],
    'heading' => 'Heading',
    'line' => 'A line under it',
    'which' => 'What it shows',
    'whiches' => ['all' => 'Everything', 'some' => 'Some categories', 'group' => 'One group'],
    'categories' => 'Which categories',
    'group' => 'Which group (only people who can open it see its events)',
    'count' => 'How many',
    'repeats' => 'Every date of events that repeat',
    'link' => 'A link to the calendar',
    'all' => 'All events',
    'start_line' => 'Come along. Every time is on your own clock.',
    'empty' => [
        'none' => 'Nothing is coming up here yet, so visitors see nothing.',
        'pick' => 'Pick at least one category beside this. Until then visitors see nothing here.',
        'pick_group' => 'Pick a group beside this. Until then visitors see nothing here.',
        'group' => 'These visitors can’t open that group, so they see nothing here.',
        'guests' => 'Guests can’t open your calendar, so they see nothing here. Members do.',
        'members' => 'Not every member can open your calendar. This block is the same for all of them, so they see nothing here.',
    ],
];
