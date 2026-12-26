{{-- Where, in one line. An address or a link that's only for some says so, and nothing of it is in the page. Nothing at all where nobody has said it. --}}
@if ($o->get('place') !== null)
    <x-fw::icon name="pin" :size="$size ?? 14" /><span>{{ $o->get('place_hidden') ? ($o->get('area') ?? __('calendar::messages.address_hidden')) : $o->get('place') }}</span>
@elseif ($o->isOnline())
    <x-fw::icon name="video" :size="$size ?? 14" /><span>{{ __('calendar::messages.online') }}</span>
@elseif ($o->placeComes($reader->now))
    <x-fw::icon name="pin" :size="$size ?? 14" /><span>{{ __('calendar::messages.place_later') }}</span>
@endif
