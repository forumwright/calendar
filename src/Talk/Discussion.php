<?php

namespace Forumwright\Calendar\Talk;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Posting;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An event's discussion. It's an ordinary one, opened with the event's own words by whoever puts it on the calendar: who reads it,
 * who answers, and what's checked before it's there is all Forumwright's.
 */
final class Discussion
{
    /** @var array<int, Collection<int, Tag>> */
    private array $tags = [];

    public function __construct(private readonly Posting $posting, private readonly TagAccess $access, private readonly GroupAccess $groups, private readonly Categories $categories) {}

    /** @return Collection<int, Tag> under which this member may start one, by their numbers */
    public function tags(User $me): Collection
    {
        return $this->tags[$me->id] ??= $this->access->all()->filter(fn (Tag $t) => $this->access->canStart($me, $t));
    }

    public function can(User $me, ?Group $group): bool
    {
        return $group === null ? $this->tags($me)->isNotEmpty() : $this->groups->canPost($me, $group);
    }

    /**
     * The tag to begin with: the one that events of this kind had last, or that any had. For the first one a tag with the category's
     * own name, or the first where every member may start something.
     */
    public function suggested(User $me, ?int $category): ?Tag
    {
        $tags = $this->tags($me);
        if ($tags->isEmpty()) {
            return null;
        }
        $e = DB::getQueryGrammar()->wrap('e.category_id');
        $last = DB::table('forumwright_calendar_events as e')->join('posts as p', 'p.id', '=', 'e.post_id')->whereIn('p.main_tag_id', $tags->keys()->all())
            ->orderByRaw("case when {$e} = ? then 0 else 1 end", [$category ?? 0])->orderByDesc('e.id')->value('p.main_tag_id');
        $name = mb_strtolower($this->categories->get($category)->name ?? '');

        return $tags->get($last) ?? $tags->first(fn (Tag $t) => mb_strtolower($t->name) === $name) ?? $tags->first(fn (Tag $t) => $this->access->openToStart($t)) ?? $tags->first();
    }

    /**
     * Opens it, once. The event is there whatever happens here.
     *
     * @return string|null what to tell whoever did it, when it isn't there for everybody now
     */
    public function open(Event $event, User $me, ?int $tag = null): ?string
    {
        try {
            return DB::transaction(function () use ($event, $me, $tag): ?string {
                $event = Event::query()->lockForUpdate()->with('group')->findOrFail($event->id); // two presses, one discussion
                if ($event->post_id !== null || $event->draft) {
                    return null;
                }
                $title = mb_strlen($event->title) < 4 ? __('calendar::talk.short', ['title' => $event->title]) : $event->title; // Forumwright wants four letters
                if ($event->group !== null) {
                    $post = $this->posting->post($me, $event->group, Post::THREAD, $title, $this->words($event));
                } else {
                    $under = $this->tags($me)->get($tag) ?? $this->suggested($me, $event->category_id);
                    if ($under === null) {
                        return __('calendar::talk.nowhere');
                    }
                    $post = $this->posting->discuss($me, $under, [], $title, $this->words($event));
                }
                $event->timestamps = false;
                $event->forceFill(['post_id' => $post->id, 'talk' => false, 'tag_id' => null])->save();

                return $post->hidden_at === null ? null : __('calendar::talk.held');
            });
        } catch (ValidationException $e) {
            return __('calendar::talk.not_opened', ['why' => collect($e->errors())->flatten()->first()]);
        } catch (AuthorizationException) {
            return __('calendar::talk.nowhere');
        }
    }

    /** What the event says about itself. When it says nothing, a sentence that puts no words in anybody's mouth. */
    private function words(Event $event): string
    {
        $own = ($event->line === null ? '' : '<p>'.e($event->line).'</p>').$event->body;

        return $own === '' ? '<p>'.e(__('calendar::talk.empty')).'</p>' : $own;
    }
}
