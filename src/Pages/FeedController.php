<?php

namespace Forumwright\Calendar\Pages;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Category;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Feed\Address;
use Forumwright\Calendar\Feed\Feed;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** For the calendar somebody has already: an address it can follow, or one event as a file. */
final class FeedController
{
    /** A program asks every few hours, and somebody has several of them. One that has gone wild waits. */
    private const AN_HOUR = 60;

    public function __construct(private readonly Feed $feed, private readonly Seen $seen, private readonly Settings $settings) {}

    /** What one member sees, for whoever has their address. */
    public function secret(Request $request, string $what, string $secret): Response
    {
        $user = Address::whose($what, $secret) ?? abort(404);
        $key = 'calendar-feed:'.$user->id.$what;
        if (RateLimiter::tooManyAttempts($key, self::AN_HOUR)) {
            return response('', 429, ['Retry-After' => RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 3600);
        $dates = $this->feed->dates($user, $what);
        $name = $this->site().($what === 'mine' ? ': '.__('calendar::feed.mine')[0] : '');

        return $this->answer($request, $this->feed->write($dates, $user, $name), 'private, no-cache');
    }

    /** What everybody may read: all of it, or one category. */
    public function open(Request $request, string $which): Response
    {
        abort_unless($this->seen->open(null), 404);
        $category = $which === 'everything' ? null : Category::query()->findOrFail((int) $which);
        $dates = $this->feed->dates(null, 'all', $category?->id);

        return $this->answer($request, $this->feed->write($dates, null, $this->site().($category === null ? '' : ': '.$category->name)), 'public, max-age=900');
    }

    /** One date of an event, to save. */
    public function file(Reader $reader, string $event, string $day): Response
    {
        $event = Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail((int) $event);
        abort_unless($this->seen->may($event, $reader->user) && ! $event->draft, 404);
        $o = (new Calendar)->date($event, Spot::read($day) ?? abort(404), $reader->zone) ?? abort(404);

        return response($this->feed->write([$o], $reader->user, $o->title()), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.(Str::limit(Str::slug($o->title()), 60, '') ?: 'event').'.ics"',
        ]);
    }

    public function subscribe(Request $request, Reader $reader, Categories $categories): View|RedirectResponse
    {
        if (! $this->seen->open($reader->user)) {
            return $reader->user === null ? redirect()->guest(route('login')) : abort(404);
        }

        return $this->box($request, $reader, $categories, is_string($of = $request->query('of')) ? $of : '');
    }

    public function renew(Request $request, Reader $reader, Categories $categories, string $what): View|RedirectResponse
    {
        abort_unless($this->seen->open($reader->user), 404);
        Address::renew($reader->user ?? abort(403), $what);

        return $request->ajax() ? $this->box($request, $reader, $categories, $what, true) : redirect(route('calendar.subscribe', ['of' => $what]))->with('status', __('calendar::feed.renewed'));
    }

    private function box(Request $request, Reader $reader, Categories $categories, string $of, bool $new = false): View
    {
        // An address that may be shared is only worth something where guests can open the calendar
        $open = $this->seen->open(null) ? $categories->all() : new Collection;
        $choices = $reader->user !== null ? Address::WHAT : ['everything'];
        $category = $open->get((int) $of);
        $of = $category === null ? (in_array($of, $choices, true) ? $of : $choices[0]) : 'category';

        return view($request->boolean('part') || ($request->isMethod('post') && $request->ajax()) ? 'calendar::feed.subscribe' : 'calendar::feed.page', [
            'of' => $of, 'choices' => $choices, 'categories' => $open, 'category' => $category, 'new' => $new, 'name' => $this->site(),
            'address' => match ($of) {
                'category' => route('calendar.feed.open', $category->id.'-'.(Str::slug($category->name) ?: 'events')),
                'everything' => route('calendar.feed.open', 'everything'),
                default => Address::of($reader->user, $of),
            },
        ]);
    }

    private function answer(Request $request, string $file, string $cache): Response
    {
        $response = response($file, 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $cache, 'X-Robots-Tag' => 'noindex'])
            ->setEtag(hash('xxh128', $file));
        $response->isNotModified($request); // the same as last time: then only that is said

        return $response;
    }

    private function site(): string
    {
        return (string) $this->settings->get('site.name', config('app.name'));
    }
}
