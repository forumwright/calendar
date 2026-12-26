<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Look\Mailed;
use Forumwright\Members\Pictures as Core;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * An event's own picture, cut to twice as wide as high, in two sizes. Always written anew, so where it was taken and whatever else
 * hides in a file never reaches the disk. Kept on the private disk: a group's pictures are only for whoever may see the event.
 */
final class Pictures
{
    private const FOLDER = 'calendar';

    /** @var array<string, array{int, int}> */
    private const SIZES = ['' => [1200, 600], '-s' => [480, 240]];

    /** @return string what stands in the event's "picture" column */
    public static function store(UploadedFile $file, string $field): string
    {
        $image = Core::read($file->getRealPath(), $field);
        $mark = Str::lower(Str::random(24));
        $kind = 'png';
        foreach (self::SIZES as $size => [$w, $h]) {
            [$bytes, $kind] = Core::encode(self::cut($image, $w, $h));
            Storage::disk('local')->put(self::FOLDER.'/'.$mark.$size.'.'.$kind, $bytes);
        }

        return $mark.'.'.$kind;
    }

    public static function drop(?string $picture): void
    {
        if ($picture !== null && $picture !== '') {
            Storage::disk('local')->delete(array_map(fn (string $size) => self::path($picture, $size === '-s'), array_keys(self::SIZES)));
            Storage::disk('public')->delete(Mailed::copy($picture));
        }
    }

    public static function path(string $picture, bool $small): string
    {
        return self::FOLDER.'/'.($small ? str_replace('.', '-s.', $picture) : $picture);
    }

    /** Its address has no ending: web servers look for those on the disk themselves. */
    public static function url(Event $event, bool $small = false): ?string
    {
        return $event->picture === null ? null : route('calendar.picture', ['event' => $event->id, 'mark' => strstr($event->picture, '.', true), 'size' => $small ? 'small' : null]);
    }

    /**
     * Files nobody uses anymore: an event that went with its group takes its row along, and not its picture. Once a day; those of
     * the last day stay, somebody may be saving one right now.
     */
    public static function sweep(): int
    {
        $disk = Storage::disk('local');
        $gone = 0;
        foreach (array_chunk($disk->files(self::FOLDER), 500) as $files) {
            $names = array_map(fn (string $f) => str_replace('-s.', '.', basename($f)), $files);
            $used = array_flip(Event::query()->whereIn('picture', array_values(array_unique($names)))->pluck('picture')->all());
            foreach ($files as $i => $file) {
                if (! isset($used[$names[$i]]) && $disk->lastModified($file) < time() - 86400) {
                    $disk->delete($file);
                    $gone++;
                }
            }
        }

        return $gone;
    }

    private static function cut(GdImage $image, int $w, int $h): GdImage
    {
        [$iw, $ih] = [imagesx($image), imagesy($image)];
        $scale = max($w / $iw, $h / $ih);
        [$sw, $sh] = [min($iw, max(1, (int) round($w / $scale))), min($ih, max(1, (int) round($h / $scale)))];
        $out = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255)); // a see-through one stands on white
        imagecopyresampled($out, $image, 0, 0, intdiv($iw - $sw, 2), intdiv($ih - $sh, 2), $w, $h, $sw, $sh);

        return $out;
    }
}
