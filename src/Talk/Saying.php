<?php

namespace Forumwright\Calendar\Talk;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Occurrence;
use Forumwright\Content\RichText;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\Visible;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What people say in an event's discussion, and the pictures they post there once it has begun. Replies only come through Visible, so
 * this page never shows more than the discussion would: nothing hidden, nothing from somebody the reader muted.
 */
final class Saying
{
    /** Replies with pictures that are looked at, and pictures that are shown. */
    private const LOOK = 40;

    public const PICTURES = 5;

    public function __construct(private readonly Visible $visible, private readonly PostAccess $access, private readonly Calendar $calendar) {}

    /** Null when there's no discussion, or none for this reader. */
    public function of(Occurrence $o, ?User $reader): ?Talk
    {
        $id = $o->event->post_id;
        $post = $id === null ? null : Post::query()->whereNull('hidden_at')->with(['group', 'tags'])->find($id);
        if ($post === null || ! $this->access->canView($reader, $post)) { // the same question as on the discussion's own page
            return null;
        }
        $replies = fn () => $this->visible->replies($reader)->where('post_id', $post->id)->with('author');
        $last = $replies()->latest('id')->limit(2)->get()->reverse()->values()->all();
        $pictures = $o->start > now()->getTimestamp() || $o->isCanceled() ? [] : $this->pictures($o, $post, $replies);

        return new Talk($post, $last, array_slice($pictures, 0, self::PICTURES), count($pictures), $reader !== null && $post->locked_at === null && $this->access->canReply($reader, $post));
    }

    /**
     * From the moment it began until the next date does: a weekly event has one discussion, and each date its own pictures.
     *
     * @param  callable(): Builder<Reply>  $replies
     * @return list<Picture> the last ones first
     */
    private function pictures(Occurrence $o, Post $post, callable $replies): array
    {
        $next = $this->calendar->coming($o->event, max($o->end, $o->start + 60), 1, 'UTC')[0] ?? null;
        $some = $replies()->where('created_at', '>=', date('Y-m-d H:i:s', $o->start))->when($next !== null && $next->start > $o->start, fn ($q) => $q->where('created_at', '<', date('Y-m-d H:i:s', (int) $next?->start)))
            ->whereLike('body', '%<img%')->latest('id')->limit(self::LOOK)->get();
        $found = [];
        foreach ($some as $reply) {
            // Only Forumwright's own pictures can be in a reply, and they're served to whoever may see it
            preg_match_all('~<img\b[^>]*\ssrc="(/i/\d+/[A-Za-z0-9]{24})"[^>]*>~', (string) $reply->body, $tags, PREG_SET_ORDER);
            foreach ($tags as [$tag, $src]) {
                $alt = preg_match('~\salt="([^"]*)"~', $tag, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : '';
                $found[] = new Picture($src, trim($alt), RichText::plain((string) $reply->body), $reply->author, $post->url().'#r'.$reply->id);
            }
        }

        return $found;
    }
}
