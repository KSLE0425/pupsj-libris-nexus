{{-- Copies & Inventory results: swapped in place by HTMX when filters, sort or page change. --}}
<div id="copiesResults" data-keep-scroll
     data-total="{{ $copiesBooks->total() }}"
     data-page="{{ $copiesBooks->currentPage() }}">
    @if($copiesBooks->isEmpty())
                <div class="empty-state">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    <p>No books match these filters.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="white-space:nowrap;">Accession No.</th>
                                <th>Book Title</th>
                                <th>Author</th>
                                <th>Collection</th>
                                <th style="text-align:center;">Total Copies</th>
                                <th style="text-align:center;">Available</th>
                                <th style="text-align:center;">In-Use / Borrowed</th>
                                <th>Status</th>
                                <th style="text-align:center;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="copiesTableBody">
                        @foreach($copiesBooks as $book)
                        @php
                            $totalCopyNum = (int)($book->copies ?? 1);
                            $borrowedCopyNum = (int)($book->active_borrows_count ?? 0);
                            $availableCopyNum = max(0, $totalCopyNum - $borrowedCopyNum);
                            $bookStatus = $book->is_condemned ? 'condemned' : ($book->status ?? 'available');
                        @endphp
                        <tr data-id="{{ $book->id }}">
                            <td style="white-space:nowrap; vertical-align:middle;">
                                <span class="badge" style="background:rgba(128,0,0,0.08); color:var(--pup-maroon); padding:4px 8px; border-radius:6px; font-family:monospace; font-weight:700; font-size:0.8rem; border:1px solid rgba(128,0,0,0.18);">
                                    {{ $book->accession_number ?? '—' }}
                                </span>
                            </td>
                            <td>
                                <div style="font-weight:600; color:var(--pup-maroon);">{{ $book->title }}</div>
                                @if($book->isbn)
                                    <small style="color:var(--text-muted); font-size:0.72rem;">ISBN: {{ $book->isbn }}</small>
                                @endif
                                @if($book->loc_number)
                                    <small style="color:var(--text-muted); font-size:0.72rem; margin-left:8px;">Call No: {{ $book->loc_number }}</small>
                                @endif
                            </td>
                            <td>{{ $book->author ?? '—' }}</td>
                            <td>{{ $book->collection ?? '—' }}</td>
                            <td style="text-align:center;">
                                <span class="copy-pill total">{{ $totalCopyNum }} {{ Str::plural('copy', $totalCopyNum) }}</span>
                            </td>
                            <td style="text-align:center;">
                                @if($availableCopyNum > 0)
                                    <span class="copy-pill available">{{ $availableCopyNum }} Available</span>
                                @else
                                    <span class="copy-pill empty">0 Available</span>
                                @endif
                            </td>
                            <td style="text-align:center;">
                                @if($borrowedCopyNum > 0)
                                    <span class="copy-pill borrowed">{{ $borrowedCopyNum }} In Use</span>
                                @else
                                    <span style="color:var(--text-muted); font-size:0.8rem;">0</span>
                                @endif
                            </td>
                            <td>
                                @if($book->is_condemned || $book->status === 'condemned')
                                    <span class="badge-condemned">Condemned</span>
                                @elseif($book->status === 'archived')
                                    <span class="badge-archived">Archived</span>
                                @elseif($availableCopyNum > 0)
                                    <span class="badge-available">In Circulation</span>
                                @else
                                    <span class="badge-borrowed">All Checked Out</span>
                                @endif
                            </td>
                            <td style="text-align:center;">
                                <div class="actions-cell" style="justify-content:center;">
                                    <a href="{{ route('admin.books.edit', $book->id) }}" class="action-btn btn-edit">
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                        Edit Copies
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                {{-- Pagination: HTMX swaps this card and updates the URL --}}
                @if($copiesBooks->hasPages())
                    <div class="results-pagination" style="padding: 16px 20px; border-top: 1px solid #f1f5f9;"
                         hx-boost="true" hx-target="#copiesResults" hx-select="#copiesResults"
                         hx-swap="outerHTML show:none" hx-push-url="true" hx-indicator="#htmxProgressBar">
                        {{ $copiesBooks->links() }}
                    </div>
                @endif
    @endif
</div>
