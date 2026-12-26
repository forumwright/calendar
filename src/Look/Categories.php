<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Category;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Sources\Sources;
use Illuminate\Database\Eloquent\Collection;

/** All categories, asked for once in each page. */
final class Categories
{
    /** @var Collection<int, Category>|null */
    private ?Collection $all = null;

    /** @var Collection<int, Category>|null */
    private ?Collection $others = null;

    public function __construct(private readonly Sources $sources) {}

    /** @return Collection<int, Category> by their numbers, in the owner's order */
    public function all(): Collection
    {
        return $this->all ??= Category::query()->orderBy('position')->orderBy('id')->get()->keyBy('id');
    }

    public function get(?int $id): ?Category
    {
        return $id === null ? null : ($id < 0 ? $this->others()->get($id) : $this->all()->get($id));
    }

    /** @return Collection<int, Category> what the filter has: ours, and those of other extensions */
    public function shown(): Collection
    {
        return $this->others()->isEmpty() ? $this->all() : $this->all()->union($this->others());
    }

    /** @return Collection<int, Category> */
    private function others(): Collection
    {
        return $this->others ??= (new Collection($this->sources->categories()))->keyBy('id');
    }

    /** For a style attribute. An event without a category has the community's own color. */
    public function color(Event $event): string
    {
        return '--c: '.($this->get($event->category_id)->color ?? 'var(--fw-accent)');
    }
}
