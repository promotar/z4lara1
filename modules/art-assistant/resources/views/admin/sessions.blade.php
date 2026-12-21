<x-app-layout>
    @php
        $filters = [
            '' => ['label' => __('art-assistant::admin.filter_all'), 'count' => $counts['all']],
            'active' => ['label' => __('art-assistant::admin.filter_active'), 'count' => $counts['active']],
            'completed' => ['label' => __('art-assistant::admin.filter_completed'), 'count' => $counts['completed']],
            'cancelled' => ['label' => __('art-assistant::admin.filter_cancelled'), 'count' => $counts['cancelled']],
        ];
        $stateLabel = static function ($state): string {
            $state = (string) $state;

            return trans()->has('art-assistant::admin.states.'.$state)
                ? __('art-assistant::admin.states.'.$state)
                : $state;
        };
        $stepLabel = static function ($key): string {
            $key = (string) $key;

            return trans()->has('art-assistant::admin.steps.'.$key)
                ? __('art-assistant::admin.steps.'.$key)
                : $key;
        };
        $artistName = static function ($row): string {
            $display = trim((string) ($row->artist_display_name ?? ''));
            $name = trim((string) ($row->artist_name ?? ''));

            if ($display !== '') {
                return $display;
            }

            return $name !== ''
                ? $name
                : __('art-assistant::admin.unknown_artist').' #'.($row->core_user_id ?? '—');
        };
        $initials = static function (string $name): string {
            $parts = preg_split('/\s+/u', trim($name)) ?: [];
            $first = mb_substr($parts[0] ?? '?', 0, 1);
            $second = mb_substr($parts[1] ?? '', 0, 1);

            return $first.$second;
        };
    @endphp

    <div class="aa-admin">
        <header class="aa-hero is-compact">
            <div class="aa-hero__body">
                <span class="aa-hero__eyebrow">{{ __('art-assistant::admin.eyebrow') }}</span>
                <h1>{{ __('art-assistant::admin.link_sessions') }}</h1>
                <p>{{ __('art-assistant::admin.recent_hint') }}</p>
            </div>
            <div class="aa-hero__actions">
                <a class="aa-button is-light" href="{{ route('admin.plugins.art-assistant.index') }}">{{ __('art-assistant::admin.back') }}</a>
            </div>
        </header>

        <div class="aa-toolbar">
            <nav class="aa-filters" aria-label="{{ __('art-assistant::admin.sessions') }}">
                @foreach ($filters as $value => $filter)
                    <a class="aa-filter {{ $state === $value ? 'is-active' : '' }}"
                       href="{{ route('admin.plugins.art-assistant.sessions', $value === '' ? [] : ['state' => $value]) }}">
                        {{ $filter['label'] }}
                        <span>{{ $filter['count'] }}</span>
                    </a>
                @endforeach
            </nav>
            <span class="aa-toolbar__meta">{{ $sessions->total() }} {{ __('art-assistant::admin.session') }}</span>
        </div>

        @if ($sessions->isEmpty())
            <div class="aa-panel">
                <div class="aa-empty">
                    <strong>{{ __('art-assistant::admin.no_sessions') }}</strong>
                    <span>{{ __('art-assistant::admin.no_sessions_hint') }}</span>
                </div>
            </div>
        @else
            <section class="aa-panel">
                <div class="aa-table-wrap">
                    <table class="aa-table">
                        <thead>
                            <tr>
                                <th>{{ __('art-assistant::admin.artist') }}</th>
                                <th>{{ __('art-assistant::admin.session') }}</th>
                                <th>{{ __('art-assistant::admin.state') }}</th>
                                <th class="is-hide-sm">{{ __('art-assistant::admin.step') }}</th>
                                <th class="is-hide-sm">{{ __('art-assistant::admin.updated') }}</th>
                                <th><span class="aa-sr">{{ __('art-assistant::admin.open') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $row)
                                @php($name = $artistName($row))
                                <tr>
                                    <td>
                                        <span class="aa-person">
                                            <span class="aa-avatar" aria-hidden="true">{{ $initials($name) }}</span>
                                            <span class="aa-person__name">{{ $name }}</span>
                                        </span>
                                    </td>
                                    <td><code class="aa-code">{{ mb_substr($row->public_id, 0, 8) }}</code></td>
                                    <td><span class="aa-badge is-{{ $row->state }}">{{ $stateLabel($row->state) }}</span></td>
                                    <td class="is-hide-sm">{{ $stepLabel($row->step_key) }}</td>
                                    <td class="is-hide-sm"><time datetime="{{ $row->updated_at }}">{{ \Illuminate\Support\Carbon::parse($row->updated_at)->diffForHumans() }}</time></td>
                                    <td class="aa-cell-action">
                                        <a class="aa-open" href="{{ route('admin.plugins.art-assistant.sessions.show', $row->public_id) }}" aria-label="{{ __('art-assistant::admin.open') }}">→</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="aa-pagination">{{ $sessions->links() }}</div>
            </section>
        @endif
    </div>
</x-app-layout>
