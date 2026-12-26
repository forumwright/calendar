<?php

namespace Forumwright\Calendar\Going;

/** Everything about one date's people that a page shows, for one reader. */
final readonly class Card
{
    /**
     * @param  Place|null  $said  what this reader said
     * @param  bool  $every  they come every time
     * @param  int  $number  which one they are on the waiting list
     * @param  bool  $names  may they read who comes, or only how many?
     * @param  list<Person>  $people
     * @param  list<Person>  $waiting
     * @param  bool  $maySign  is it for them at all?
     * @param  int  $closes  the moment from which on it's too late
     * @param  bool  $isOpen  can somebody sign up now?
     * @param  string|null  $error  why the last answer wasn't possible
     * @param  string|null  $host  who added them, when they haven't answered yet; null when that account is gone
     * @param  int  $unanswered  for the hosts: how many they added who haven't answered yet
     */
    public function __construct(
        public ?Place $said, public bool $every, public int $number, public Numbers $numbers, public bool $names, public array $people, public array $waiting,
        public bool $maySign, public int $closes, public bool $isOpen, public bool $isOver, public ?string $error = null, public ?string $host = null, public int $unanswered = 0,
    ) {}

    /** Whoever has a place reads the address and the link that are only for people who are going. */
    public function isIn(): bool
    {
        return $this->said?->isIn() ?? false;
    }

    /** They got a place from the waiting list, and it's news. */
    public function isNews(): bool
    {
        return $this->said !== null && $this->said->comes() && $this->said->upAt !== null && strtotime($this->said->upAt) > now()->getTimestamp() - 7 * 86400;
    }
}
