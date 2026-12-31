# Your dates on the calendar

Your extension has dates of its own: live lessons, matches, deadlines. The calendar shows them beside its events, in every view, and gives them a word and a color in its filter. They stay yours: whoever taps one goes to your page. Nobody signs up for them, changes them or cancels them in the calendar.

In your `extend.php`. The check lets your extension work without the calendar, too:

```php
use Forumwright\Calendar\Extend\Dates;

return [
    // …
    ...(class_exists(Dates::class) ? [
        (new Dates)->from('live', label: 'school::messages.live_lessons', color: '#0f6a92', source: LiveLessons::class, art: 'lamp'),
    ] : []),
];
```

And the class that gives them:

```php
use Carbon\CarbonImmutable;
use Forumwright\Calendar\Sources\Entry;
use Forumwright\Calendar\Sources\Source;
use Forumwright\Models\User;

final class LiveLessons implements Source
{
    public function dates(CarbonImmutable $from, CarbonImmutable $to, ?User $reader): iterable
    {
        $mine = $reader === null ? [] : Enrollment::query()->where('user_id', $reader->id)->pluck('course_id')->all();
        $lessons = Lesson::query()->with('course')->where('ends_at', '>', $from)->where('starts_at', '<', $to)->visibleTo($reader)->limit(500)->get();

        foreach ($lessons as $lesson) {
            yield Entry::at($lesson->title, $lesson->url(), $lesson->starts_at, $lesson->ends_at, online: true, yours: in_array($lesson->course_id, $mine));
        }
    }
}
```

`Entry::at()` is from one moment to another. `Entry::days('Homework is due', $url, '2027-03-18')` is a whole day, or several with `days: 2`.

**You decide who sees what.** `$reader` is null for a guest. The calendar keeps nothing of a member's answer for the next reader. Its block on a homepage is drawn for many people at once, so it always asks as a guest, and keeps that drawing for a minute.

**`yours: true`** puts a date under "I'm going", and it can be "Next for you". Only say so when it's in this reader's own plans.

**`canceled: true`** crosses it out.

**How often you're asked:** two or three times for a page of the calendar, and for the block about once a minute, for the next 60 days. Make a fixed number of queries, however many dates there are. The calendar takes the first 500.

**When yours fails,** the calendar is there without your dates, and the log has your extension's name. When an answer takes more than two seconds, you aren't asked again for five minutes.

**The color** needs to be dark enough for white letters on it. **The drawing** is one of `table`, `stage`, `stall`, `field`, `mug`, `lamp`, `map` or `trophy`.

`Source`, `Entry` and `Extend\Dates` stay as they are within a major version.
