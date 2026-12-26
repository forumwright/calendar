<?php

namespace Forumwright\Calendar\Going;

use Forumwright\Models\User;

/** Somebody in a list of who's coming. */
final readonly class Person
{
    /**
     * @param  bool  $asked  a host added them, and they haven't answered yet
     * @param  bool  $hidden  and this reader isn't to know who it is
     */
    public function __construct(public User $user, public int $guests = 0, private ?string $upAt = null, public bool $asked = false, public bool $hidden = false) {}

    /** They were on the waiting list until a moment ago. */
    public function justMovedUp(): bool
    {
        return $this->upAt !== null && strtotime($this->upAt) > now()->getTimestamp() - 86400;
    }
}
