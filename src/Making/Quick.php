<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\When;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Planning;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Talk\Discussion;
use Forumwright\Calendar\Words;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** An event in one sentence, over the calendar. What it understood stands below, and nothing is saved before that. */
final class Quick extends Component
{
    public string $text = '';

    /** @var array<string, string> what it asked => what was picked */
    public array $answers = [];

    /** Where somebody pressed or pulled. Only begin() sets these, and looks at them first. */
    #[Locked]
    public ?int $day = null;

    #[Locked]
    public ?int $from = null;

    #[Locked]
    public ?int $to = null;

    public ?int $category = null;

    /** The browser's zone, for somebody whose own isn't known. */
    public string $zone = '';

    /** Every request asks again: a role can be taken away while a box is open. */
    public function boot(May $may): void
    {
        abort_unless($may->add($this->me()), 403);
    }

    #[On('calendar-quick')]
    public function begin(?int $day = null, ?int $from = null, ?int $to = null, string $zone = ''): void
    {
        $this->reset('text', 'answers', 'day', 'from', 'to');
        $this->resetErrorBag();
        $this->day = $day !== null && $day >= 0 && $day < Day::of('2200-01-01') ? $day : null;
        if ($from !== null && $to !== null && $from >= 0 && $from < 1440 && $to > $from && $to <= 1440) {
            [$this->from, $this->to] = [$from, $to];
        }
        $this->zone = $zone;
    }

    public function example(int $i): void
    {
        $this->text = $this->sentence()->examples()[$i] ?? '';
        $this->answers = [];
    }

    public function answer(string $key, string $choice): void
    {
        $this->answers = array_slice($this->answers, -9, null, true);
        $this->answers[mb_substr($key, 0, 60)] = mb_substr($choice, 0, 8);
    }

    public function pick(int $category): void
    {
        $this->category = app(Categories::class)->all()->has($category) ? $category : null;
    }

    public function save(Planning $planning, May $may): void
    {
        $me = $this->me();
        $heard = $this->heard();
        if (! $heard->isReady()) {
            return; // the button is off then, and says why
        }
        if (! $may->count($me)) {
            $this->addError('text', __('calendar::make.slow_down'));

            return;
        }
        if (! $me->can('post.links') && ($heard->link !== null || Links::added(e($heard->title.' '.$heard->place)))) {
            $this->addError('text', __('calendar::make.no_links'));

            return;
        }
        $all = app(Categories::class);
        $category = $all->get($this->category) ?? $all->all()->first();
        $freely = $may->freely($me);
        try {
            $when = $heard->when($this->zone()) ?? throw new InvalidArgumentException('It has no day.');
            $event = $planning->make([
                'title' => $heard->title, 'category_id' => $category?->id, 'user_id' => $me->id, 'signup' => $category->signup ?? true, 'draft' => ! $freely, 'asked_at' => $freely ? null : now(), 'talk' => ! $freely,
                'place' => $heard->place, 'online' => $heard->online, 'link' => $heard->link, 'link_hidden' => true, 'places' => $heard->places, 'guests' => $heard->place === null ? 0 : 1,
            ], $when, [$me->id], $heard->times);
        } catch (InvalidArgumentException) {
            $this->addError('text', __('calendar::make.not_possible'));

            return;
        }
        $talk = app(Discussion::class);
        $why = $freely ? ($talk->can($me, null) ? $talk->open($event, $me) : null) : __('calendar::make.asked');
        $first = $when->first;
        $this->reset('text', 'answers', 'day', 'from', 'to');
        $this->dispatch('calendar-made', title: $event->title, day: Day::text($first), month: substr(Day::text($first), 0, 7), url: $event->url(), but: $why);
    }

    /** The same event with every choice. What was understood goes along. */
    public function more(): void
    {
        session()->put('calendar.begun', ['text' => $this->text, 'answers' => $this->answers, 'day' => $this->day, 'from' => $this->from, 'to' => $this->to, 'category' => $this->category, 'zone' => $this->zone()]);
        $this->redirect(route('calendar.new'));
    }

    public function render(Words $words, Categories $categories, May $may): View
    {
        $heard = $this->heard();
        try {
            $when = $heard->when($this->zone());
        } catch (InvalidArgumentException) {
            $when = null;
        }

        return view('calendar::make.quick', [
            'heard' => $heard, 'when' => $when, 'freely' => $may->freely($this->me()), 'words' => $words, 'categories' => $categories, 'examples' => $this->sentence()->examples(),
            'clash' => $when === null || $when->isWhole() ? null : self::clash($when, null), 'elsewhere' => $this->zone() === $this->reader()->zone ? null : Reader::city($this->zone()),
        ]);
    }

    /** Something this reader sees that's on at the same time. That may be fine; it's only said. */
    public static function clash(When $when, ?int $not): ?Occurrence
    {
        $reader = app(Reader::class);
        [$start, $end] = $when->moments($when->first, $reader->zone);
        $events = app(Seen::class)->events($reader->user)->when($not !== null, fn ($q) => $q->where('id', '!=', $not));
        foreach ((new Calendar)->between($events, $when->first - 1, $when->first + 1, $reader->zone) as $o) {
            if (! $o->isLong() && ! $o->isCanceled() && $o->start < $end && $o->end > $start) {
                return $o;
            }
        }

        return null;
    }

    private function heard(): Heard
    {
        return $this->sentence()->read($this->text, $this->answers, $this->day, $this->from, $this->to);
    }

    private function sentence(): Sentence
    {
        return app(Sentence::class);
    }

    /** Whose seven o'clock: the reader's own zone, else what the browser says, else the site's. */
    private function zone(): string
    {
        $reader = $this->reader();

        return $reader->own ? $reader->zone : (Reader::fromBrowser($this->zone) ?? $reader->zone);
    }

    private function reader(): Reader
    {
        return app(Reader::class);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
