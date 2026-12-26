{{-- "Until 5 PM", for one that's on: $o --}}
<span @if (! $reader->own) data-cal-until="{{ $o->end }},{{ $reader->now }}" data-cal-say="{{ __('calendar::messages.until') }}" @endif>{{ $words->ends($o) }}</span>
