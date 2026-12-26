<?php

namespace Forumwright\Calendar\Talk;

use Forumwright\Models\User;

/** A picture somebody posted in the discussion. */
final readonly class Picture
{
    /**
     * @param  string  $words  what they wrote with it
     * @param  string  $url  where it stands in the discussion
     */
    public function __construct(public string $src, public string $alt, public string $words, public ?User $by, public string $url) {}
}
