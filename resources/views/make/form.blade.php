@php
    use Forumwright\Calendar\Dates\Day;
    use Forumwright\Calendar\Look\Art;
    use Forumwright\Calendar\Reader;
    $picked = $categories->get($category);
    $color = $picked->color ?? Art::COLOR;
    $scene = $art !== '' ? $art : ($picked->art ?? 'table');
    $first = $when?->first;
    $here = $when === null || $when->isWhole() ? null : $when->moments($when->first, $reader->zone);
    [$hereDay, $hereFrom] = $here === null ? [$first, null] : \Forumwright\Calendar\Dates\Clock::local($here[0], $reader->zone);
    $hereTo = $here === null ? null : \Forumwright\Calendar\Dates\Clock::local($here[1], $reader->zone)[1];
    $error = fn (string $f) => $errors->first($f);
@endphp
<form class="cal-make" wire:submit="save" novalidate>
    <div class="cal-make-in">
        @includeWhen($elsewhere !== [], 'calendar::parts.elsewhere', ['away' => true])
        <section class="fw-card cal-form"><h2 class="cal-h3">{{ __('calendar::make.head_what') }}</h2>
            <x-fw::field :label="__('calendar::make.title')" name="title"><x-fw::input id="cal-f-title" wire:model.live.debounce.400ms="title" maxlength="120" required autocomplete="off" /></x-fw::field>
            <x-fw::field :label="__('calendar::make.line')" name="line" :help="__('calendar::make.line_help')"><x-fw::input id="cal-f-line" wire:model.blur="line" maxlength="200" autocomplete="off" /></x-fw::field>
            <div class="fwk-field"><label for="cal-f-body" id="cal-f-body-label">{{ __('calendar::make.body') }}</label>
                <div wire:ignore><textarea id="cal-f-body" {!! $editor !!} data-fw-editor-open wire:model="body" rows="5" maxlength="20000" class="fw-input"></textarea></div>
                @if ($m = $error('body'))<p class="fw-error" role="alert">{{ $m }}</p>@endif</div>
            @if ($categories->all()->isNotEmpty())
                <fieldset class="cal-pick"><legend>{{ __('calendar::make.category') }}</legend><div class="cal-cats">
                    @foreach ($categories->all() as $c)<label class="cal-cat is-one" style="--c: {{ $c->color }}"><input type="radio" name="category" value="{{ $c->id }}" wire:model.live.number="category"><i></i><span>{{ $c->name }}</span></label>@endforeach
                </div></fieldset>
            @endif
            <fieldset class="cal-pick"><legend>{{ __('calendar::make.picture') }}</legend>
                <div class="cal-scenes">
                    @foreach (Art::NAMES as $name)<button type="button" wire:click="draw('{{ $name }}')" aria-pressed="{{ $scene === $name && ! $upload && ! $picture ? 'true' : 'false' }}" aria-label="{{ __('calendar::make.arts.'.$name) }}">{{ $art0->draw($name, $color) }}</button>@endforeach
                    @if ($uploads)<label @class(['cal-upload', 'is-on' => $upload || $picture])><x-fw::icon name="upload" size="20" /><span wire:loading.remove wire:target="upload">{{ __('calendar::make.own_picture') }}</span><span wire:loading wire:target="upload" role="status">{{ __('calendar::make.uploading') }}</span><input type="file" wire:model="upload" accept="image/jpeg,image/png,image/gif,image/webp"></label>@endif
                </div>
                @if ($m = $error('upload'))<p class="fw-error" role="alert">{{ $m }}</p>@endif</fieldset>
        </section>

        <section class="fw-card cal-form"><div class="cal-form-top"><h2 class="cal-h3">{{ __('calendar::make.head_when') }}</h2><x-fw::switch :label="__('calendar::make.all_day')" wire:model.live="whole" /></div>
            <div class="cal-two">
                <fieldset class="cal-pair"><legend>{{ __('calendar::make.starts') }}</legend>
                    <x-fw::input type="date" id="cal-f-day" wire:model.live="startsOn" min="1970-01-01" max="2199-12-31" :aria-label="__('calendar::make.starts').', '.__('calendar::make.day')" />
                    @unless ($whole)<x-fw::input type="time" wire:model.live="startsAt" :aria-label="__('calendar::make.starts').', '.__('calendar::make.time')" />@endunless</fieldset>
                <fieldset class="cal-pair"><legend>{{ $whole ? __('calendar::make.last_day') : __('calendar::make.ends') }}</legend>
                    @if ($whole || $endsOn !== '')<x-fw::input type="date" wire:model.live="endsOn" :min="$startsOn" max="2199-12-31" :aria-label="__('calendar::make.ends').', '.__('calendar::make.day')" />@endif
                    @unless ($whole)<x-fw::input type="time" wire:model.live="endsAt" :aria-label="__('calendar::make.ends').', '.__('calendar::make.time')" />@endunless
                    @if (! $whole && $endsOn === '')<button type="button" class="cal-tl" wire:click="$set('endsOn', '{{ $startsOn }}')">{{ __('calendar::make.other_day') }}</button>@endif</fieldset>
            </div>
            @if ($m = $error('startsOn'))<p class="fw-error" role="alert">{{ $m }}</p>@endif
            @if ($whole)<p class="cal-muted">{{ __('calendar::make.all_day_help') }}</p>
            @elseif ($when)
                <p class="cal-muted" aria-live="polite">{{ $words->lasts($when->to - $when->from) }}@if ($endsOn === '' && $when->to > 1440). {{ __('calendar::make.next_day') }}@endif</p>
                <div class="cal-note"><x-fw::icon name="globe" size="19" /><span>@if ($zone !== $reader->zone){{ __('calendar::make.for_you', ['city' => Reader::city($reader->zone), 'time' => ($hereDay !== $when->first ? $words->short($hereDay).', ' : '').$words->clock($hereFrom)]) }} @endif{{ __('calendar::make.everybody_own') }}</span>
                    <x-fw::time-zone wire:model.live="zone" :value="$zone" :aria-label="__('calendar::make.zone')" /></div>
                @if ($startsAt === '00:00' && $endsAt === '23:59')<div class="cal-hint"><x-fw::icon name="info" size="19" /><span>{{ __('calendar::make.whole_day') }}</span><button type="button" class="cal-tl" wire:click="$set('whole', true)">{{ __('calendar::make.make_whole') }}</button></div>@endif
                @if ($clash)<div class="cal-hint"><x-fw::icon name="info" size="19" /><span><b>{{ __('calendar::make.clash') }}</b> <bdi>{{ $clash->title() }}</bdi>, {{ $words->span((int) $clash->from, (int) $clash->to) }}. {{ __('calendar::make.clash_fine') }}</span></div>@endif
            @endif
        </section>

        <section class="fw-card cal-form"><h2 class="cal-h3">{{ __('calendar::make.head_again') }}</h2>
            <div class="cal-seg" role="group" aria-label="{{ __('calendar::make.how_often') }}">@foreach (['never', 'day', 'week', 'month', 'year'] as $u)<button type="button" wire:click="again('{{ $u }}')" aria-pressed="{{ $repeat === $u ? 'true' : 'false' }}">{{ __('calendar::make.often.'.$u) }}</button>@endforeach</div>
            @if ($repeat !== 'never')
                @php $nth = $first === null ? 1 : intdiv(Day::parts($first)[2] - 1, 7) + 1; $weekdayName = $first === null ? '' : $words->day($first, 'EEEE'); $isLast = $first !== null && Day::parts($first)[2] > Day::inMonth(...array_slice(Day::parts($first), 0, 2)) - 7; $isEnd = $first !== null && Day::parts($first)[2] === Day::inMonth(...array_slice(Day::parts($first), 0, 2)); @endphp
                <div class="cal-again"><span class="cal-step">{{ __('calendar::make.every') }} <button type="button" wire:click="step('every', -1)" aria-label="{{ __('calendar::make.fewer') }}" @disabled($every < 2)>–</button><b aria-live="polite">{{ $words->number($every) }}</b><button type="button" wire:click="step('every', 1)" aria-label="{{ __('calendar::make.more_of') }}">+</button> {{ trans_choice('calendar::make.units.'.$repeat, $every) }}</span>
                    @if ($repeat === 'week')<span class="cal-weekdays" role="group" aria-label="{{ __('calendar::make.days') }}">@for ($i = 0; $i < 7; $i++)@php $d = ($reader->weekStart() + $i) % 7; @endphp<button type="button" wire:click="weekday({{ $d }})" aria-pressed="{{ in_array($d, array_map(intval(...), $weekdays), true) ? 'true' : 'false' }}" aria-label="{{ $words->day(3 + $d, 'EEEE') }}">{{ $words->day(3 + $d, 'EEEEE') }}</button>@endfor</span>
                    @elseif (($repeat === 'month' || $repeat === 'year') && $first !== null)
                        @include('calendar::make.pick', ['name' => 'by', 'quiet' => true, 'label' => __('calendar::make.which_day'), 'options' => array_filter(['date' => $repeat === 'year' ? $words->day($first, 'MMMMd') : __('calendar::make.by_date', ['date' => $words->ordinal(Day::parts($first)[2])]), 'nth' => __('calendar::make.by_nth.'.$nth, ['day' => $weekdayName]), 'lastday' => $isLast || $by === 'lastday' ? __('calendar::make.by_lastday', ['day' => $weekdayName]) : null, 'last' => $isEnd || $by === 'last' ? __('calendar::make.by_last') : null])])
                    @endif</div>
                <div class="cal-again">@include('calendar::make.pick', ['name' => 'until', 'label' => __('calendar::make.until'), 'options' => __('calendar::make.untils')])
                    @if ($until === 'on')<x-fw::input type="date" wire:model.live="untilOn" :min="$startsOn" max="2199-12-31" :aria-label="__('calendar::make.until_day')" />
                    @elseif ($until === 'times')<span class="cal-step"><button type="button" wire:click="step('times', -1)" aria-label="{{ __('calendar::make.fewer') }}">–</button><b aria-live="polite">{{ $words->number($times) }}</b><button type="button" wire:click="step('times', 1)" aria-label="{{ __('calendar::make.more_of') }}">+</button></span>@endif</div>
                @if ($when?->rule)
                    <div class="cal-sentence" aria-live="polite"><x-fw::icon name="calendar:repeat" size="21" /><div><b>{{ $words->rule($when->rule, $when->first) }}@if ($when->last !== Day::FOREVER), {{ $until === 'times' ? $words->times($times) : __('calendar::messages.until_day', ['day' => $words->dated($when->last)]) }}@endif.</b>
                        <p>@foreach ($dates as $d)<span>{{ $words->day($d, 'MMMd') }}</span>@endforeach @if ($when->last === Day::FOREVER || $when->last > ($dates[5] ?? $when->last))<em>{{ __('calendar::make.and_so_on') }}</em>@endif</p>
                        @if ($by === 'date' && ($repeat === 'month' || $repeat === 'year') && $first !== null && Day::parts($first)[2] > 28)<small>{{ __('calendar::make.only_some_months') }}</small>@endif</div></div>
                @endif
            @endif
        </section>

        <section class="fw-card cal-form"><h2 class="cal-h3">{{ __('calendar::make.head_where') }}</h2>
            @include('calendar::make.pick', ['name' => 'where', 'quiet' => true, 'label' => __('calendar::make.where'), 'options' => __('calendar::make.wheres')])
            @if ($where === 'place' || $where === 'both')
                <x-fw::field :label="__('calendar::make.place')" name="place"><x-fw::input id="cal-f-place" wire:model.blur="place" maxlength="200" :placeholder="__('calendar::make.place_example')" /></x-fw::field>
                <x-fw::switch :label="__('calendar::make.place_hidden')" wire:model.live="placeHidden" />
                @if ($placeHidden)<x-fw::field :label="__('calendar::make.area')" name="area"><x-fw::input id="cal-f-area" wire:model.blur="area" maxlength="120" /></x-fw::field>@endif
            @endif
            @if ($where === 'online' || $where === 'both')
                <x-fw::field :label="__('calendar::make.link')" name="link" :help="__('calendar::make.link_help')"><x-fw::input id="cal-f-link" type="url" inputmode="url" wire:model.blur="link" maxlength="1000" placeholder="https://" autocomplete="off" /></x-fw::field>
                <x-fw::switch :label="__('calendar::make.link_hidden')" :help="__('calendar::make.link_hidden_help')" wire:model.live="linkHidden" />
            @endif
            @if ($groups->isNotEmpty() || $for !== 'all')
                @php $of = $for === 'all' ? null : $groups->firstWhere('id', (int) $for); @endphp
                <x-fw::field :label="__('calendar::make.who_sees')" name="for" :help="$of === null ? null : ($of->isPrivate() ? __('calendar::make.group_help') : __('calendar::make.group_open_help'))"><x-fw::select id="cal-f-for" wire:model.live="for" :value="$for" :options="($forAll ? ['all' => __('calendar::make.everybody')] : []) + $groups->mapWithKeys(fn ($g) => [$g->id => $g->name])->all()" /></x-fw::field>
            @endif
            <div class="fwk-field"><span class="cal-label">{{ __('calendar::make.hosts') }}</span>
                <div class="cal-people">@foreach ($run as $u)<span wire:key="host-{{ $u->id }}"><x-fw::avatar :member="$u" size="30" alt="" /><bdi>{{ $u->display_name }}</bdi>@if (count($hosts) > 1)<button type="button" wire:click="drop({{ $u->id }})" aria-label="{{ __('calendar::make.remove', ['name' => $u->display_name]) }}"><x-fw::icon name="close" size="15" /></button>@endif</span>@endforeach</div>
                @if (count($hosts) < \Forumwright\Calendar\Making\Form::HOSTS)<x-fw::input type="search" id="cal-f-who" wire:model.live.debounce.300ms="who" maxlength="60" autocomplete="off" :placeholder="__('calendar::make.add_host')" :aria-label="__('calendar::make.add_host')" />@endif
                @if ($people->isNotEmpty())<div class="cal-found">@foreach ($people as $u)<button type="button" wire:key="found-{{ $u->id }}" wire:click="add({{ $u->id }})"><x-fw::avatar :member="$u" size="32" alt="" /><span><bdi>{{ $u->display_name }}</bdi> <small>{{ '@'.$u->handle }}</small></span></button>@endforeach</div>@endif
                @if ($m = $error('who'))<p class="fw-error" role="alert">{{ $m }}</p>@endif
                <p class="fwk-help">{{ __('calendar::make.hosts_help') }}</p></div>
        </section>

        <section class="fw-card cal-form"><h2 class="cal-said">{{ __('calendar::going.signup') }}</h2>
            <x-fw::switch :label="__('calendar::going.signup')" :help="__('calendar::going.signup_help')" wire:model.live="signup" />
            @if ($signup)
                <div class="cal-two-fields"><x-fw::field :label="__('calendar::going.how_many')" name="places" :help="__('calendar::going.how_many_help')"><span class="cal-step"><button type="button" wire:click="room(-1)" aria-label="{{ __('calendar::make.fewer') }}" @disabled($places === '')>–</button><x-fw::input id="cal-f-places" inputmode="numeric" wire:model.live.debounce.400ms="places" maxlength="5" autocomplete="off" :placeholder="__('calendar::going.no_limit')" /><button type="button" wire:click="room(1)" aria-label="{{ __('calendar::make.more_of') }}">+</button></span></x-fw::field>
                    <div class="fwk-field"><span class="cal-label" id="cal-f-guests">{{ __('calendar::going.guests_each') }}</span><span class="cal-step" role="group" aria-labelledby="cal-f-guests"><button type="button" wire:click="step('guests', -1)" aria-label="{{ __('calendar::make.fewer') }}" @disabled($guests < 1)>–</button><b aria-live="polite">{{ $words->number($guests) }}</b><button type="button" wire:click="step('guests', 1)" aria-label="{{ __('calendar::make.more_of') }}">+</button></span></div></div>
                @include('calendar::make.pick', ['name' => 'closes', 'label' => __('calendar::going.until'), 'options' => __('calendar::going.closing')])
                @if ($repeat !== 'never')<p class="fwk-help">{{ __('calendar::going.until_each') }}</p>@endif
                @if ($places !== '')<x-fw::switch :label="__('calendar::going.waits')" :help="__('calendar::going.waits_help')" wire:model.live="waits" />@endif
                @include('calendar::make.pick', ['name' => 'signupFor', 'label' => __('calendar::going.for'), 'options' => $for === 'all' ? __('calendar::going.fors') : array_diff_key(__('calendar::going.fors'), ['group' => 1])])
                @if ($signupFor === 'group' && $for === 'all')<x-fw::field :label="__('calendar::going.which_group')" name="signupGroup"><x-fw::select id="cal-f-signup-group" wire:model.live="signupGroup" :value="$signupGroup" :options="['' => __('calendar::going.pick_group')] + $signupGroups->mapWithKeys(fn ($g) => [$g->id => $g->name])->all()" /></x-fw::field>@endif
            @endif
        </section>

        @if ($post !== null)
            @if ($for !== 'all' && $old->event->group_id === null)<div class="cal-note"><x-fw::icon name="chat" size="19" /><span>{{ __('calendar::talk.stays_open') }}</span></div>@endif
        @elseif ($mayTalk && ($old === null || $old->event->canceled_at === null))
            <section class="fw-card cal-form"><h2 class="cal-said">{{ __('calendar::talk.head') }}</h2>
                <x-fw::switch :label="__('calendar::talk.switch')" :help="__('calendar::talk.switch_help')" wire:model.live="talk" />
                @if ($talk && count($tags) > 1)<x-fw::field :label="__('calendar::talk.under')" name="tag"><x-fw::select id="cal-f-tag" wire:model.live="tag" :value="$tag" :options="$tags" /></x-fw::field>@endif
            </section>
        @endif
    </div>

    <aside class="cal-preview"><p class="cal-muted">{{ __('calendar::make.preview') }}</p>
        <div class="fw-card cal-preview-in" style="--c: {{ $color }}">
            <div class="cal-look-art">@if ($upload && ! $error('upload'))<img class="cal-photo" src="{{ $upload->temporaryUrl() }}" alt="">@elseif ($picture && $old?->event->picture)<img class="cal-photo" src="{{ \Forumwright\Calendar\Making\Pictures::url($old->event, true) }}" alt="">@else{{ $art0->draw($scene, $color) }}@endif
                @if ($hereDay !== null)@include('calendar::parts.tile', ['day' => $hereDay])@endif</div>
            <div class="cal-look-in">@if ($picked)<span class="cal-kind2">{{ $picked->name }}</span>@endif
                <h3 class="cal-h2 @if (trim($title) === '') is-none @endif" dir="auto">{{ trim($title) === '' ? __('calendar::make.no_name_yet') : $title }}</h3>
                @if ($when)<p class="cal-fact"><x-fw::icon name="clock" size="18" /><span><b>{{ $when->isWhole() ? $words->days($when->first, $when->first + $when->days - 1) : $words->long($hereDay) }}</b><small>{{ $when->isWhole() ? __('calendar::messages.all_day') : $words->span($hereFrom, $hereTo) }}</small></span></p>
                    @if ($when->rule)<p class="cal-fact"><x-fw::icon name="calendar:repeat" size="18" /><span>{{ $words->rule($when->rule, $when->first) }}</span></p>@endif @endif
                @if (($where === 'place' || $where === 'both') && trim($place) !== '')<p class="cal-fact"><x-fw::icon name="pin" size="18" /><span>{{ $placeHidden && trim($area) !== '' ? $area : $place }}</span></p>@elseif ($where === 'online')<p class="cal-fact"><x-fw::icon name="video" size="18" /><span>{{ __('calendar::messages.online') }}</span></p>@endif
                @if ($signup && (int) $places > 0)@php $said = trans_choice('calendar::going.preview', (int) $places, ['count' => $words->number((int) $places)]); @endphp<p class="cal-fact"><x-fw::icon name="users" size="18" /><span>{{ $waits ? __('calendar::going.preview_list', ['places' => $said]) : $said }}</span></p>@endif</div></div>
        @if ($errors->any())<p class="fw-error" role="alert">{{ $errors->first() }}</p>@endif
        @if (! $draft || $mayPublish)<x-fw::button type="submit" wire:loading.attr="disabled" wire:target="save,upload">{{ ($old === null || $draft) && ! $freely ? __('calendar::make.do_ask') : ($old === null ? __('calendar::make.save') : ($draft ? __('calendar::make.publish') : __('calendar::make.save_changes'))) }}</x-fw::button>@endif
        @if (($old === null || $draft) && ! $freely && $mayPublish)<p class="cal-muted cal-fine">{{ __('calendar::make.waits_help') }}</p>@endif
        @if ($old === null || $draft)<x-fw::button look="quiet" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save,upload">{{ $draft ? __('calendar::make.save_draft') : __('calendar::make.keep_draft') }}</x-fw::button>@endif
    </aside>

    @if ($asking && $old)
        @php $on = $words->day($old->first, 'MMMMd'); @endphp
        <dialog class="cal-dialog cal-ask" wire:key="ask" wire:ignore.self x-data x-init="$el.showModal()" x-on:cancel.prevent="$wire.back()" aria-labelledby="cal-ask-title"><div class="cal-look-in">
            <h2 class="cal-h2" id="cal-ask-title" tabindex="-1" autofocus>{{ __('calendar::make.which_dates') }}</h2>
            <p class="cal-muted">@if ($when && ! $when->isWhole() && ! $old->isWhole() && $hereDay === $old->first && $hereFrom !== $old->from){{ __('calendar::make.moving', ['title' => $old->title(), 'from' => $words->clock((int) $old->from), 'to' => $words->clock($hereFrom)]) }}@else{{ __('calendar::make.changing', ['title' => $old->title(), 'day' => $on]) }}@endif</p>
            <fieldset class="cal-scope"><legend class="cal-said">{{ __('calendar::make.which_dates') }}</legend>
                @foreach (['one', 'following', 'all'] as $s)<label><input type="radio" name="scope" value="{{ $s }}" wire:model.live="scope"><i></i><span><b>{{ __('calendar::make.'.$s, ['day' => $on]) }}</b><small>{{ __('calendar::make.'.$s.'_help') }}</small></span></label>@endforeach</fieldset>
            @if ($going > 0)<p class="cal-note"><x-fw::icon name="users" size="19" /><span>{{ trans_choice('calendar::going.stay', $going, ['count' => $words->number($going)]) }}</span></p>@endif
            <p class="cal-note"><x-fw::icon name="info" size="19" /><span>{{ __('calendar::make.same_for_all') }}</span></p>
            <div class="cal-acts"><x-fw::button look="quiet" wire:click="back">{{ __('calendar::make.back') }}</x-fw::button><x-fw::button wire:click="save({{ $keep ? 'true' : 'false' }})" wire:loading.attr="disabled">{{ __('calendar::make.change_'.$scope) }}</x-fw::button></div>
        </div></dialog>
    @endif
    {{ $art0->all() }}
</form>
