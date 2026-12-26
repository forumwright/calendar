<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\May;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** On a group's Manage page: may everybody in it add events, or only whoever runs it? */
final class Everybody extends Component
{
    #[Locked]
    public int $group;

    public function let(bool $on, May $may): void
    {
        $may->letEverybody($this->found(), $on);
    }

    public function render(May $may): View
    {
        return view('calendar::make.everybody', ['on' => $may->everyone($this->found())]);
    }

    /** Asked every time: somebody can stop running a group while its page is open. */
    private function found(): Group
    {
        $group = Group::query()->whereNull('course_id')->findOrFail($this->group);
        abort_unless(app(GroupAccess::class)->canModerate(auth()->user(), $group), 403);

        return $group;
    }
}
