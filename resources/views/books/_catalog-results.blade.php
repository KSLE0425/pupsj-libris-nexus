{{-- All Books results: swapped in place by HTMX when filters, sort or page change. --}}
<div id="catalogResults" data-keep-scroll
     data-total="{{ $books->total() }}"
     data-selectable-total="{{ $selectableTotal }}"
     data-filtered="{{ $catalogFiltered ? '1' : '0' }}"
     data-page="{{ $books->currentPage() }}">
    @if($books->isEmpty())
        <div class="empty-state">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
            @if($catalogFiltered)
                <p>No books match these filters. <button type="button" class="link-btn" onclick="resetBookFilters()">Clear filters</button></p>
            @else
                <p>No books in catalog yet. <a href="{{ route('admin.books.create') }}" style="color:var(--pup-maroon); font-weight:600;">Add your first book</a></p>
            @endif
        </div>
    @else
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width:38px; text-align:center;">
                                    <input type="checkbox" id="selectAllBooks" onclick="toggleSelectAllBooks(this)" title="Select or clear every book on this page" aria-label="Select every book on this page" style="cursor:pointer; width:16px; height:16px; accent-color:#FFC72C;">
                                </th>
                                <th style="width:64px;">Cover</th>
                                <th>Title</th>
                                <th style="white-space:nowrap;">Call No.</th>
                                <th>Author</th>
                                <th>Collection</th>
                                <th>Status</th>
                                <th style="text-align:center;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="booksTableBody">
                        @foreach($books as $book)
                        @php
                            $bookStatus = $book->is_condemned ? 'condemned' : ($book->status ?? 'available');
                            $isCondemned = $book->is_condemned || $book->status === 'condemned';
                        @endphp
                        <tr data-id="{{ $book->id }}"
                            @if($isCondemned) style="background:rgba(239,68,68,0.04); border-left:3px solid #EF4444; opacity:0.65;" class="row-condemned" @endif>
                            <td style="text-align:center; vertical-align:middle;">
                                <input type="checkbox" class="book-select-chk" value="{{ $book->id }}"
                                    aria-label="Select {{ $book->title }}"
                                    data-id="{{ $book->id }}"
                                    data-title="{{ $book->title }}"
                                    data-author="{{ $book->author ?? '' }}"
                                    data-accession="{{ $book->accession_number ?? '' }}"
                                    data-isbn="{{ $book->isbn ?? '' }}"
                                    data-callno="{{ $book->loc_number ?? '' }}"
                                    onchange="onBookCheckboxChange(this)"
                                    @if($isCondemned) disabled title="Condemned books cannot be selected or printed" style="cursor:not-allowed; width:16px; height:16px; opacity:0.35;" @else style="cursor:pointer; width:16px; height:16px; accent-color:#800000;" @endif>
                            </td>
                            <td>
                                <div class="cover-thumb">
                                    {{-- Placeholder book icon; the cover photo (if any) covers it. --}}
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                                    @if($book->title_cover_image_path)
                                        <img src="{{ asset('storage/' . $book->title_cover_image_path) }}" alt="Cover of {{ $book->title }}" loading="lazy" onerror="this.remove()">
                                    @endif
                                </div>
                            </td>
                            <td>
                                <span style="font-weight:600; color:var(--pup-maroon);">{{ $book->title }}</span>
                                @if($book->isbn)
                                    <small style="display:block; color:var(--text-muted); font-size:0.72rem; margin-top:2px;">ISBN: {{ $book->isbn }}</small>
                                @endif
                            </td>
                            <td>
                                @if($book->loc_number)
                                    <span class="call-no">{{ $book->loc_number }}</span>
                                @else
                                    <span class="call-no is-empty">—</span>
                                @endif
                            </td>
                            <td>{{ $book->author ?? '—' }}</td>
                            <td>{{ $book->collection ?? '—' }}</td>
                            <td>
                                @if($book->is_condemned || $book->status === 'condemned')
                                    <span class="badge-condemned">Condemned</span>
                                @elseif($book->status === 'archived')
                                    <span class="badge-archived">Archived</span>
                                @elseif(($book->pending_reservations_count ?? 0) > 0)
                                    <span class="badge-reserved">Reserved</span>
                                @elseif($book->status === 'active' || $book->status === 'available')
                                    <span class="badge-available">Available</span>
                                @else
                                    <span class="badge-borrowed">{{ ucfirst($book->status ?? 'Unknown') }}</span>
                                @endif
                            </td>
                            <td style="text-align:center; vertical-align:middle;">
                                <div class="actions-cell" style="justify-content:center;">
                                    {{-- Edit --}}
                                    <a href="{{ route('admin.books.edit', $book->id) }}" class="action-btn btn-edit">
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                        Edit
                                    </a>

                                    @if($book->is_condemned || $book->status === 'condemned')
                                        {{-- Uncondemn --}}
                                        <form method="POST" action="{{ route('admin.books.uncondemn', $book) }}" style="display:inline;" onsubmit="return confirm('Remove condemnation from this book?');">
                                            @csrf
                                            <button type="submit" class="action-btn btn-uncondemn">
                                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                                Uncondemn
                                            </button>
                                        </form>
                                    @elseif($book->status === 'archived')
                                        {{-- Unarchive --}}
                                        <form method="POST" action="{{ route('admin.books.unarchive', $book) }}" style="display:inline;" onsubmit="return confirm('Unarchive this book?');">
                                            @csrf
                                            <button type="submit" class="action-btn btn-unarchive">
                                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                                Unarchive
                                            </button>
                                        </form>
                                    @else
                                        {{-- Archive --}}
                                        <form method="POST" action="{{ route('admin.books.archive', $book) }}" style="display:inline;" onsubmit="return confirm('Archive this book? It will be removed from active circulation.');">
                                            @csrf
                                            <button type="submit" class="action-btn btn-archive">
                                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>
                                                Archive
                                            </button>
                                        </form>
                                        {{-- Condemn --}}
                                        <button type="button" class="action-btn btn-condemn" onclick="openCondemnModal({{ $book->id }}, {{ json_encode($book->title) }}, '{{ route('admin.books.condemn', $book) }}')">
                                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                                            Condemn
                                        </button>
                                    @endif

                                    @if(!$book->is_condemned && $book->status !== 'condemned' && $book->status !== 'archived')
                                        {{-- Print QR Code --}}
                                        <button type="button" class="action-btn btn-print" onclick="printSingleBookQr({{ $book->id }}, '{{ addslashes($book->title) }}', '{{ addslashes($book->author ?? '') }}', '{{ addslashes($book->accession_number ?? '') }}', '{{ addslashes($book->loc_number ?? '') }}')" title="Print QR Code Label">
                                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                            Print QR
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                {{-- Pagination: HTMX swaps this card and updates the URL --}}
                @if($books->hasPages())
                    <div class="results-pagination" style="padding: 16px 20px; border-top: 1px solid #f1f5f9;"
                         hx-boost="true" hx-target="#catalogResults" hx-select="#catalogResults"
                         hx-swap="outerHTML show:none" hx-push-url="true" hx-indicator="#htmxProgressBar">
                        {{ $books->links() }}
                    </div>
                @endif
    @endif
</div>
