@props([
    'columns' => [],
    'rows' => [],
    'statusColumn' => null,
    'firstBold' => true,
    'empty' => 'No records yet.',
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
                    <td colspan="{{ count($columns) }}"><div class="empty"><p>{{ $empty }}</p></div></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
