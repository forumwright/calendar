<?php

namespace Forumwright\Calendar\Extend;

use Forumwright\Calendar\Sources\Source;
use Forumwright\Calendar\Sources\Sources;
use Forumwright\Extend\BaseExtender;
use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;

/**
 * For other extensions: puts their dates on the calendar. In their extend.php, and only where the calendar is installed:
 *
 * ...(class_exists(Dates::class) ? [(new Dates)->from('lessons', label: 'school::messages.live', color: '#0f6a92', source: LiveLessons::class)] : []),
 */
final class Dates extends BaseExtender
{
    /** @var list<array{string, string, string, string|null, class-string<Source>}> */
    private array $sources = [];

    /**
     * @param  string  $name  a word of your own; it stays the same, addresses have it
     * @param  string  $label  what the filter calls them: a translation key, or the words
     * @param  string  $color  "#0f6a92", dark enough for white letters
     * @param  class-string<Source>  $source
     * @param  string|null  $art  one of the calendar's drawings, such as "oven", "stall" or "field"
     */
    public function from(string $name, string $label, string $color, string $source, ?string $art = null): self
    {
        $this->sources[] = [$name, $label, $color, $art, $source];

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        $app->afterResolving(Sources::class, function (Sources $all) use ($extension): void {
            foreach ($this->sources as [$name, $label, $color, $art, $source]) {
                $all->add($extension->id.'.'.$name, $label, $color, $art, $source, $extension->name);
            }
        });
    }
}
