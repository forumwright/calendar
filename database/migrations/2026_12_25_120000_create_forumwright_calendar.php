<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Can be cut off anywhere and run again, and never takes away anybody's events. Moments are "datetime" and not "timestamp": those end in 2038 on MySQL and MariaDB.
 */
return new class extends Migration
{
    /** By which columns our own tables are known. */
    private const OURS = [
        'forumwright_calendar_categories' => ['name', 'color', 'art', 'position'],
        'forumwright_calendar_files' => ['name', 'user_id', 'at'],
        'forumwright_calendar_events' => ['title', 'group_id', 'needs_host_at', 'asked_at', 'changed_at', 'next_until'],
        'forumwright_calendar_hosts' => ['event_id', 'user_id', 'position'],
        'forumwright_calendar_times' => ['event_id', 'first_on', 'last_on', 'from_minute', 'week_start'],
        'forumwright_calendar_dates' => ['event_id', 'day', 'moved_on', 'moved_over_on'],
        'forumwright_calendar_regulars' => ['event_id', 'user_id', 'since', 'until', 'turn'],
        'forumwright_calendar_answers' => ['event_id', 'day', 'user_id', 'answer', 'regular'],
        'forumwright_calendar_feeds' => ['user_id', 'what', 'secret', 'mark'],
        'forumwright_calendar_members' => ['user_id', 'remind', 'new_events'],
        'forumwright_calendar_reminds' => ['event_id', 'user_id', 'remind'],
        'forumwright_calendar_sent' => ['event_id', 'starts_at', 'lead', 'upto'],
        'forumwright_calendar_news' => ['event_id', 'what', 'day', 'last_day', 'upto'],
        'forumwright_calendar_news_people' => ['news_id', 'user_id'],
        'forumwright_calendar_groups' => ['group_id'],
        'forumwright_calendar_thanks' => ['event_id', 'day', 'user_id'],
    ];

    public function up(): void
    {
        $this->clear();

        Schema::create('forumwright_calendar_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->char('color', 7);
            $t->string('art', 12); // the drawing for events that bring no picture
            $t->boolean('signup')->default(true); // whether a new one begins with signing up
            $t->unsignedSmallInteger('position')->default(0);
        });

        // A file somebody brought events in from
        Schema::create('forumwright_calendar_files', function (Blueprint $t) {
            $t->id();
            $t->string('name', 190)->unique();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('at');
        });

        // What it is. When it is stands in the next table: an event has several times once "this and all later ones" changed.
        Schema::create('forumwright_calendar_events', function (Blueprint $t) {
            $t->id();
            $t->string('title', 120);
            $t->string('line', 200)->nullable(); // one sentence, shown large
            $t->mediumText('body')->nullable();
            $t->string('art', 12)->nullable(); // one of our drawings; empty: the category's
            $t->string('picture', 40)->nullable(); // their own instead, see Pictures
            $t->boolean('draft')->default(false); // only its hosts see it
            $t->dateTime('asked_at')->nullable()->index(); // a draft that waits for the team's yes, see Waiting
            $t->string('refused', 500)->nullable(); // or got a no, and why
            // Changed since the team's yes by somebody who can only suggest: when, by whom, and what ("title,link")
            $t->dateTime('changed_at')->nullable()->index();
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('changed_what', 60)->nullable();
            $t->foreignId('category_id')->nullable()->constrained('forumwright_calendar_categories')->nullOnDelete();
            // A group that's deleted takes its events along. Never "set null" here: a private event would be open to everybody.
            $t->foreignId('group_id')->nullable()->constrained('groups')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // who made it; who runs it is in hosts
            $t->dateTime('needs_host_at')->nullable(); // its last host left: the team, or whoever runs the group, has to look after it
            $t->dateTime('canceled_at')->nullable();
            $t->foreignId('canceled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('canceled_why', 500)->nullable();
            // Signing up. It counts for each date by itself.
            $t->boolean('signup')->default(true);
            $t->unsignedSmallInteger('places')->nullable(); // empty: no limit
            $t->unsignedTinyInteger('guests')->default(0); // how many each may bring; they count
            $t->unsignedSmallInteger('closes')->nullable(); // minutes before it begins; empty: until it's over
            $t->boolean('waits')->default(true); // a waiting list once it's full
            $t->string('signup_for', 5)->default('all'); // all: whoever sees it, group: only that one, hosts: only whom they add
            $t->foreignId('signup_group_id')->nullable()->constrained('groups')->nullOnDelete(); // a group that's gone lets nobody in, see May
            $t->unsignedInteger('turn')->default(0); // the last number that was given out, for who came first
            // Where people talk about it: a discussion of Forumwright's, opened once everybody can see the event. It stays when the event goes.
            $t->foreignId('post_id')->nullable()->unique()->constrained('posts')->nullOnDelete();
            $t->boolean('talk')->default(false); // a draft: open one when it's published
            $t->foreignId('tag_id')->nullable()->constrained('tags')->nullOnDelete(); // and under which tag
            // From a file: its mark there, so the same file again doubles nothing, and what the file said the last time.
            $t->char('came', 64)->nullable()->unique();
            $t->char('came_print', 32)->nullable();
            $t->foreignId('file_id')->nullable()->constrained('forumwright_calendar_files')->nullOnDelete();
            // Its next date, or the one that's on right now: so "coming up" is one question over an index.
            $t->dateTime('next_at')->nullable();
            $t->dateTime('next_until')->nullable();
            $t->timestamps();
            $t->index(['next_until', 'next_at']);
        });

        Schema::create('forumwright_calendar_hosts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedTinyInteger('position')->default(0);
            $t->unique(['event_id', 'user_id']);
        });

        // Groups in which everybody may add events, and not only whoever runs them
        Schema::create('forumwright_calendar_groups', function (Blueprint $t) {
            $t->foreignId('group_id')->primary()->constrained('groups')->cascadeOnDelete();
        });

        // When and where, from one day to another. The parts of one event follow each other and never overlap.
        Schema::create('forumwright_calendar_times', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->date('first_on');
            $t->date('last_on'); // the last day the rule may fall on; 9999-12-31: it goes on
            $t->date('over_on'); // the last day anything of it happens
            $t->unsignedSmallInteger('from_minute')->nullable(); // what the clock on the wall shows; empty: whole days
            $t->unsignedMediumInteger('to_minute')->nullable(); // more than 1440: the next day
            $t->unsignedTinyInteger('days')->default(1); // for whole days
            $t->string('zone', 64)->nullable();
            $t->string('unit', 5)->nullable(); // Unit; empty: once
            $t->unsignedSmallInteger('every')->default(1);
            $t->unsignedTinyInteger('weekdays')->default(0); // one bit for each, Sunday is 1
            $t->string('by', 7)->nullable(); // By
            $t->tinyInteger('nth')->nullable();
            $t->unsignedTinyInteger('week_start')->default(1);
            $t->unsignedSmallInteger('count')->nullable(); // "8 times", as it was typed; last_on is what counts
            $t->string('title', 120)->nullable(); // only when these dates have another one
            $this->where($t);
            $t->dateTime('canceled_at')->nullable();
            $t->foreignId('canceled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('canceled_why', 500)->nullable();
            $t->unique(['event_id', 'first_on']);
            $t->index(['over_on', 'first_on']);
        });

        // One date of a repeating event, once something happens to it. All others are only worked out.
        Schema::create('forumwright_calendar_dates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->date('day'); // the one the rule gives; it stays this date's name, wherever it's moved
            $t->date('moved_on')->nullable(); // empty: it's when the rule says. Otherwise the whole "when" is here
            $t->date('moved_over_on')->nullable();
            $t->unsignedSmallInteger('from_minute')->nullable();
            $t->unsignedMediumInteger('to_minute')->nullable();
            $t->unsignedTinyInteger('days')->default(1);
            $t->string('zone', 64)->nullable();
            $t->string('title', 120)->nullable();
            $this->where($t);
            $t->dateTime('canceled_at')->nullable();
            $t->foreignId('canceled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('canceled_why', 500)->nullable();
            $t->unique(['event_id', 'day']);
            $t->index(['moved_over_on', 'moved_on']);
        });

        // "Every Tuesday": somebody who's going on all dates from one day to another. An event can go on forever, so there's one row and
        // not one for each date. When their place changes, the row ends and a new one begins: what has been stays as it was.
        Schema::create('forumwright_calendar_regulars', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->date('since');
            $t->date('until'); // 9999-12-31: it goes on
            $this->place($t);
            $t->unique(['event_id', 'user_id', 'since']);
            $t->index(['user_id', 'until']);
        });

        // What somebody said about one date. It counts more than "every Tuesday".
        Schema::create('forumwright_calendar_answers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->date('day'); // the date's name, as in dates
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('answer', 5); // Answer: going, maybe or no
            $t->boolean('regular')->default(false); // not said for this date: they come every time, and only here their place is another one
            $t->unsignedBigInteger('said_by')->nullable(); // the host who put them on the list, or took them off; empty: it's their own word
            $this->place($t);
            $t->unique(['event_id', 'day', 'user_id']);
            $t->index(['user_id', 'day']);
        });

        // Where a member's own calendar program finds what they see here
        Schema::create('forumwright_calendar_feeds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('what', 4); // mine or all
            $t->text('secret'); // encrypted: only to show it to them again
            $t->char('mark', 64)->unique(); // and by this it's found
            $t->dateTime('made_at');
            $t->dateTime('asked_at')->nullable(); // the last day a program asked for it
            $t->unique(['user_id', 'what']);
        });

        // When somebody wants to be reminded (minutes before: "1440,60"), and whether they hear about new events
        Schema::create('forumwright_calendar_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->string('remind', 30)->nullable(); // empty: they never chose. "": never
            $t->boolean('new_events')->default(false)->index();
        });

        // The same for one event
        Schema::create('forumwright_calendar_reminds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('remind', 30);
            $t->unique(['event_id', 'user_id']);
        });

        // Which reminders are out, and how far: by the moment it begins, so a date that moves is reminded of again
        Schema::create('forumwright_calendar_sent', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->dateTime('starts_at')->index();
            $t->unsignedSmallInteger('lead'); // minutes before; 0: the question to whoever was added and hasn't answered
            $t->unsignedBigInteger('upto')->default(0); // up to which member
            $t->boolean('done')->default(false);
            $t->unique(['event_id', 'starts_at', 'lead']);
        });

        // What people still have to hear about an event, see Telling\News. A row goes once everybody has; what a host wrote stays
        Schema::create('forumwright_calendar_news', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->string('what', 8);
            $t->date('day');
            $t->date('last_day'); // 9999-12-31: that one and all later ones
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('text', 500)->nullable();
            $t->unsignedBigInteger('upto')->default(0); // up to which member
            $t->boolean('done')->default(false);
            $t->dateTime('at');
            $t->index(['done', 'at']);
        });

        Schema::create('forumwright_calendar_news_people', function (Blueprint $t) {
            $t->id();
            $t->foreignId('news_id')->constrained('forumwright_calendar_news')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unique(['news_id', 'user_id']);
        });

        // "Thank the hosts", once for each date
        Schema::create('forumwright_calendar_thanks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('forumwright_calendar_events')->cascadeOnDelete();
            $t->date('day');
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unique(['event_id', 'day', 'user_id']);
        });
    }

    /**
     * Tables from a run that was cut off are made again from the start: they can miss an index, and nothing is in them yet. One
     * with something in it, or with other columns, isn't from such a run: the site lost its list of migrations, or shares its
     * database. Then nothing is touched, not even the empty ones beside it.
     */
    private function clear(): void
    {
        $there = array_filter(array_keys(self::OURS), Schema::hasTable(...));
        foreach ($there as $table) {
            $rows = Schema::hasColumns($table, self::OURS[$table]) ? DB::table($table)->count() : null;
            if ($rows !== 0) {
                throw new RuntimeException('This database already has a table called '.DB::getTablePrefix().$table.($rows === null ? ' that isn’t the calendar’s' : ' with '.$rows.' '.($rows === 1 ? 'row' : 'rows').' in it').'. Nothing was changed.');
            }
        }
        array_map(Schema::drop(...), array_reverse($there));
    }

    /** A place, or one on the waiting list. Whoever has one keeps it, whatever others do: that's why it's kept and not worked out. */
    private function place(Blueprint $t): void
    {
        $t->unsignedTinyInteger('guests')->default(0);
        $t->boolean('waiting')->default(false);
        $t->unsignedInteger('turn')->default(0); // who came first
        $t->dateTime('up_at')->nullable(); // moved up from the waiting list
        $t->dateTime('at');
    }

    /** The meeting's link is only for people who are going, from the start. The exact address can be too: somebody's kitchen is somebody's home. */
    private function where(Blueprint $t): void
    {
        $t->string('place', 200)->nullable(); // the whole address
        $t->string('area', 120)->nullable(); // what everybody may read when the address is only for people who are going: the town
        $t->boolean('place_hidden')->nullable();
        $t->boolean('online')->nullable(); // also while there's no link yet
        $t->string('link', 1000)->nullable();
        $t->boolean('link_hidden')->nullable();
    }

    public function down(): void
    {
        Schema::dropIfExists('forumwright_calendar_groups');
        Schema::dropIfExists('forumwright_calendar_thanks');
        Schema::dropIfExists('forumwright_calendar_news_people');
        Schema::dropIfExists('forumwright_calendar_news');
        Schema::dropIfExists('forumwright_calendar_sent');
        Schema::dropIfExists('forumwright_calendar_reminds');
        Schema::dropIfExists('forumwright_calendar_members');
        Schema::dropIfExists('forumwright_calendar_feeds');
        Schema::dropIfExists('forumwright_calendar_answers');
        Schema::dropIfExists('forumwright_calendar_regulars');
        Schema::dropIfExists('forumwright_calendar_dates');
        Schema::dropIfExists('forumwright_calendar_times');
        Schema::dropIfExists('forumwright_calendar_hosts');
        Schema::dropIfExists('forumwright_calendar_events');
        Schema::dropIfExists('forumwright_calendar_files');
        Schema::dropIfExists('forumwright_calendar_categories');
    }
};
