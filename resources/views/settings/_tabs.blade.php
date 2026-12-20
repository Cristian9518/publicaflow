@php
    $settingsTabs = [
        ['route' => 'settings.edit', 'patterns' => ['settings.edit', 'settings.profile', 'settings.password'], 'label' => 'Cuenta', 'icon' => 'user'],
        ['route' => 'integrations.index', 'patterns' => ['integrations.index'], 'label' => 'Integraciones', 'icon' => 'plug'],
        ['route' => 'settings.mcp', 'patterns' => ['settings.mcp*'], 'label' => 'MCP', 'icon' => 'mcp'],
    ];
@endphp
<nav class="settings-tabs" aria-label="Secciones de configuración">
    @foreach($settingsTabs as $tab)
        <a class="settings-tab" href="{{ route($tab['route']) }}" @if(request()->routeIs(...$tab['patterns'])) aria-current="page" @endif>
            <x-icon :name="$tab['icon']" />
            <span>{{ $tab['label'] }}</span>
        </a>
    @endforeach
</nav>
