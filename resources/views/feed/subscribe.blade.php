{{-- What goes into somebody's own calendar, and how it gets there. In a box over the calendar, or as a page of its own. --}}
@php
    $web = preg_replace('~^https?://~i', 'webcal://', $address);
    $at = fn ($of) => route('calendar.subscribe', ['of' => $of]);
    [$secret, $box] = [in_array($of, \Forumwright\Calendar\Feed\Address::WHAT, true), $box ?? true];
@endphp
<div class="cal-look-in cal-sub">
    <div class="cal-sub-top"><div><h2 class="cal-h2" id="cal-dialog-title" tabindex="-1">{{ __('calendar::feed.title') }}</h2><p class="cal-muted">{{ __('calendar::feed.help') }}</p></div>@if ($box)<button type="button" class="cal-round" data-cal-close aria-label="{{ __('calendar::messages.close') }}"><x-fw::icon name="close" size="20" /></button>@endif</div>
    <nav class="cal-choose" aria-label="{{ __('calendar::feed.which') }}">
        @foreach ($choices as $c)<a href="{{ $at($c) }}" rel="nofollow" data-cal-box data-cal-key="{{ $c }}" @if ($of === $c) aria-current="true" @endif><i></i><span><b>{{ __('calendar::feed.'.$c)[0] }}</b><small>{{ __('calendar::feed.'.$c)[1] }}</small></span></a>@endforeach
        @if ($categories->isNotEmpty())<a href="{{ $at(($category ?? $categories->first())->id) }}" rel="nofollow" data-cal-box data-cal-key="category" @if ($of === 'category') aria-current="true" @endif><i></i><span><b>{{ $category === null ? __('calendar::feed.category')[0] : __('calendar::feed.only', ['category' => $category->name]) }}</b><small>{{ __('calendar::feed.category')[1] }}</small></span></a>@endif
    </nav>
    @if ($of === 'category')<nav class="cal-cats" aria-label="{{ __('calendar::messages.categories') }}">@foreach ($categories as $c)<a class="cal-cat" style="--c: {{ $c->color }}" href="{{ $at($c->id) }}" rel="nofollow" data-cal-box data-cal-key="c{{ $c->id }}" @if ($c->is($category)) aria-current="true" @endif><i></i>{{ $c->name }}</a>@endforeach</nav>@endif
    <div class="cal-sub-to">
        <a class="fw-btn fwk-btn fw-btn-primary" href="{{ $web }}">{{ __('calendar::feed.apple') }}</a>{{-- the toolkit's button only takes addresses of web pages --}}
        <x-fw::button look="ghost" :href="'https://calendar.google.com/calendar/render?cid='.rawurlencode($web)" target="_blank" rel="noopener noreferrer">{{ __('calendar::feed.google') }}</x-fw::button>
        <x-fw::button look="ghost" :href="'https://outlook.live.com/calendar/0/addfromweb?url='.rawurlencode($address).'&name='.rawurlencode($name)" target="_blank" rel="noopener noreferrer">{{ __('calendar::feed.outlook') }}</x-fw::button>
    </div>
    <div class="cal-sub-at">
        <label class="cal-label" for="cal-address">{{ __('calendar::feed.address') }}</label>
        <span class="cal-copy"><input id="cal-address" type="text" value="{{ $address }}" dir="ltr" readonly spellcheck="false" aria-describedby="cal-address-help"><button type="button" class="fw-btn fw-btn-ghost" data-cal-copy="{{ __('calendar::feed.copied') }}" hidden><x-fw::icon name="copy" size="16" /><span aria-live="polite">{{ __('calendar::feed.copy') }}</span></button></span>
        <div id="cal-address-help" class="cal-muted">@if ($secret)<form method="post" action="{{ route('calendar.renew', $of) }}" data-cal-renew>@csrf {{ __('calendar::feed.secret') }} <button type="submit" class="cal-tl" data-cal-key="renew">{{ __('calendar::feed.renew') }}</button>, {{ __('calendar::feed.renew_help') }}@if ($new) <b role="status">{{ __('calendar::feed.renewed') }}</b>@endif</form>@else{{ __('calendar::feed.shared') }}@endif</div>
    </div>
    <p class="cal-muted cal-fine">{{ __('calendar::feed.by_hand') }}</p>
</div>
