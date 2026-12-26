<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\When;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One date of an event that something has happened to: it was moved, canceled, or got a place of its own.
 *
 * @property int $id
 * @property int $event_id
 * @property int $day the day the rule gives. It's this date's name and stays, wherever the date is moved
 * @property int|null $moved_on
 * @property int|null $moved_over_on
 * @property int|null $from_minute
 * @property int|null $to_minute
 * @property int $days
 * @property string|null $zone
 * @property string|null $title
 * @property string|null $place
 * @property string|null $area
 * @property bool|null $place_hidden
 * @property bool|null $online
 * @property string|null $link
 * @property bool|null $link_hidden
 * @property Carbon|null $canceled_at
 * @property int|null $canceled_by
 * @property string|null $canceled_why
 */
final class OneDate extends Model
{
    public $timestamps = false;

    protected $table = 'forumwright_calendar_dates';

    protected $guarded = [];

    protected $casts = ['event_id' => 'integer', 'day' => AsDay::class, 'moved_on' => AsDay::class, 'moved_over_on' => AsDay::class, 'from_minute' => 'integer', 'to_minute' => 'integer', 'days' => 'integer',
        'place_hidden' => 'boolean', 'online' => 'boolean', 'link_hidden' => 'boolean', 'canceled_at' => 'datetime'];

    /** When it is instead, or null when it's still where the rule puts it. */
    public function when(): ?When
    {
        if ($this->moved_on === null) {
            return null;
        }

        return $this->from_minute === null ? When::whole($this->moved_on, $this->days) : When::timed($this->moved_on, $this->from_minute, (int) $this->to_minute, (string) $this->zone);
    }

    public function setWhen(?When $when): self
    {
        return $this->fill(['moved_on' => $when?->first, 'moved_over_on' => $when?->over(), 'from_minute' => $when?->from, 'to_minute' => $when?->to, 'days' => $when->days ?? 1, 'zone' => $when?->zone]);
    }

    /** Nothing is different about it anymore, so the row can go. */
    public function isPlain(): bool
    {
        return $this->moved_on === null && $this->canceled_at === null && array_filter($this->only(Time::OWN), fn (mixed $v) => $v !== null) === [];
    }
}
