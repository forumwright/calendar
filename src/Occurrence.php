<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\When;

/** One date of an event, as a reader in some zone sees it. Worked out for a page and then forgotten. */
final readonly class Occurrence
{
    /** The reader's first and last day it touches. */
    public int $first;

    public int $last;

    /** Minutes since midnight on the reader's clock; null for whole days. */
    public ?int $from;

    public ?int $to;

    /** Moments. Whole days go from midnight to midnight where the reader is. */
    public int $start;

    public int $end;

    /**
     * @param  int  $day  its name: the day the rule gives, also when it's been moved
     * @param  bool  $moved  it isn't when the rule says
     */
    public function __construct(
        public Event $event,
        public Time $time,
        public ?OneDate $own,
        public int $day,
        public bool $moved,
        public When $when,
        int $on,
        string $reader,
    ) {
        [$this->start, $this->end] = $when->moments($on, $reader);
        if ($when->isWhole()) {
            [$this->first, $this->last, $this->from, $this->to] = [$on, $on + $when->days - 1, null, null];
        } else {
            [$this->first, $this->from] = Clock::local($this->start, $reader);
            [$this->last] = Clock::local($this->end - 1, $reader); // until midnight isn't the next day
            $this->to = Clock::local($this->end, $reader)[1];
        }
    }

    /** When it would have been, if nobody had moved it. */
    public function planned(string $reader): self
    {
        return new self($this->event, $this->time, null, $this->day, false, $this->time->when(), $this->day, $reader);
    }

    public function isWhole(): bool
    {
        return $this->when->isWhole();
    }

    /** Twenty-four hours or more: drawn as a bar over its days. A shorter one stands on the day it begins, also when it ends after midnight. */
    public function isLong(): bool
    {
        return $this->isWhole() || $this->end - $this->start >= 86400;
    }

    /** The last day it's drawn on. */
    public function shownUntil(): int
    {
        return $this->isLong() ? $this->last : $this->first;
    }

    public function isOn(int $now): bool
    {
        return ! $this->isCanceled() && ! $this->isWhole() && $this->start <= $now && $this->end > $now;
    }

    public function isOnline(): bool
    {
        return $this->get('link') !== null || (bool) $this->get('online');
    }

    /**
     * Whoever made it doesn't know where yet, and people should hear that. Where there may never be a place it would be a false promise, so nothing is
     * said: for whole days ("Rye week", support over the holidays), for one from a file or another extension, and for one that's over.
     */
    public function placeComes(int $now): bool
    {
        return ! $this->isWhole() && $this->get('place') === null && ! $this->isOnline() && $this->event->came === null && $this->event->address === null && $this->end > $now && ! $this->isCanceled();
    }

    /** Its short look, "12/2027-03-16". One of a Source has none: a tap leads to where it's from. */
    public function short(): ?string
    {
        return $this->event->address === null ? $this->event->id.'/'.Day::text($this->day) : null;
    }

    public function url(): string
    {
        return $this->event->address ?? $this->event->url($this->time->unit === null && $this->event->times->count() === 1 ? null : $this->day);
    }

    public function isCanceled(): bool
    {
        return $this->event->canceled_at !== null || $this->time->canceled_at !== null || $this->own?->canceled_at !== null;
    }

    public function why(): ?string
    {
        return $this->own->canceled_why ?? $this->time->canceled_why ?? $this->event->canceled_why;
    }

    public function title(): string
    {
        return $this->own->title ?? $this->time->title ?? $this->event->title;
    }

    /**
     * What people read here, and not on that other date of the same event.
     *
     * @return list<string> some of when, title, place, link and why
     */
    public function unlike(self $other): array
    {
        $place = fn (self $o): array => [$o->get('place'), $o->get('area'), $o->isOnline()];

        return array_keys(array_filter([
            'when' => ! $this->when->sameAs($other->when), 'title' => $this->title() !== $other->title(), 'place' => $place($this) !== $place($other),
            'link' => $this->get('link') !== null && $this->get('link') !== $other->get('link'), 'why' => $this->why() !== null && $this->why() !== $other->why(),
        ]));
    }

    /** What stands in the times for this date, or for this date alone. */
    public function get(string $what): mixed
    {
        $value = $this->own->{$what} ?? $this->time->{$what};

        return $value === '' ? null : $value; // the others have one, this date has none
    }
}
