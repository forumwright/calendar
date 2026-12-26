<?php

namespace Forumwright\Calendar\Admin;

use Forumwright\Admin\Hero;
use Forumwright\Admin\Pages\Extensions;
use Forumwright\Calendar\May;
use Forumwright\Models\User;
use Forumwright\View\Icons;
use Illuminate\Contracts\Support\Htmlable;

/** What the calendar's pages in the admin have in common. They're tabs under Extensions › Calendar. */
trait InAdmin
{
    public static function getNavigationIcon(): Htmlable
    {
        return Icons::svg('calendar', 24);
    }

    /** A tab's name. Whoever can't open the page with the extensions has them in the side menu, where "Settings" would say nothing. */
    public static function getNavigationLabel(): string
    {
        return Extensions::canAccess() ? self::TAB : self::ALONE;
    }

    public static function canAccess(): bool
    {
        return app(May::class)->setsUp(self::who());
    }

    private static function who(): ?User
    {
        $me = auth()->user();

        return $me instanceof User ? $me : null;
    }

    /**
     * @param  array{0: string, 1: string}  $chip
     * @param  list<array{t: string, v?: int|string|null, c?: string, p?: int}>  $rings
     */
    private function band(string $title, string $line, array $chip, array $rings = []): Hero
    {
        return new Hero(area: 'content', icon: Icons::svg('calendar', 28), title: $title, line: $line, chip: $chip, rings: $rings, tint: '#0a746c');
    }
}
