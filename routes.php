<?php

use Forumwright\Calendar\Feed\Address;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\Pages\CalendarController;
use Forumwright\Calendar\Pages\EventController;
use Forumwright\Calendar\Pages\FeedController;
use Forumwright\Calendar\Pages\FilesController;
use Forumwright\Calendar\Pages\GoingController;
use Forumwright\Calendar\Pages\HostController;
use Forumwright\Calendar\Pages\TellingController;
use Illuminate\Support\Facades\Route;

$day = '\d{4}-\d{2}-\d{2}';

Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
Route::get('/calendar/files/{what}/{mark}', FilesController::class)->whereIn('what', ['look', 'times', 'script'])->where('mark', '[0-9a-f]+')
    ->withoutMiddleware('web') // the same for everybody: no session, no cookie, nothing a cache could hand to somebody else
    ->name('calendar.file');
// A calendar program has no session, and gets no cookie.
Route::withoutMiddleware('web')->group(function () {
    Route::get('/calendar/feed/{what}/{secret}', [FeedController::class, 'secret'])->whereIn('what', Address::WHAT)->where('secret', '[A-Za-z0-9]{40}')->name('calendar.feed');
    Route::get('/calendar/feed/{which}', [FeedController::class, 'open'])->where('which', 'everything|[0-9]+(-[^/]*)?')->middleware('throttle:120,1,forumwright-calendar-feed')->name('calendar.feed.open');
});
Route::get('/calendar/subscribe', [FeedController::class, 'subscribe'])->name('calendar.subscribe');
Route::get('/calendar/{event}/{day}/file', [FeedController::class, 'file'])->whereNumber('event')->where('day', $day)->name('calendar.ics');
Route::get('/calendar/short/{event}/{day}', [CalendarController::class, 'short'])->whereNumber('event')->where('day', $day)->middleware('throttle:240,1,forumwright-calendar-short')->name('calendar.short');
Route::get('/calendar/all/{on}', [CalendarController::class, 'all'])->where('on', $day)->middleware('throttle:240,1,forumwright-calendar-short')->name('calendar.all');
Route::get('/calendar/{event}/{day}/people', [GoingController::class, 'people'])->whereNumber('event')->where('day', $day)->name('calendar.people');
Route::get('/calendar/picture/{event}/{mark}/{size?}', [HostController::class, 'picture'])->whereNumber('event')->where('mark', '[a-z0-9]{24}')->whereIn('size', ['small'])->name('calendar.picture');
Route::middleware(['auth', 'verified'])->group(function () use ($day) {
    Route::get('/calendar/new', [HostController::class, 'create'])->name('calendar.new');
    Route::get('/calendar/{event}/{day}/change', [HostController::class, 'edit'])->whereNumber('event')->where('day', $day)->name('calendar.change');
    Route::post('/calendar/reminders', [TellingController::class, 'usual'])->middleware('throttle:30,1,forumwright-calendar-remind')->name('calendar.usual');
    Route::post('/calendar/new-events', [TellingController::class, 'hear'])->middleware('throttle:30,1,forumwright-calendar-remind')->name('calendar.hear');
    Route::post('/calendar/{event}/{day}/remind', [TellingController::class, 'remind'])->whereNumber('event')->where('day', $day)->middleware('throttle:30,1,forumwright-calendar-remind')->name('calendar.remind');
    Route::post('/calendar/{event}/{day}/thank', [TellingController::class, 'thank'])->whereNumber('event')->where('day', $day)->middleware('throttle:30,1,forumwright-calendar-remind')->name('calendar.thank');
    Route::post('/calendar/{event}/{day}/answer', [GoingController::class, 'answer'])->whereNumber('event')->where('day', $day)->middleware('throttle:60,1,forumwright-calendar-answer')->name('calendar.answer');
    Route::post('/calendar/subscribe/{what}', [FeedController::class, 'renew'])->whereIn('what', Address::WHAT)->middleware('throttle:20,1,forumwright-calendar-renew')->name('calendar.renew');
    Route::middleware('throttle:60,1,forumwright-calendar-host')->group(function () use ($day) {
        Route::post('/calendar/{event}/{day}/write', [TellingController::class, 'write'])->whereNumber('event')->where('day', $day)->name('calendar.write');
        Route::post('/calendar/{event}/{day}/cancel', [HostController::class, 'cancel'])->whereNumber('event')->where('day', $day)->name('calendar.cancel');
        Route::post('/calendar/{event}/{day}/back', [HostController::class, 'bringBack'])->whereNumber('event')->where('day', $day)->name('calendar.back');
        Route::post('/calendar/{event}/discussion', [HostController::class, 'discuss'])->whereNumber('event')->name('calendar.discuss');
        Route::post('/calendar/{event}/refuse', [HostController::class, 'refuse'])->whereNumber('event')->name('calendar.refuse');
        Route::post('/calendar/{event}/fine', [HostController::class, 'fine'])->whereNumber('event')->name('calendar.fine');
        Route::post('/calendar/{event}/publish', [HostController::class, 'publish'])->whereNumber('event')->name('calendar.publish');
        Route::delete('/calendar/{event}', [HostController::class, 'delete'])->whereNumber('event')->name('calendar.delete');
    });
});
Route::get('/calendar/{view}/{on?}', [CalendarController::class, 'show'])->whereIn('view', Spot::VIEWS)->where('on', '\d{4}(-\d{2}){0,2}')->name('calendar.view');
Route::get('/calendar/{event}/{day?}', EventController::class)->where('event', '[0-9]+(-[^/]*)?')->where('day', $day)->name('calendar.event');
