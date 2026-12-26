<?php

namespace Forumwright\Calendar\Going;

/** What one member said, or a host for them, and where that puts them: in, or on the waiting list. */
final class Place
{
    /**
     * @param  bool  $regular  they come every time, and didn't say this for one date
     * @param  int  $turn  who came first
     * @param  int|null  $by  the host whose word it is; null: they said it themselves
     */
    public function __construct(
        public readonly int $user,
        public Answer $answer,
        public int $guests = 0,
        public bool $waiting = false,
        public int $turn = 0,
        public bool $regular = false,
        public ?string $upAt = null,
        public ?int $by = null,
    ) {}

    /** They and whoever they bring. */
    public function size(): int
    {
        return 1 + $this->guests;
    }

    public function isIn(): bool
    {
        return $this->answer === Answer::Going && ! $this->waiting;
    }

    public function isWaiting(): bool
    {
        return $this->answer === Answer::Going && $this->waiting;
    }

    /** A host added them. The place is held, and they haven't said yet whether they come. */
    public function isAsked(): bool
    {
        return $this->answer === Answer::Going && $this->by !== null;
    }

    /** A host took them off. Only a host can add them again. */
    public function isTakenOff(): bool
    {
        return $this->answer === Answer::No && $this->by !== null;
    }

    /** They said themselves that they can't come. A date that was full for somebody who comes every time isn't that. */
    public function saidNo(): bool
    {
        return $this->answer === Answer::No && $this->by === null && ! $this->regular;
    }

    /** They have a place, and said so themselves. */
    public function comes(): bool
    {
        return $this->isIn() && $this->by === null;
    }

    /** @return 'going'|'waiting'|'maybe'|'no'|'asked'|'off_list' the same for the member themselves */
    public function says(): string
    {
        return $this->isAsked() ? 'asked' : ($this->isTakenOff() ? 'off_list' : $this->state());
    }

    /** @return 'going'|'waiting'|'maybe'|'no' */
    public function state(): string
    {
        return $this->isWaiting() ? 'waiting' : $this->answer->value;
    }

    public function sameAs(self $other): bool
    {
        return [$this->answer, $this->guests, $this->waiting, $this->turn, $this->by] === [$other->answer, $other->guests, $other->waiting, $other->turn, $other->by];
    }
}
