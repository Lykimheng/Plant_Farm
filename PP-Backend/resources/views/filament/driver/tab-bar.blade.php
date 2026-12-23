<nav class="driver-tab-bar" aria-label="Main" wire:poll.15s>
    @foreach (filament()->getNavigation() as $group)
        @foreach ($group->getItems() as $item)
            <a
                href="{{ $item->getUrl() }}"
                @class(['driver-tab', 'driver-tab-active' => $item->isActive()])
                @if ($item->isActive()) aria-current="page" @endif
            >
                <span class="driver-tab-icon">
                    {{ \Filament\Support\generate_icon_html($item->getIcon()) }}
                    @if ($badge = $item->getBadge())
                        <span class="driver-tab-badge">{{ $badge }}</span>
                    @endif
                </span>
                <span>{{ $item->getLabel() }}</span>
            </a>
        @endforeach
    @endforeach
</nav>
