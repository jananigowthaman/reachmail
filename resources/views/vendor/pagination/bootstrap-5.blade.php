@if ($paginator->hasPages())
    <nav class="d-flex align-items-center justify-content-between flex-wrap gap-3 py-2 w-100" role="navigation" aria-label="Pagination Navigation">
        {{-- Mobile view --}}
        <div class="d-flex justify-content-between align-items-center flex-fill d-sm-none">
            @if ($paginator->onFirstPage())
                <span class="rm-btn rm-btn-secondary opacity-50 py-1 px-3 disabled">
                    <i class="bi bi-chevron-left me-1"></i> Previous
                </span>
            @else
                <a class="rm-btn rm-btn-secondary py-1 px-3 text-decoration-none" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                    <i class="bi bi-chevron-left me-1"></i> Previous
                </a>
            @endif

            <span class="small text-muted fw-semibold">
                Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}
            </span>

            @if ($paginator->hasMorePages())
                <a class="rm-btn rm-btn-secondary py-1 px-3 text-decoration-none" href="{{ $paginator->nextPageUrl() }}" rel="next">
                    Next <i class="bi bi-chevron-right ms-1"></i>
                </a>
            @else
                <span class="rm-btn rm-btn-secondary opacity-50 py-1 px-3 disabled">
                    Next <i class="bi bi-chevron-right ms-1"></i>
                </span>
            @endif
        </div>

        {{-- Desktop / Tablet view --}}
        <div class="d-none flex-sm-fill d-sm-flex align-items-sm-center justify-content-sm-between">
            <div>
                <p class="small text-muted mb-0" style="font-size: 0.86rem;">
                    Showing
                    <span class="fw-bold text-dark">{{ $paginator->firstItem() }}</span>
                    to
                    <span class="fw-bold text-dark">{{ $paginator->lastItem() }}</span>
                    of
                    <span class="fw-bold text-dark">{{ $paginator->total() }}</span>
                    results
                </p>
            </div>

            <div>
                <ul class="rm-pagination pagination mb-0">
                    {{-- Previous Page Link --}}
                    @if ($paginator->onFirstPage())
                        <li class="page-item rm-page-item disabled" aria-disabled="true" aria-label="@lang('pagination.previous')">
                            <span class="page-link rm-page-link" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
                        </li>
                    @else
                        <li class="page-item rm-page-item">
                            <a class="page-link rm-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="@lang('pagination.previous')">
                                <i class="bi bi-chevron-left"></i>
                            </a>
                        </li>
                    @endif

                    {{-- Pagination Elements --}}
                    @foreach ($elements as $element)
                        {{-- "Three Dots" Separator --}}
                        @if (is_string($element))
                            <li class="page-item rm-page-item disabled" aria-disabled="true">
                                <span class="page-link rm-page-link">{{ $element }}</span>
                            </li>
                        @endif

                        {{-- Array Of Links --}}
                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <li class="page-item rm-page-item active" aria-current="page">
                                        <span class="page-link rm-page-link">{{ $page }}</span>
                                    </li>
                                @else
                                    <li class="page-item rm-page-item">
                                        <a class="page-link rm-page-link" href="{{ $url }}">{{ $page }}</a>
                                    </li>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Next Page Link --}}
                    @if ($paginator->hasMorePages())
                        <li class="page-item rm-page-item">
                            <a class="page-link rm-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="@lang('pagination.next')">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </li>
                    @else
                        <li class="page-item rm-page-item disabled" aria-disabled="true" aria-label="@lang('pagination.next')">
                            <span class="page-link rm-page-link" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                        </li>
                    @endif
                </ul>
            </div>
        </div>
    </nav>
@endif
