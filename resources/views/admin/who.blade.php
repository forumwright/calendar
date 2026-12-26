{{-- Who adds events? $value: what's chosen, $to: the property it goes to. --}}
<div class="cala-three" role="radiogroup" aria-labelledby="cala-who">
    @foreach (['team' => ['Only the team', 'Members sign up, the team plans.'], 'ask' => ['Members, after a look', 'What they add waits for you.'], 'all' => ['Members, right away', 'For communities that know each other.']] as $way => [$name, $says])
        <button type="button" role="radio" aria-checked="{{ $value === $way ? 'true' : 'false' }}" wire:click="$set('{{ $to }}', '{{ $way }}')"><i></i><span><b>{{ $name }}</b><small>{{ $says }}</small></span></button>
    @endforeach
</div>
<p class="cala-help">Members are everybody past their first day. Whoever runs a group always adds events for it.@if ($roles) For each role by itself: <a href="{{ $roles }}">Roles and permissions</a>.@endif</p>
