{{-- One category, right where it stands in the list. --}}
@php use Forumwright\View\Icons; @endphp
<form class="cala-form cala-edit" wire:submit="save" wire:key="edit-{{ $editing }}">
    <div><label class="cala-lab" for="cala-name">Name</label><input id="cala-name" class="cala-in" type="text" wire:model="form.name" maxlength="60" autocomplete="off" x-init="$el.focus()">@error('form.name')<p class="cala-err" role="alert">{{ $message }}</p>@enderror</div>
    <fieldset><legend class="cala-lab">Color</legend><div class="cala-colors">
        @foreach ($colors as $color)<button type="button" style="--c: {{ $color }}" wire:click="$set('form.color', '{{ $color }}')" aria-pressed="{{ $form['color'] === $color ? 'true' : 'false' }}" aria-label="Color {{ $loop->iteration }}"></button>@endforeach
        <label title="Another color" @if (! in_array($form['color'], $colors, true)) aria-pressed="true" style="--c: {{ $form['color'] }}; background: var(--c)" @endif><input type="color" wire:model.live.debounce.400ms="form.color" aria-label="Another color"></label></div>
        <p class="cala-help">White letters stand on it. One that’s too light for that is saved a little darker.</p></fieldset>
    <fieldset><legend class="cala-lab">Drawing</legend><div class="cala-arts">@foreach (\Forumwright\Calendar\Look\Art::NAMES as $name)<button type="button" wire:click="$set('form.art', '{{ $name }}')" aria-pressed="{{ $form['art'] === $name ? 'true' : 'false' }}" aria-label="{{ __('calendar::make.arts.'.$name) }}">{{ $art->draw($name, preg_match('/^#[0-9a-f]{6}$/i', $form['color']) === 1 ? strtolower($form['color']) : \Forumwright\Calendar\Look\Art::COLOR) }}</button>@endforeach</div>
        <p class="cala-help">For events that bring no picture of their own.</p></fieldset>
    <div class="cala-set"><span><b id="cala-signup">With sign-ups</b><small>New events in it begin that way. Whoever adds one can change it.</small></span><button type="button" class="cala-sw" role="switch" aria-checked="{{ $form['signup'] ? 'true' : 'false' }}" aria-labelledby="cala-signup" wire:click="$toggle('form.signup')"><i></i></button></div>
    <div class="cala-acts is-wide"><button type="submit" class="cala-btn is-main">Save</button><button type="button" class="cala-btn is-quiet" wire:click="close">Never mind</button></div>
</form>
