<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\By;
use Forumwright\Calendar\Dates\Rule;
use Forumwright\Calendar\Dates\Unit;
use Forumwright\Calendar\Dates\When;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When and where an event is, from one day to another. Most events have one of these. "March 16 and all later ones" ends it and
 * begins the next, so the event stays one: with its page, its discussion and the people who are going.
 *
 * @property int $id
 * @property int $event_id
 * @property int $first_on
 * @property int $last_on
 * @property int $over_on
 * @property int|null $from_minute
 * @property int|null $to_minute
 * @property int $days
 * @property string|null $zone
 * @property string|null $unit
 * @property int $every
 * @property int $weekdays
 * @property string|null $by
 * @property int|null $nth
 * @property int $week_start
 * @property int|null $count
 * @property string|null $title
 * @property string|null $place
 * @property string|null $area
 * @property bool|null $place_hidden
 * @property bool|null $online
 * @property string|null $link
 * @property bool|null $link_hidden empty counts as hidden: a link nobody decided about is only for people who are going
 * @property Carbon|null $canceled_at
 * @property int|null $canceled_by
 * @property string|null $canceled_why
 */
final class Time extends Model
{
    /** What a date can have of its own. */
    public const OWN = ['title', 'place', 'area', 'place_hidden', 'online', 'link', 'link_hidden'];

    public $timestamps = false;

    protected $table = 'forumwright_calendar_times';

    protected $guarded = [];

    protected $casts = ['event_id' => 'integer', 'first_on' => AsDay::class, 'last_on' => AsDay::class, 'over_on' => AsDay::class, 'from_minute' => 'integer', 'to_minute' => 'integer', 'days' => 'integer',
        'every' => 'integer', 'weekdays' => 'integer', 'nth' => 'integer', 'week_start' => 'integer', 'count' => 'integer', 'place_hidden' => 'boolean', 'online' => 'boolean', 'link_hidden' => 'boolean', 'canceled_at' => 'datetime'];

    private ?When $when = null;

    public function when(): When
    {
        if ($this->when !== null) {
            return $this->when;
        }
        $rule = $this->unit === null ? null : new Rule(Unit::from($this->unit), $this->every, array_values(array_filter(range(0, 6), fn (int $d) => ($this->weekdays >> $d & 1) === 1)), By::from($this->by ?? 'date'), $this->nth, $this->week_start);
        $when = $this->from_minute === null
            ? When::whole($this->first_on, $this->days, $rule)
            : When::timed($this->first_on, $this->from_minute, (int) $this->to_minute, (string) $this->zone, $rule);

        return $this->when = $when->until($this->last_on);
    }

    public function setWhen(When $when): self
    {
        $rule = $when->rule;
        $this->fill([
            'first_on' => $when->first, 'last_on' => $when->last, 'over_on' => $when->over(),
            'from_minute' => $when->from, 'to_minute' => $when->to, 'days' => $when->days, 'zone' => $when->zone,
            'unit' => $rule?->unit->value, 'every' => $rule->every ?? 1, 'weekdays' => array_sum(array_map(fn (int $d) => 1 << $d, $rule->weekdays ?? [])),
            'by' => $rule?->by->value, 'nth' => $rule?->nth, 'week_start' => $rule->weekStart ?? 1,
        ]);
        $this->when = null;

        return $this;
    }
}
