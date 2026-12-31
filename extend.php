<?php

use Forumwright\Calendar\Admin\BringIn;
use Forumwright\Calendar\Admin\Overview;
use Forumwright\Calendar\Admin\Setup;
use Forumwright\Calendar\Going\Box;
use Forumwright\Calendar\Going\Signing;
use Forumwright\Calendar\Look\Mailed;
use Forumwright\Calendar\Making\Everybody;
use Forumwright\Calendar\Making\Form;
use Forumwright\Calendar\Making\Pictures;
use Forumwright\Calendar\Making\Quick;
use Forumwright\Calendar\May;
use Forumwright\Calendar\MembersData;
use Forumwright\Calendar\OnPage;
use Forumwright\Calendar\Pages\InGroup;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Start;
use Forumwright\Calendar\Talk\Around;
use Forumwright\Calendar\Telling\Kinds\Asked;
use Forumwright\Calendar\Telling\Kinds\Changed;
use Forumwright\Calendar\Telling\Kinds\Fresh;
use Forumwright\Calendar\Telling\Kinds\Hosts;
use Forumwright\Calendar\Telling\Kinds\Place;
use Forumwright\Calendar\Telling\Kinds\Reminder;
use Forumwright\Calendar\Telling\Telling;
use Forumwright\Calendar\Upcoming;
use Forumwright\Extend\Admin;
use Forumwright\Extend\Block;
use Forumwright\Extend\Group as GroupTab;
use Forumwright\Extend\Livewire;
use Forumwright\Extend\Locales;
use Forumwright\Extend\Menu;
use Forumwright\Extend\Notification;
use Forumwright\Extend\Permission;
use Forumwright\Extend\PersonalData;
use Forumwright\Extend\Routes;
use Forumwright\Extend\Schedule;
use Forumwright\Extend\Settings;
use Forumwright\Extend\View;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Settings\Settings as SiteSettings;
use Illuminate\Console\Scheduling\Schedule as Scheduler;

$open = require __DIR__.'/resources/lang/en/door.php';

return [
    new Start,

    // These two have no session, so the door of a closed community can't know who asks, members neither. In the files there's nothing about anybody, and the feed
    // asks the door itself. The feed for everybody (calendar.feed.open) isn't here: it's closed with the community.
    (new Routes('web'))->file(__DIR__.'/routes.php')
        ->openWhenClosed('calendar.file', $open['files'], beforeOpening: true)
        ->openWhenClosed('calendar.feed', $open['feed'], beforeOpening: true),

    (new View)->namespace('calendar', __DIR__.'/resources/views')->icons('calendar', [
        'repeat' => 'M17 3l3 3-3 3M20 6H8a4 4 0 0 0-4 4v1M7 21l-3-3 3-3M4 18h12a4 4 0 0 0 4-4v-1',
        'ban' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM5.6 5.6l12.8 12.8',
        'follow' => 'M4 10h16M8 3v4M16 3v4M6 5h12a2 2 0 0 1 2 2v4M4 7v11a2 2 0 0 0 2 2h5M15 21v-2.500a2.500 2.500 0 0 0-2.500-2.500M20 21v-2.500a7.500 7.500 0 0 0-7.500-7.500',
        'hourglass' => 'M7 3h10M7 21h10M8 3c0 5 8 5 8 9s-8 4-8 9M16 3c0 5-8 5-8 9s8 4 8 9',
    ])
        ->slot('layout.head', fn () => OnPage::clock())
        ->slot('discussion.card.badges', fn (array $about) => app(Around::class)->chip($about['post']))
        ->slot('thread.top', fn (array $about) => app(Around::class)->top($about['post']))
        ->slot('settings.notifications.top', 'calendar::telling.settings')
        ->slot('group.manage', 'calendar::group-switch'),

    new Locales(__DIR__.'/resources/lang', 'calendar'),

    (new Livewire)
        ->component('forumwright-calendar-quick', Quick::class)
        ->component('forumwright-calendar-everybody', Everybody::class)
        ->component('forumwright-calendar-form', Form::class)
        ->component('forumwright-calendar-people', Box::class),

    (new Admin)->page(Overview::class)->page(BringIn::class)->page(Setup::class),

    (new Block)->add(OnPage::class),

    (new Permission)
        ->add(May::ADD, 'Add events to the calendar', 'For everybody to see, right away. Whoever runs a group can always add events for that group.', section: 'Their own content')
        ->add(May::SUGGEST, 'Suggest events for the calendar', 'They wait until somebody who can change everybody’s events has looked at them.', section: 'Their own content')
        ->add(May::MANAGE, 'Change and cancel everybody’s events', 'Also those of groups they can open, and saying yes or no to what members suggest.', section: 'Looking after others')
        ->add(May::SETUP, 'Set up the calendar', 'Categories, settings, and bringing in events from a file. In the admin.', section: 'Running the site'),

    (new Settings)
        ->default('forumwright-calendar.guests', true)
        ->default('forumwright-calendar.menu', true)
        ->default('forumwright-calendar.week_start', null)
        ->default('forumwright-calendar.people', 'members'), // who reads who's coming: everybody, members, going, hosts

    (new PersonalData)->declare(MembersData::declare(...)),

    new MembersData,

    (new Schedule)->add(function (Scheduler $schedule) {
        $schedule->call(function (): void {
            app(Upcoming::class)->run();
            app(Telling::class)->run();
        })
            ->everyMinute()
            ->name('forumwright-calendar')
            ->withoutOverlapping(3); // a run takes seconds; killed, it's free again after three minutes
        $schedule->call(fn () => app(Signing::class)->sweep())->hourly()->name('forumwright-calendar-left')->withoutOverlapping(30);
        $schedule->call(function (): void {
            Pictures::sweep();
            app(Mailed::class)->sweep();
        })->daily()->name('forumwright-calendar-pictures')->withoutOverlapping(30);
    }),

    (new Menu)->link('calendar::messages.title', route: 'calendar.index', when: fn (?User $reader): bool => app(SiteSettings::class)->get('forumwright-calendar.menu', true) && app(Seen::class)->open($reader)),

    (new Notification)
        ->kind('reminder', label: 'calendar::tell.kinds.reminder.0', lines: Reminder::class, help: 'calendar::tell.kinds.reminder.1', icon: 'clock', color: '#2b59c3', soon: true)
        ->kind('changed', label: 'calendar::tell.kinds.changed.0', lines: Changed::class, help: 'calendar::tell.kinds.changed.1', icon: 'calendar:repeat', color: '#ad4f08', soon: true)
        ->kind('place', label: 'calendar::tell.kinds.place.0', lines: Place::class, help: 'calendar::tell.kinds.place.1', icon: 'check', color: '#17753a', soon: true)
        ->kind('asked', label: 'calendar::tell.kinds.asked.0', lines: Asked::class, help: 'calendar::tell.kinds.asked.1', icon: 'calendar', color: '#6b3fd4')
        ->kind('new', label: 'calendar::tell.kinds.new.0', lines: Fresh::class, help: 'calendar::tell.kinds.new.1', icon: 'calendar', color: '#0a746c', email: false, push: false)
        ->kind('hosts', label: 'calendar::tell.kinds.hosts.0', lines: Hosts::class, help: 'calendar::tell.kinds.hosts.1', icon: 'users', color: '#4c566a', email: false, push: false),

    (new GroupTab)->tab(InGroup::TAB, label: 'calendar::group.tab', view: 'calendar::group', help: 'calendar::group.help',
        count: fn (Group $group, ?User $reader): int => app(InGroup::class)->count($group),
        when: fn (Group $group, ?User $reader): bool => app(Seen::class)->open($reader)),
];
