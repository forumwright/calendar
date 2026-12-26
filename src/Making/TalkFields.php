<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Talk\Discussion;
use Forumwright\Forum\TagAccess;
use Forumwright\Models\Tag;
use Forumwright\Models\User;

/** The event's discussion, as the form has it: one or none, and under which tag. */
trait TalkFields
{
    public bool $talk = true;

    /** A tag's number */
    public string $tag = '';

    /** They chose one themselves, so another category doesn't change it. */
    public bool $picked = false;

    public function updatedTag(): void
    {
        $this->picked = true;
    }

    public function updatedCategory(): void
    {
        if (! $this->picked) {
            $this->suggest();
        }
        $this->signupOf($this->category);
    }

    private function suggest(): void
    {
        $this->tag = (string) app(Discussion::class)->suggested($this->me(), $this->category)?->id;
    }

    /** One that's published already and has none only gets one when somebody asks for it. */
    private function fromTalk(Event $event): void
    {
        $this->talk = $event->draft && $event->talk;
        $this->suggest();
        if ($event->tag_id !== null) {
            [$this->tag, $this->picked] = [(string) $event->tag_id, true];
        }
    }

    /** @return array<string, mixed> the event's own columns: they wait with a draft */
    private function talkRules(bool $draft): array
    {
        return ['talk' => $draft && $this->talk, 'tag_id' => $draft && $this->talk && $this->for === 'all' ? $this->tagOf($this->me())?->id : null];
    }

    /** @return string|null what to add when it isn't there for everybody now */
    private function talkAbout(Event $event): ?string
    {
        $talk = app(Discussion::class);

        return $this->talk && ! $event->draft && $event->post_id === null && $talk->can($this->me(), $event->group) ? $talk->open($event, $this->me(), $this->tagOf($this->me())?->id) : null;
    }

    private function tagOf(User $me): ?Tag
    {
        return app(Discussion::class)->tags($me)->get((int) $this->tag);
    }

    /** @return array<int, string> with the ones they're inside: "Kitchen › Ovens" */
    private function tagNames(): array
    {
        $access = app(TagAccess::class);

        return app(Discussion::class)->tags($this->me())->map(fn (Tag $t) => implode(' › ', [...array_map(fn (Tag $up) => $up->name, $access->above($this->me(), $t)), $t->name]))->all();
    }
}
