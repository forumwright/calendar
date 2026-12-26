<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Signing up, as the form has it: how many, until when, and who. */
trait SignupFields
{
    public bool $signup = true;

    /** Empty: as many as want to. */
    public string $places = '';

    public int $guests = 0;

    /** Minutes before it begins: 0, 60 or 1440. Empty: until it's over. */
    public string $closes = '';

    public bool $waits = true;

    /** all, group, hosts */
    public string $signupFor = 'all';

    public string $signupGroup = '';

    /** They switched it themselves, so another category doesn't. */
    public bool $switched = false;

    public function updatedSignup(): void
    {
        $this->switched = true;
    }

    /** A new event begins as its category says: people sign up for a lesson, and not for a holiday. */
    private function signupOf(?int $category): void
    {
        if ($this->event === null && ! $this->switched) {
            $this->signup = app(Categories::class)->get($category)->signup ?? true;
        }
    }

    private function fromSignup(Event $event): void
    {
        [$this->signup, $this->places, $this->guests, $this->closes, $this->waits] = [$event->signup, (string) $event->places, $event->guests, $event->closes === null ? '' : (string) $event->closes, $event->waits];
        [$this->signupFor, $this->signupGroup] = [$event->signup_for, (string) $event->signup_group_id];
    }

    /** @return array<string, mixed> the event's own columns */
    private function signupRules(): array
    {
        $group = $this->signupFor === 'group' && $this->for === 'all' ? (int) $this->signupGroup : null; // an event of a group is for that group anyway

        return [
            'signup' => $this->signup, 'places' => $this->places === '' ? null : (int) $this->places, 'guests' => max(0, min(20, $this->guests)), 'closes' => $this->closes === '' ? null : (int) $this->closes,
            'waits' => $this->waits, 'signup_for' => $this->signupFor === 'group' && $group === null ? 'all' : $this->signupFor, 'signup_group_id' => $group,
        ];
    }

    /** @return array<string, string> what's wrong, by field */
    private function wrongSignup(User $me): array
    {
        $wrong = [];
        if (! $this->signup) {
            return $wrong;
        }
        if ($this->places !== '' && (preg_match('/^\d{1,5}$/D', $this->places) !== 1 || (int) $this->places < 1 || (int) $this->places > 50000)) {
            $wrong['places'] = __('calendar::going.how_many_wrong');
        }
        if (! in_array($this->closes, ['', '0', '60', '1440'], true) || ! in_array($this->signupFor, ['all', 'group', 'hosts'], true)) {
            $wrong['places'] = __('calendar::make.not_possible');
        }
        if ($this->signupFor === 'group' && $this->for === 'all' && ! $this->signupGroups($me)->contains('id', (int) $this->signupGroup)) {
            $wrong['signupGroup'] = __('calendar::going.pick_group');
        }

        return $wrong;
    }

    /** @return Collection<int, Group> the groups this member is in, and the one that's chosen already */
    private function signupGroups(User $me): Collection
    {
        return Group::query()->whereNull('course_id')->where(fn ($q) => $q->whereIn('id', GroupMember::query()->select('group_id')->where('user_id', $me->id)->where('state', 'active'))
            ->when($this->event !== null, fn ($q) => $q->orWhere('id', $this->found()->signup_group_id ?? 0)))->orderBy('name')->limit(200)->get(['id', 'name']);
    }
}
