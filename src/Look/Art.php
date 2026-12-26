<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Making\Pictures;
use Illuminate\Support\HtmlString;

/**
 * Eight drawings in the category's color, so an event without a picture still has a face. Each is in a page once, however many
 * events use it.
 */
final class Art
{
    public const NAMES = ['table', 'stage', 'stall', 'field', 'mug', 'lamp', 'map', 'trophy'];

    /** For events without a category. */
    public const COLOR = '#2b59c3';

    /** @var array<string, string> */
    private array $used = [];

    public function of(Event $event, Categories $categories, bool $small = true): HtmlString
    {
        if ($event->picture !== null) {
            return new HtmlString('<img class="cal-photo" src="'.e((string) Pictures::url($event, $small)).'" alt="" loading="lazy" decoding="async">');
        }

        return $this->draw(...self::pick($event, $categories));
    }

    /** @return array{string, string} which drawing, and in what color */
    public static function pick(Event $event, Categories $categories): array
    {
        $category = $categories->get($event->category_id);
        $name = in_array($event->art, self::NAMES, true) ? $event->art : ($category !== null && in_array($category->art, self::NAMES, true) ? $category->art : self::NAMES[abs($event->id) % count(self::NAMES)]);
        $color = strtolower($category->color ?? self::COLOR);

        return [$name, preg_match('/^#[0-9a-f]{6}$/D', $color) === 1 ? $color : self::COLOR];
    }

    public function draw(string $name, string $color): HtmlString
    {
        $id = 'cal-art-'.$name.'-'.ltrim($color, '#');
        $this->used[$id] ??= self::paint($name, $color);

        return new HtmlString('<svg class="cal-art" viewBox="0 0 600 300" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><use href="#'.$id.'"/></svg>');
    }

    /** What draw() pointed to. Goes at the end of what's sent: a page, or a part of one. */
    public function all(): HtmlString
    {
        $out = '';
        foreach ($this->used as $id => $drawing) {
            $out .= '<g id="'.$id.'">'.$drawing.'</g>';
        }
        $this->used = [];

        return new HtmlString($out === '' ? '' : '<svg class="cal-arts" width="0" height="0" aria-hidden="true"><defs>'.$out.'</defs></svg>');
    }

    /** The drawing itself, with every color worked out: no page or mail program has to mix any. */
    public static function paint(string $name, string $color): string
    {
        static $scenes = null;
        $scenes ??= require dirname(__DIR__, 2).'/resources/art.php';
        $color = preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? strtolower($color) : self::COLOR;

        return (string) preg_replace_callback('/\{(?:#([0-9a-f]+)\|(\d+))?\}/i', function (array $m) use ($color): string {
            if (! isset($m[1])) {
                return $color;
            }
            $other = strlen($m[1]) === 3 ? $m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2] : $m[1];
            $mixed = '#';
            foreach ([0, 2, 4] as $i) {
                $mixed .= sprintf('%02x', (int) round(((int) hexdec(substr($color, $i + 1, 2)) * $m[2] + (int) hexdec(substr($other, $i, 2)) * (100 - $m[2])) / 100));
            }

            return $mixed;
        }, $scenes[$name] ?? $scenes['table']);
    }
}
