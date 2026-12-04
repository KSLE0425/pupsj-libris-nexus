{{-- Copies & Inventory results: swapped in place by HTMX when filters, sort or page change.
     A title with several copies is a folder: open it to see each physical copy with its
     own accession number, call number, barcode and QR label. --}}
@php
    $openBookId = (int) (session('open_copies') ?: old('_copy_book'));
    $dupCallNumbers = \App\Support\CopyIdentifiers::duplicateCallNumbers(
        $copiesBooks->getCollection()->flatMap(fn ($b) => $b->physicalCopies->pluck('call_number'))
    );
    $statusLabels = [
        'available' => 'Available', 'on_loan' => 'On loan', 'reserved' => 'Reserved', 'damaged' => 'Damaged',
        'lost' => 'Lost', 'condemned' => 'Condemned', 'withdrawn' => 'Withdrawn',
    ];
@endphp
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
                    <table class="data-table copies-table">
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
                            $copies           = $book->physicalCopies;
                            $totalCopyNum     = (int) $book->copies_total;
                            $availableCopyNum = (int) $book->copies_available;
                            $borrowedCopyNum  = (int) $book->copies_on_loan;
                            $isFolder         = $totalCopyNum > 1;
                            $isOpen           = $openBookId === (int) $book->id;
                            $firstAccession   = $copies->firstWhere('accession_number')?->accession_number ?? $book->accession_number;
                            $nextCopyNumber   = (int) $copies->max('copy_number') + 1;
                            $baseCallNumber   = trim(preg_replace('/\s+c\.\s*\d+$/', '', (string) ($copies->firstWhere('call_number')?->call_number ?? $book->loc_number)));
                        @endphp
                        <tr data-id="{{ $book->id }}" class="copy-title-row {{ $isFolder ? 'is-folder' : '' }} {{ $isOpen ? 'is-open' : '' }}">
                            <td style="white-space:nowrap; vertical-align:middle;">
                                <button type="button" class="copy-folder-toggle"
                                        aria-expanded="{{ $isOpen ? 'true' : 'false' }}"
                                        aria-controls="copies-of-{{ $book->id }}"
                                        title="{{ $isFolder ? 'Show the ' . $totalCopyNum . ' copies' : 'Show this copy' }}"
                                        onclick="toggleCopyFolder(this)">
                                    <svg class="chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="9 18 15 12 9 6"/></svg>
                                    @if($isFolder)
                                        <svg class="folder-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                                    @endif
                                    <span class="acc-badge">{{ $firstAccession ?: '—' }}</span>
                                    @if($isFolder)
                                        <span class="acc-more">+{{ $totalCopyNum - 1 }}</span>
                                    @endif
                                </button>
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
                                        Edit Book
                                    </a>
                                </div>
                            </td>
                        </tr>

                        {{-- The folder: one row per physical copy --}}
                        <tr class="copy-folder-row" id="copies-of-{{ $book->id }}" @unless($isOpen) hidden @endunless>
                            <td colspan="9">
                                <div class="copy-folder">
                                    @if($isOpen && $errors->any())
                                        <div class="copy-folder-errors" role="alert">
                                            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
                                        </div>
                                    @endif
                                    <table class="copy-list">
                                        <thead>
                                            <tr>
                                                <th>Copy</th>
                                                <th>Accession No.</th>
                                                <th>Call No.</th>
                                                <th>Barcode</th>
                                                <th>Status</th>
                                                <th>Shelf</th>
                                                <th>Borrower</th>
                                                <th style="text-align:right;">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($copies as $copy)
                                            @php
                                                $loan = $copy->activeUsage;
                                                $borrower = $loan?->student ?? $loan?->faculty;
                                                $dupCall = $copy->call_number && isset($dupCallNumbers[mb_strtolower($copy->call_number)]);
                                                $editingThis = old('_copy_form') === 'edit-' . $copy->id;
                                            @endphp
                                            <tr>
                                                <td><strong>{{ $copy->label() }}</strong></td>
                                                <td class="mono">{{ $copy->accession_number ?? '—' }}</td>
                                                <td class="mono">
                                                    {{ $copy->call_number ?? '—' }}
                                                    @if($dupCall)
                                                        <span class="dup-flag" title="Another copy has the same call number. Add the copy number (e.g. c.2) so each copy is unique.">duplicate call no.</span>
                                                    @endif
                                                </td>
                                                <td class="mono">{{ $copy->barcode }}</td>
                                                <td><span class="copy-status status-{{ $copy->status }}">{{ $statusLabels[$copy->status] ?? $copy->status }}</span></td>
                                                <td>{{ $copy->shelf_location ?? '—' }}</td>
                                                <td>
                                                    @if($borrower)
                                                        {{ $borrower->first_name }} {{ $borrower->last_name }}
                                                        @if($loan->due_date)<small class="muted">due {{ $loan->due_date->format('M j') }}</small>@endif
                                                    @else
                                                        <span class="muted">—</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <div class="copy-actions">
                                                        <button type="button" class="action-btn btn-qr" onclick="printCopyQr(this)"
                                                                data-book-id="{{ $book->id }}" data-copy-id="{{ $copy->id }}"
                                                                data-title="{{ $book->title }}" data-author="{{ $book->author }}"
                                                                data-accession="{{ $copy->accession_number }}" data-callno="{{ $copy->call_number }}"
                                                                data-copy="{{ $copy->label() }}">Print QR</button>
                                                        <button type="button" class="action-btn btn-edit" onclick="toggleCopyEdit({{ $copy->id }})">Edit</button>
                                                        <form method="POST" action="{{ route('admin.copies.destroy', $copy) }}"
                                                              onsubmit="return confirm('Remove copy {{ $copy->label() }} ({{ $copy->accession_number ?? 'no accession no.' }}) of this title?');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="action-btn btn-remove"
                                                                    @disabled($copy->status === 'on_loan')
                                                                    title="{{ $copy->status === 'on_loan' ? 'On loan: cannot be removed' : 'Remove this copy' }}">Remove</button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                            <tr class="copy-edit-row" id="copy-edit-{{ $copy->id }}" @unless($editingThis) hidden @endunless>
                                                <td colspan="8">
                                                    <form method="POST" action="{{ route('admin.copies.update', $copy) }}" class="copy-form">
                                                        @csrf
                                                        @method('PUT')
                                                        <input type="hidden" name="_copy_book" value="{{ $book->id }}">
                                                        <input type="hidden" name="_copy_form" value="edit-{{ $copy->id }}">
                                                        <label>Accession No.
                                                            <input type="text" name="accession_number" maxlength="100" value="{{ $editingThis ? old('accession_number') : $copy->accession_number }}">
                                                        </label>
                                                        <label>Call No.
                                                            <input type="text" name="call_number" maxlength="150" value="{{ $editingThis ? old('call_number') : $copy->call_number }}">
                                                        </label>
                                                        <label>Barcode
                                                            <input type="text" name="barcode" maxlength="120" value="{{ $editingThis ? old('barcode') : $copy->barcode }}">
                                                        </label>
                                                        <label>Shelf
                                                            <input type="text" name="shelf_location" maxlength="255" value="{{ $editingThis ? old('shelf_location') : $copy->shelf_location }}">
                                                        </label>
                                                        <label>Status
                                                            @if($copy->status === 'on_loan')
                                                                <input type="text" value="On loan" disabled>
                                                            @else
                                                                <select name="status">
                                                                    @foreach($statusLabels as $value => $text)
                                                                        @continue($value === 'on_loan')
                                                                        <option value="{{ $value }}" @selected(($editingThis ? old('status') : $copy->status) === $value)>{{ $text }}</option>
                                                                    @endforeach
                                                                </select>
                                                            @endif
                                                        </label>
                                                        <div class="copy-form-buttons">
                                                            <button type="submit" class="action-btn btn-save">Save</button>
                                                            <button type="button" class="action-btn" onclick="toggleCopyEdit({{ $copy->id }})">Cancel</button>
                                                        </div>
                                                    </form>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="8" class="muted">No copy records yet. Add the first copy below.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>

                                    @php $addingHere = $isOpen && old('_copy_form') === 'add'; @endphp
                                    <form method="POST" action="{{ route('admin.books.copies.store', $book) }}" class="copy-form copy-add-form">
                                        @csrf
                                        <input type="hidden" name="_copy_book" value="{{ $book->id }}">
                                        <input type="hidden" name="_copy_form" value="add">
                                        <strong class="copy-add-title">+ Add copy c.{{ $nextCopyNumber }}</strong>
                                        <label>Accession No.
                                            <input type="text" name="accession_number" maxlength="100" value="{{ $addingHere ? old('accession_number') : '' }}" placeholder="e.g. 24-040683">
                                        </label>
                                        <label>Call No.
                                            <input type="text" name="call_number" maxlength="150"
                                                   value="{{ $addingHere ? old('call_number') : ($baseCallNumber !== '' ? $baseCallNumber . ' c.' . $nextCopyNumber : '') }}">
                                        </label>
                                        <label>Barcode
                                            <input type="text" name="barcode" maxlength="120" value="{{ $addingHere ? old('barcode') : '' }}" placeholder="Automatic">
                                        </label>
                                        <label>Shelf
                                            <input type="text" name="shelf_location" maxlength="255" value="{{ $addingHere ? old('shelf_location') : $book->shelf_location }}">
                                        </label>
                                        <div class="copy-form-buttons">
                                            <button type="submit" class="action-btn btn-save">Add Copy</button>
                                        </div>
                                    </form>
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
