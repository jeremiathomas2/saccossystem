@props([
    'columns' => [],
    'rows' => [],
    'statusColumn' => null,
    'firstBold' => true,
    'empty' => 'No records yet.',
    'emptyAction' => null,
])

{{-- Data table. Rows are arrays of pre-formatted cell values. --}}
<div class="tw" data-table>
    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $index => $cell)
                        <td>
                            @if ($statusColumn === $index && filled($cell))
                                <x-pill :status="$cell" />
                            @elseif ($index === 0 && $firstBold)
                                <b>{{ $cell }}</b>
                            @else
                                {{ $cell }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}">
                        <div class="empty">
                            <x-icon name="doc" />
                            <p>{{ $empty }}</p>
                            @if ($emptyAction)
                                <a class="bt gh sm" href="{{ $emptyAction }}">Clear filters</a>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
