<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Content\RichText;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * What it is, and who runs it. When and where it is stands in its times.
 *
 * @property int $id
 * @property string $title
 * @property string|null $line one sentence, shown large
 * @property string|null $body
 * @property string|null $art one of Art::NAMES; empty: the category's
 * @property string|null $picture their own picture, see Pictures
 * @property bool $draft only its hosts see it
 * @property Carbon|null $asked_at a draft that waits for a yes, see Waiting
 * @property string|null $refused or got a no, and why
 * @property Carbon|null $changed_at since the team's yes, by somebody who can only suggest
 * @property int|null $changed_by
 * @property string|null $changed_what some of Waiting::WHAT, with commas
 * @property int|null $category_id
 * @property int|null $group_id empty: for everybody
 * @property int|null $user_id
 * @property Carbon|null $needs_host_at
 * @property Carbon|null $canceled_at
 * @property int|null $canceled_by
 * @property string|null $canceled_why
 * @property bool $signup can people say whether they come?
 * @property int|null $places how many; empty: no limit
 * @property int $guests how many each may bring
 * @property int|null $closes minutes before it begins; empty: until it's over
 * @property bool $waits is there a waiting list?
 * @property string $signup_for all, group or hosts
 * @property int|null $signup_group_id
 * @property int $turn
 * @property int|null $post_id its discussion
 * @property bool $talk a draft: open a discussion when it's published
 * @property int|null $tag_id and under which tag
 * @property string|null $came by which a file knows it, see Bring\Bringing
 * @property string|null $came_print what the file said the last time
 * @property int|null $file_id
 * @property Carbon|null $next_at
 * @property Carbon|null $next_until
 */
final class Event extends Model
{
    /** One of a Source, and in no table: where it leads instead. */
    public ?string $address = null;

    /** And whether it's one of the reader's own plans. */
    public bool $yours = false;

    protected $table = 'forumwright_calendar_events';

    protected $fillable = ['title', 'line', 'body', 'art', 'picture', 'draft', 'asked_at', 'refused', 'category_id', 'group_id', 'user_id', 'signup', 'places', 'guests', 'closes', 'waits', 'signup_for', 'signup_group_id', 'talk', 'tag_id', 'came', 'came_print', 'file_id'];

    /** What the table says for a new one, so nobody has to read it again. */
    protected $attributes = ['signup' => true, 'guests' => 0, 'waits' => true, 'signup_for' => 'all', 'turn' => 0, 'talk' => false];

    protected $casts = ['draft' => 'boolean', 'asked_at' => 'datetime', 'changed_at' => 'datetime', 'changed_by' => 'integer', 'category_id' => 'integer', 'group_id' => 'integer', 'user_id' => 'integer', 'signup' => 'boolean', 'places' => 'integer', 'guests' => 'integer', 'closes' => 'integer', 'waits' => 'boolean', 'signup_group_id' => 'integer', 'turn' => 'integer', 'post_id' => 'integer', 'talk' => 'boolean', 'tag_id' => 'integer', 'file_id' => 'integer', 'needs_host_at' => 'datetime', 'canceled_at' => 'datetime', 'next_at' => 'datetime', 'next_until' => 'datetime'];

    /** @return HasMany<Time, $this> in the order in which they come */
    public function times(): HasMany
    {
        return $this->hasMany(Time::class)->orderBy('first_on');
    }

    /** @return HasMany<OneDate, $this> */
    public function dates(): HasMany
    {
        return $this->hasMany(OneDate::class)->orderBy('day');
    }

    /** Whoever saves it, and from wherever: what's in the table is safe to show. */
    public function setBodyAttribute(?string $body): void
    {
        $body = trim((string) $body) === '' ? '' : RichText::written(trim((string) $body), (string) ($this->attributes['body'] ?? ''));
        // Core deletes a picture that's in no post or article after a day, and shows it to nobody else until then: rather none than a hole
        $body = trim((string) preg_replace('~<img\b[^>]*>~i', '', $body));
        $this->attributes['body'] = $body === '' ? null : $body;
    }

    /** Its address: "12-tuesday-bake-along". Only the number counts, so a new title breaks no link. */
    public function url(?int $day = null): string
    {
        $slug = Str::limit(Str::slug($this->title), 60, '');

        return route('calendar.event', array_filter(['event' => $this->id.($slug === '' ? '' : '-'.$slug), 'day' => $day === null ? null : Day::text($day)]));
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> who made it */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** @return BelongsToMany<User, $this> */
    public function hosts(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'forumwright_calendar_hosts')->orderByPivot('position');
    }
}
