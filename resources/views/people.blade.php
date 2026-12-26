{{-- Everybody who said something about one date --}}
<div class="cal-everyone">
    <div class="cal-all-top"><h2 class="cal-h2" id="cal-people-title" tabindex="-1">{{ __('calendar::going.who') }}</h2><button type="button" class="cal-round" data-cal-close aria-label="{{ __('calendar::messages.close') }}"><x-fw::icon name="close" size="20" /></button></div>
    <p class="cal-muted"><bdi>{{ $o->title() }}</bdi>, {{ $words->when($o) }}</p>
    @if ($isHost)
        <div class="cal-people-add"><x-fw::input type="search" id="cal-add" wire:model.live.debounce.300ms="who" maxlength="60" autocomplete="off" :placeholder="__('calendar::going.add_who')" :aria-label="__('calendar::going.add')" />
            @if ($error !== '')<p class="fw-error" role="alert">{{ $error }}</p>@endif
            @if ($found->isNotEmpty())<ul class="cal-found">@foreach ($found as $u)@if (in_array($u->id, $cant, true))<li wire:key="cant-{{ $u->id }}" class="is-cant"><x-fw::avatar :member="$u" size="30" alt="" /><b>{{ $u->display_name }}</b><small>{{ __('calendar::going.cant') }}</small></li>@continue @endif<li><button type="button" wire:key="add-{{ $u->id }}" wire:click="add({{ $u->id }})"><x-fw::avatar :member="$u" size="30" alt="" /><b>{{ $u->display_name }}</b><small>{{ '@'.$u->handle }}</small></button></li>@endforeach</ul>@if ($found->whereNotIn('id', $cant)->isNotEmpty())<p class="cal-muted">{{ __('calendar::going.add_help') }}</p>@endif
            @elseif (mb_strlen(trim($who)) > 1)<p class="cal-muted" role="status">{{ __('calendar::going.nobody_found') }}</p>@endif</div>
    @endif
    @foreach ($places as $state => $some)
        @php $all = $counts[$state] + ($state === 'going' ? $asked : 0); @endphp
        @if ($all > 0)
            <section aria-label="{{ __('calendar::going.all_'.$state) }}"><h3>{{ __('calendar::going.all_'.$state) }} <span>{{ $words->number($all) }}@if ($state === 'going' && $guests > 0) {{ trans_choice('calendar::going.with_guests', $guests, ['count' => $words->number($guests)]) }}@endif</span></h3>
                <ul>@foreach ($some as $i => $p)@if ($u = $users->get($p->user))<li wire:key="{{ $state }}-{{ $u->id }}">@if ($state === 'waiting')<em>{{ $words->number($i + 1) }}</em>@endif @if (! $seen($p))<span class="cal-muted">{{ __('calendar::going.somebody') }}</span></li>@continue @endif<a href="{{ $u->profileUrl() }}"><x-fw::avatar :member="$u" size="34" alt="" /><b>{{ $u->display_name }}</b></a>@if ($u->id === auth()->id())<span class="cal-chip">{{ __('calendar::going.you') }}</span>@elseif ($p->by !== null)<small>{{ __('calendar::going.'.($p->isAsked() ? 'not_yet' : 'off_by_hosts')) }}</small>@endif @if ($p->guests > 0)<small>{{ trans_choice('calendar::going.brings', $p->guests, ['count' => $words->number($p->guests)]) }}</small>@endif
                    @if ($isHost && $state !== 'no')<button type="button" class="cal-round" wire:click="takeOff({{ $u->id }})" aria-label="{{ __('calendar::going.take_off', ['name' => $u->display_name]) }}"><x-fw::icon name="close" size="16" /></button>@endif</li>@endif @endforeach</ul>
                @if ($state === 'going' && $asked > 0)<p class="cal-muted">{{ trans_choice('calendar::going.some_asked', $asked, ['count' => $words->number($asked)]) }}</p>@endif
                @if ($counts[$state] > $some->count())<p><button type="button" class="cal-tl" wire:click="more">{{ __('calendar::going.show_more') }}</button></p>@endif</section>
        @endif
    @endforeach
    @if (array_sum($counts) + $asked === 0)<p class="cal-muted">{{ __('calendar::going.nobody') }}</p>@endif
</div>
