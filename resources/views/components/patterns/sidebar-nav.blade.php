@props([
    'sections' => [],
    'instance' => 'desktop',
])
<div class="z-sidebar-tree d-flex flex-column gap-3">
    @foreach ($sections as $section)
        <div class="z-nav-section" data-nav-section="{{ $section['id'] ?? '' }}">
            <div class="z-nav-heading px-2 mb-1">{{ $section['heading'] ?? '' }}</div>
            <div class="d-flex flex-column gap-1">
                @foreach ($section['entries'] ?? [] as $entry)
                    @if (($entry['type'] ?? 'link') === 'group')
                        @php
                            $isExpanded = (bool) ($entry['active'] ?? false);
                            $groupId = 'z-nav-group-' . $instance . '-' . ($entry['id'] ?? 'grp');
                        @endphp
                        <div class="z-nav-group" data-nav-group-id="{{ $entry['id'] ?? '' }}" data-expanded="{{ $isExpanded ? 'true' : 'false' }}">
                            <button
                                type="button"
                                class="z-nav-link z-nav-group-toggle {{ $isExpanded ? 'is-parent-active' : '' }}"
                                aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
                                aria-controls="{{ $groupId }}"
                                data-nav-label="{{ strtolower((string) ($entry['label'] ?? '')) }}"
                            >
                                <span class="z-nav-link__left">
                                    <x-ui.icon :name="$entry['icon'] ?? 'menu'" />
                                    <span class="text-truncate">{{ $entry['label'] ?? '' }}</span>
                                </span>
                                <span class="z-nav-plus" aria-hidden="true">{{ $isExpanded ? '−' : '+' }}</span>
                            </button>
                            <div id="{{ $groupId }}" class="z-nav-submenu" @if (! $isExpanded) hidden @endif>
                                @foreach ($entry['children'] ?? [] as $child)
                                    <a
                                        href="{{ $child['url'] ?? '#' }}"
                                        class="z-nav-sublink {{ ($child['active'] ?? false) ? 'is-active' : '' }}"
                                        data-nav-label="{{ strtolower((string) ($child['label'] ?? '')) }}"
                                    >
                                        <x-ui.icon :name="$child['icon'] ?? 'menu'" />
                                        <span class="text-truncate">{{ $child['label'] ?? '' }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <a
                            href="{{ $entry['url'] ?? '#' }}"
                            class="z-nav-link {{ ($entry['active'] ?? false) ? 'is-active' : '' }}"
                            data-nav-label="{{ strtolower((string) ($entry['label'] ?? '')) }}"
                        >
                            <span class="z-nav-link__left">
                                <x-ui.icon :name="$entry['icon'] ?? 'menu'" />
                                <span class="text-truncate">{{ $entry['label'] ?? '' }}</span>
                            </span>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    @endforeach
</div>
