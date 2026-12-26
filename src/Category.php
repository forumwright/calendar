<?php

namespace Forumwright\Calendar;

use Illuminate\Database\Eloquent\Model;

/**
 * What kind of thing it is. Its color runs through every page.
 *
 * @property int $id
 * @property string $name
 * @property string $color
 * @property string $art one of Art::NAMES
 * @property int $position
 * @property bool $signup whether a new event of it begins with signing up
 */
final class Category extends Model
{
    public $timestamps = false;

    protected $table = 'forumwright_calendar_categories';

    protected $fillable = ['name', 'color', 'art', 'position', 'signup'];

    protected $attributes = ['signup' => true];

    protected $casts = ['position' => 'integer', 'signup' => 'boolean'];
}
