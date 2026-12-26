<section class="fw-card scroll-mt-24 p-4" id="cal-adding" aria-labelledby="cal-adding-title">
    <h2 class="mb-1 font-bold text-fw-text" id="cal-adding-title">{{ __('calendar::group.tab') }}</h2>
    <x-fw::switch :label="__('calendar::group.all')" :help="__('calendar::group.all_help')" id="cal-everybody" :checked="$on" wire:click="let({{ $on ? 'false' : 'true' }})" />
</section>
