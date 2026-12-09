
@if ($paginator->hasPages())
    <nav class="custom-pagination" aria-label="Pagination Navigation">

        {{-- Previous --}}
        @if ($paginator->onFirstPage())
            <span class="pagination-arrow disabled">&lsaquo;</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}"
               class="pagination-arrow"
               aria-label="Previous">&lsaquo;</a>
        @endif

        {{-- Page Numbers --}}
        @foreach ($elements as $element)

            @if (is_string($element))
                <span class="pagination-dots">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)

                    @if ($page == $paginator->currentPage())
                        <span class="pagination-number active">
                            {{ $page }}
                        </span>
                    @else
                        <a href="{{ $url }}" class="pagination-number">
                            {{ $page }}
                        </a>
                    @endif

                @endforeach
            @endif

        @endforeach

        {{-- Next --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}"
               class="pagination-arrow"
               aria-label="Next">&rsaquo;</a>
        @else
            <span class="pagination-arrow disabled">&rsaquo;</span>
        @endif

    </nav>
@endif
