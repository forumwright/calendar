<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Making\Pictures;
use Forumwright\Calendar\Seen;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * The picture across a reminder's email. Mail programs ask for it without signing in and show no SVG, so it's a file on the public
 * disk: the event's own picture where everybody may see the event, and otherwise its drawing, which says nothing about it.
 */
final class Mailed
{
    public const FOLDER = 'calendar';

    /** @var array<string, string> */
    private static array $marks = [];

    public function __construct(private readonly Seen $seen, private readonly Categories $categories) {}

    /** Its address, for a line that may go into an email. Asks no disk: the bell makes the same lines. */
    public function url(Event $event): string
    {
        return Storage::disk('public')->url($this->path($event));
    }

    /** From the task, before anybody is told. Without a picture the email is still a good one. */
    public function prepare(Event $event): void
    {
        $path = $this->path($event);
        try {
            if (! Storage::disk('public')->exists($path) && ! Storage::disk('public')->put($path, $this->isOwn($event) ? self::photo((string) $event->picture) : self::drawing(...Art::pick($event, $this->categories)))) {
                throw new RuntimeException('The picture for an email couldn’t be saved: '.$path);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function isOwn(Event $event): bool
    {
        return $event->picture !== null && $this->seen->may($event, null);
    }

    private function path(Event $event): string
    {
        if ($this->isOwn($event)) {
            return self::copy((string) $event->picture);
        }
        [$name, $color] = Art::pick($event, $this->categories);
        self::$marks[$name] ??= substr((string) md5_file(self::source($name)), 0, 8); // a drawing that changes gets a new address

        return self::FOLDER.'/'.$name.'-'.ltrim($color, '#').'-'.self::$marks[$name].'.png';
    }

    /** Where the public copy of an event's own picture is. */
    public static function copy(string $picture): string
    {
        return self::FOLDER.'/'.strstr($picture, '.', true).'.jpg';
    }

    /** Copies of pictures that are gone, or that not everybody may see anymore. Once a day, and whenever that changes, see Start. */
    public function sweep(): void
    {
        try {
            $this->away();
        } catch (Throwable $e) {
            report($e); // whoever saves an event isn't stopped by it, and the next day tries again
        }
    }

    private function away(): void
    {
        $disk = Storage::disk('public');
        foreach (array_chunk(array_filter($disk->files(self::FOLDER), fn (string $f) => str_ends_with($f, '.jpg')), 200) as $files) {
            $names = array_map(fn (string $f) => basename($f, '.jpg'), $files);
            $still = Event::query()->with('group')->whereIn('picture', [...array_map(fn (string $n) => $n.'.webp', $names), ...array_map(fn (string $n) => $n.'.png', $names)])->get()
                ->filter($this->isOwn(...))->map(fn (Event $e) => self::copy((string) $e->picture))->all();
            $disk->delete(array_values(array_diff($files, $still)));
        }
    }

    private static function photo(string $picture): string
    {
        $image = imagecreatefromstring((string) Storage::disk('local')->get(Pictures::path($picture, false)));
        $small = $image === false ? false : imagescale($image, 1140);

        return self::bytes(fn (): bool => $small !== false && imagejpeg($small, null, 82));
    }

    /**
     * Every color in a drawing is a fixed one plus a part of the category's. Its file has a table of 256: the fixed colors, and as their
     * transparency the part. So only the table changes, and not half a million pixels. See tools/art-mail.mjs.
     */
    private static function drawing(string $name, string $color): string
    {
        $image = imagecreatefrompng(self::source($name));
        if ($image === false) {
            throw new RuntimeException('The drawing '.$name.' can’t be read.');
        }
        [$r, $g, $b] = array_map(fn (string $c): int => (int) hexdec($c), str_split(ltrim($color, '#'), 2));
        for ($i = 0, $n = imagecolorstotal($image); $i < $n; $i++) {
            $c = imagecolorsforindex($image, $i);
            $part = (127 - $c['alpha']) / 127;
            imagecolorset($image, $i, min(255, (int) round($c['red'] + $r * $part)), min(255, (int) round($c['green'] + $g * $part)), min(255, (int) round($c['blue'] + $b * $part)));
        }

        return self::bytes(fn (): bool => imagepng($image, null, 9));
    }

    /** @param  callable(): bool  $draw */
    private static function bytes(callable $draw): string
    {
        ob_start();
        $done = $draw();
        $bytes = (string) ob_get_clean();

        return $done && $bytes !== '' ? $bytes : throw new RuntimeException('GD couldn’t make a picture for an email.');
    }

    private static function source(string $name): string
    {
        return dirname(__DIR__, 2).'/resources/art/'.$name.'.png';
    }
}
