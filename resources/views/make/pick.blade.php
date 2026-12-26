{{-- One of a few, side by side. $name: the field; $options: value => words; $label --}}
<fieldset class="cal-pick"><legend @class(['cal-said' => $quiet ?? false])>{{ $label }}</legend>
    <div class="cal-seg">@foreach ($options as $value => $says)<label><input type="radio" name="{{ $name }}" value="{{ $value }}" wire:model.live="{{ $name }}"><span>{{ $says }}</span></label>@endforeach</div></fieldset>
