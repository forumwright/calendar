<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Content\RichText;

/** Links in what somebody wrote, by the rule core has for posts: whoever can't post links yet can't put any into an event either. */
final class Links
{
    /** Is there a link that wasn't there before? Those of somebody else may stay when a text is changed. */
    public static function added(string $new, string $old = ''): bool
    {
        if (! RichText::hasLink($new)) {
            return false;
        }
        $found = self::in($new);

        return $found === [] || array_diff($found, self::in($old)) !== [];
    }

    /** @return list<string> */
    private static function in(string $html): array
    {
        preg_match_all('~<a\b[^>]*?\shref\s*=\s*["\']?([^"\'\s>]+)~i', $html, $links);
        preg_match_all('~(?:https?://|\bwww\.)[^\s<>"\']+~i', RichText::plain($html), $bare);
        $all = array_map(fn (string $l) => rtrim(html_entity_decode($l, ENT_QUOTES | ENT_HTML5), '.,;:!?)'), [...$links[1], ...$bare[0]]);

        return array_values(array_unique(array_filter($all, fn (string $l) => preg_match('~^/@\w{1,30}$~', $l) !== 1))); // a mention isn't one
    }
}
