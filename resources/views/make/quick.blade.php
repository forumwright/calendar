<form class="cal-quick" wire:submit="save">
    <div class="cal-all-top"><h2 class="cal-h2" id="cal-quick-title">{{ __('calendar::make.new') }}</h2><button type="button" class="cal-round" data-cal-close aria-label="{{ __('calendar::messages.close') }}"><x-fw::icon name="close" size="20" /></button></div>
    <label class="cal-quick-line"><x-fw::icon name="sparkle" size="22" /><input type="text" wire:model.live.debounce.250ms="text" maxlength="300" autocomplete="off" enterkeyhint="done" placeholder="{{ $day === null ? __('calendar::make.what_and_when') : __('calendar::make.what') }}" aria-label="{{ $day === null ? __('calendar::make.what_and_when') : __('calendar::make.what') }}" aria-describedby="cal-quick-heard" @error('text') aria-invalid="true" @enderror></label>
    @error('text')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
    <div id="cal-quick-heard" class="cal-heard" aria-live="polite">
        @if (trim($text) === '' && $day === null)
            <p class="cal-muted">{{ __('calendar::make.like_you_say_it') }}</p>
            <div class="cal-examples">@foreach ($examples as $i => $e)<button type="button" wire:click="example({{ $i }})"><x-fw::icon name="sparkle" size="16" /><span>{{ $e }}</span></button>@endforeach</div>
        @else
            <div class="cal-chips">
                @if ($heard->day !== null)<span><x-fw::icon name="calendar" size="17" /><b>{{ $heard->until !== null ? $words->days($heard->day, $heard->until) : $words->dated($heard->day) }}</b></span>
                    @if ($heard->from !== null)<span><x-fw::icon name="clock" size="17" /><b>{{ $words->span($heard->from, (int) $heard->to) }}</b></span>
                    @elseif (! collect($heard->asks)->keys()->contains(fn ($k) => str_starts_with($k, 'hour:')))<span><x-fw::icon name="clock" size="17" />{{ __('calendar::messages.all_day') }}</span>@endif
                @elseif ($heard->asks === [])<span class="is-ask"><x-fw::icon name="calendar" size="17" />{{ __('calendar::make.when_hint') }}</span>@endif
                @if ($heard->rule && $heard->day !== null)<span><x-fw::icon name="calendar:repeat" size="17" />{{ $words->rule($heard->rule, $heard->day) }}@if ($heard->times !== null), {{ $words->times($heard->times) }}@elseif ($heard->ends !== null), {{ __('calendar::messages.until_day', ['day' => $words->dated($heard->ends)]) }}@endif</span>@endif
                @if ($heard->place !== null)<span><x-fw::icon name="pin" size="17" />{{ $heard->place }}</span>@endif
                @if ($heard->online)<span><x-fw::icon name="video" size="17" />{{ $heard->link !== null ? \Illuminate\Support\Str::limit(preg_replace('~^https?://~i', '', $heard->link), 30) : __('calendar::messages.online') }}</span>@endif
                @if ($heard->places !== null)<span><x-fw::icon name="users" size="17" />{{ trans_choice('calendar::going.preview', $heard->places, ['count' => $words->number($heard->places)]) }}</span>@endif
                @if ($heard->title === '' && trim($text) !== '')<span class="is-ask"><x-fw::icon name="edit" size="17" />{{ __('calendar::make.title_hint') }}</span>@endif
            </div>
            {{-- It could be one or the other. Nothing is saved before somebody has said which. --}}
            @foreach ($heard->asks as $key => $choices)
                <div class="cal-hint cal-which" role="group" aria-label="{{ __('calendar::make.which') }}" wire:key="ask-{{ $key }}"><x-fw::icon name="help" size="19" /><b>{{ __('calendar::make.which') }}</b><span>@foreach ($choices as $value => $says)<button type="button" wire:click="answer(@js($key), @js((string) $value))">{{ $says }}</button>@endforeach</span></div>
            @endforeach
            @if ($elsewhere)<p class="cal-muted cal-zone"><x-fw::icon name="globe" size="16" /><span>{{ __('calendar::make.here_time', ['city' => $elsewhere]) }}</span></p>@endif
            @if ($clash)<div class="cal-hint"><x-fw::icon name="info" size="19" /><span><b>{{ __('calendar::make.clash') }}</b> <bdi>{{ $clash->title() }}</bdi>, {{ $words->span((int) $clash->from, (int) $clash->to) }}.</span></div>@endif
        @endif
    </div>
    @if ($categories->all()->isNotEmpty())
        <fieldset class="cal-pick"><legend class="cal-said">{{ __('calendar::make.category') }}</legend><div class="cal-cats">
            @foreach ($categories->all() as $c)<button type="button" class="cal-cat" style="--c: {{ $c->color }}" wire:click="pick({{ $c->id }})" aria-pressed="{{ ($category ?? $categories->all()->first()->id) === $c->id ? 'true' : 'false' }}"><i></i>{{ $c->name }}</button>@endforeach
        </div></fieldset>
    @endif
    <div class="cal-acts"><x-fw::button look="quiet" wire:click="more">{{ __('calendar::make.more') }}</x-fw::button><x-fw::button type="submit" :disabled="! $heard->isReady() || $when === null">{{ __($freely ? 'calendar::make.save' : 'calendar::make.do_ask') }}</x-fw::button></div>
</form>
