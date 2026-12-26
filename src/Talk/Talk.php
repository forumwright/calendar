<?php

namespace Forumwright\Calendar\Talk;

use Forumwright\Models\Post;
use Forumwright\Models\Reply;

/** An event's discussion, as one reader finds it on the event's page. */
final readonly class Talk
{
    /**
     * @param  list<Reply>  $last  the last ones, in their order
     * @param  list<Picture>  $pictures  posted since this date began
     * @param  int  $all  how many of those there are
     */
    public function __construct(public Post $post, public array $last, public array $pictures, public int $all, public bool $mayReply) {}
}
