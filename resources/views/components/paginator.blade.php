@props(['paginator'])

{{-- Reusable pager for LengthAwarePaginator instances. The paginator should be
     built with ->withQueryString() (or ->appends()) so filters survive paging. --}}
@if ($paginator->hasPages())
    <div class="pager">
        <nav aria-label="Pagination">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true"><x-icon name="prev" /></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page"><x-icon name="prev" /></a>
            @endif
            @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
                @if ($page === $paginator->currentPage())
                    <span class="active" aria-current="page"><span>{{ $page }}</span></span>
                @else
                    <a href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                @endif
            @endforeach
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><x-icon name="next" /></a>
            @else
                <span aria-disabled="true"><x-icon name="next" /></span>
            @endif
            <span class="muted" style="border:0">{{ number_format($paginator->firstItem() ?? 0) }}–{{ number_format($paginator->lastItem() ?? 0) }} of {{ number_format($paginator->total()) }}</span>
        </nav>
    </div>
@endif
