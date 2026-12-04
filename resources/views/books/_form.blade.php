{{--
    The one book form, used by Add Book and Edit Book (Edit Book's layout is the primary format).
    Expects: $book (null when adding), $courses, $collectionTypes.
    Add-only helpers: ISBN search, next-barcode suggestion, copies padded to the collection's minimum.
--}}
@php
    $isEdit   = isset($book) && $book;
    $existing = $isEdit ? $book->physicalCopies : collect();
    $minByType = collect($collectionTypes ?? [])->mapWithKeys(fn ($ct) => [$ct->id => $ct->minCopies()]);

    // Copy rows: what was just submitted (validation error), else the saved copies, else one blank row.
    $copyRows = old('copy_rows');
    if (!is_array($copyRows)) {
        $copyRows = $existing->map(fn ($c) => [
            'id' => $c->id, 'accession_number' => $c->accession_number, 'call_number' => $c->call_number,
            'shelf_location' => $c->shelf_location, 'barcode' => $c->barcode,
        ])->all();
        if (!$copyRows) {
            $copyRows = [['id' => null, 'accession_number' => $book->accession_number ?? '', 'call_number' => $book->loc_number ?? '',
                          'shelf_location' => $book->shelf_location ?? '', 'barcode' => '']];
        }
    }
    $copyRows = array_values($copyRows);
    $existingById = $existing->keyBy('id');
    $statusLabels = ['available' => 'Available', 'on_loan' => 'On loan', 'reserved' => 'Reserved', 'damaged' => 'Damaged',
                     'lost' => 'Lost', 'condemned' => 'Condemned', 'withdrawn' => 'Withdrawn'];
@endphp
<div class="book-form-page">
    <h2>{{ $isEdit ? 'Edit Book' : 'Add Book' }}</h2>
    <p class="page-subtitle">{{ $isEdit ? 'Update book details and manage inventory information.' : 'Add a new book to the library catalog.' }}</p>

    @if($errors->any())
        <div class="alert-error">
            <ul>
                @foreach($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h4>Book Information</h4>
            <span class="card-badge">{{ $isEdit ? 'Edit existing book' : 'New entry' }}</span>
        </div>

        <div class="card-body">
            <form method="POST" action="{{ $isEdit ? route('admin.books.update', $book->id) : route('admin.books.store') }}" enctype="multipart/form-data" id="bookForm">
                @csrf

                <div class="form-grid">
                    <!-- 1. Title -->
                    <div class="form-group form-group-full">
                        <label for="titleInput">Title <span class="required">*</span></label>
                        <input type="text" name="title" id="titleInput" value="{{ old('title', $book->title ?? '') }}" placeholder="e.g., Introduction to Computing" required>
                    </div>

                    <!-- 2. Author -->
                    <div class="form-group form-group-full">
                        <label for="authorInput">Author <span class="required">*</span></label>
                        <input type="text" name="author" id="authorInput" value="{{ old('author', $book->author ?? '') }}" placeholder="e.g., Author name" required>
                        <small class="field-hint">If multiple authors, separate with commas</small>
                    </div>

                    <!-- 3. ISBN/ISSN -->
                    <div class="form-group form-group-full" id="isbnSection">
                        <label for="isbnInput">ISBN/ISSN <small style="font-weight:400; color:#6b7280;">(optional{{ $isEdit ? '' : ' — scan or enter for auto-fill' }})</small></label>
                        @if($isEdit)
                            <input type="text" name="isbn" id="isbnInput" value="{{ old('isbn', $book->isbn) }}" placeholder="e.g., 9789712703688">
                            <small class="field-hint">Enter the ISBN or ISSN number</small>
                        @else
                            <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                                <input type="text" name="isbn" id="isbnInput" value="{{ old('isbn') }}" placeholder="e.g., 9789712703688" style="flex:1;">
                                <button type="button" id="fetchBookBtn" class="btn-fetch">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><line x1="21" y1="21" x2="15" y2="15"/></svg>
                                    Search ISBN
                                </button>
                            </div>
                            <small class="field-hint">Enter ISBN and click Search to auto-fill book details</small>
                            <div id="isbnLoading" style="display:none; margin-top:8px; color:#800000; font-size:0.75rem;">Searching for book information...</div>
                            <div id="isbnError" style="display:none; margin-top:8px; color:#dc2626; font-size:0.75rem;"></div>
                        @endif
                    </div>

                    <!-- Cover Page Image Upload -->
                    <div class="form-group form-group-full">
                        <label>Book Cover Page <small style="font-weight:400; color:#6b7280;">(optional)</small></label>
                        <div class="image-upload-box" id="coverUploadBox">
                            @if($isEdit && $book->title_cover_image_path)
                                <div style="display:flex; align-items:flex-start; gap:16px; margin-bottom:12px; background:#f9fafb; padding:12px; border-radius:10px; border:1px solid #e5e7eb;">
                                    <img src="{{ asset('storage/' . $book->title_cover_image_path) }}" alt="Current Cover" style="max-height:140px; border-radius:6px; box-shadow:0 2px 6px rgba(0,0,0,0.1);">
                                    <div>
                                        <div style="font-size:0.82rem; font-weight:700; color:#111; margin-bottom:4px;">Current Front Cover</div>
                                        <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.8rem; color:#dc2626; cursor:pointer; font-weight:600;">
                                            <input type="checkbox" name="remove_cover" value="1" style="width:16px; height:16px; accent-color:#dc2626;">
                                            Remove current cover image
                                        </label>
                                    </div>
                                </div>
                            @endif
                            <input type="file" name="cover_image" id="coverImageInput" accept="image/*" onchange="previewCoverImage(this)">
                            <div class="image-preview-area" id="coverPreviewArea" style="display:none; margin-top:12px;">
                                <div class="preview-card">
                                    <img id="coverPreviewImg" src="#" alt="Cover Preview" style="max-height:160px; border-radius:8px; border:1px solid #e5e7eb;">
                                    <button type="button" class="btn-remove-preview" onclick="removeCoverPreview()" style="margin-top:6px; background:#dc2626; color:#fff; border:none; padding:4px 10px; border-radius:6px; font-size:0.75rem; cursor:pointer;">Cancel New Cover</button>
                                </div>
                            </div>
                        </div>
                        <small class="field-hint">Upload front cover image of the book</small>
                    </div>

                    <!-- 4. Publisher -->
                    <div class="form-group">
                        <label for="publisherInput">Publisher</label>
                        <input type="text" name="publisher" id="publisherInput" value="{{ old('publisher', $book->publisher ?? '') }}" placeholder="Publisher name">
                    </div>

                    <!-- 5. Publication Year -->
                    <div class="form-group">
                        <label for="publicationYearInput">Publication Year @unless($isEdit)<span class="required">*</span>@endunless</label>
                        <input type="number" name="publication_year" id="publicationYearInput" value="{{ old('publication_year', $book->publication_year ?? '') }}" placeholder="e.g., 2024" min="1800" max="{{ date('Y') }}" @unless($isEdit) required @endunless>
                    </div>

                    <!-- 7. Collection -->
                    <div class="form-group">
                        <label for="collection">Collection <span class="required">*</span></label>
                        <input type="hidden" name="collection" id="collectionName" value="{{ old('collection', $book->collection ?? '') }}">
                        <select name="collection_type_id" id="collection" required
                                onchange="document.getElementById('collectionName').value=this.options[this.selectedIndex].dataset.name||this.options[this.selectedIndex].text; toggleLocField();">
                            <option value="">Select Collection</option>
                            @foreach($collectionTypes ?? [] as $ct)
                                <option value="{{ $ct->id }}"
                                    data-name="{{ $ct->name }}"
                                    data-has-loc="{{ $ct->has_loc_classification ? 'true' : 'false' }}"
                                    data-has-research="{{ $ct->has_research_type ? 'true' : 'false' }}"
                                    data-min-copies="{{ $minByType[$ct->id] ?? 1 }}"
                                    {{ (old('collection_type_id', $book->collection_type_id ?? null) == $ct->id || (!old('collection_type_id') && old('collection', $book->collection ?? null) === $ct->name)) ? 'selected' : '' }}>
                                    {{ $ct->name }}
                                </option>
                            @endforeach
                        </select>
                        <small class="field-hint">This determines where the book is shelved</small>
                    </div>

                    <!-- 8. Research Type (Research and Innovation only) -->
                    <div class="form-group" id="researchTypeField" style="display:none;">
                        <label for="researchTypeSelect">Research Type <span class="required">*</span></label>
                        <select name="research_type" id="researchTypeSelect">
                            <option value="">Select Type</option>
                            <option value="capstone" {{ old('research_type', $book->research_type ?? '') == 'capstone' ? 'selected' : '' }}>Capstone</option>
                            <option value="thesis"   {{ old('research_type', $book->research_type ?? '') == 'thesis'   ? 'selected' : '' }}>Thesis</option>
                        </select>
                        <small class="field-hint">Classify the type of research work</small>
                    </div>

                    <!-- 8b. Program/Course -->
                    <div class="form-group" id="thesisCourseField" style="display:none;">
                        <label for="thesisCourseSelect">Program / Course</label>
                        <select name="course_id" id="thesisCourseSelect">
                            <option value="">Select Program</option>
                            @foreach($courses ?? [] as $course)
                                <option value="{{ $course->id }}" {{ old('course_id', $book->course_id ?? '') == $course->id ? 'selected' : '' }}>
                                    {{ $course->name }}
                                </option>
                            @endforeach
                        </select>
                        <small class="field-hint">Select the program this book belongs to</small>
                    </div>

                    <!-- 9. A-Z Classification -->
                    <div class="form-group loc-field" id="locField">
                        <label for="locNumber">A-Z Classification</label>
                        <input type="text" name="loc_number" id="locNumber" value="{{ old('loc_number', $book->loc_number ?? '') }}" placeholder="Select or enter classification">
                        <small class="field-hint">
                            <strong>Format:</strong> Class&nbsp;SubClass&nbsp;Cutter&nbsp;Year — e.g., <code>QA76.73 .P98 2024</code>. Each copy's own call number is set under Physical Copies.
                        </small>
                        <input type="text" id="locSearch" class="loc-search" placeholder="Filter classifications...">
                        <div class="loc-options" id="locOptions">
                            @foreach(['A' => 'General Works', 'B' => 'Philosophy, Psychology, Religion', 'C' => 'Auxiliary Sciences of History', 'D' => 'World History and History of Europe, Asia, Africa', 'E-F' => 'History of the Americas', 'G' => 'Geography, Anthropology, Recreation', 'H' => 'Social Sciences', 'J' => 'Political Science', 'K' => 'Law', 'L' => 'Education', 'M' => 'Music and Books on Music', 'N' => 'Fine Arts', 'P' => 'Language and Literature', 'Q' => 'Science', 'R' => 'Medicine', 'S' => 'Agriculture', 'T' => 'Technology', 'U' => 'Military Science', 'V' => 'Naval Science', 'Z' => 'Bibliography, Library Science'] as $code => $name)
                                <div class="loc-option" data-code="{{ $code }}">{{ $code }} - {{ $name }}</div>
                            @endforeach
                        </div>
                    </div>

                    <!-- 11. Shelf Location -->
                    <div class="form-group">
                        <label for="shelfLocationInput">Shelf Location</label>
                        <input type="text" name="shelf_location" id="shelfLocationInput" value="{{ old('shelf_location', $book->shelf_location ?? '') }}" placeholder="e.g. Aisle 4, Shelf B-12">
                        <small class="field-hint">Physical location of the book</small>
                    </div>

                    <!-- 12. QR Code / Barcode -->
                    <div class="form-group">
                        <label for="barcodeInput">QR Code / Barcode</label>
                        <input type="text" name="barcode" id="barcodeInput" value="{{ old('barcode', $book->barcode ?? '') }}" placeholder="QR Code number">
                        <small class="field-hint">The title's code. Each copy also gets its own code ({{ $isEdit && $book->barcode ? $book->barcode : 'title code' }}-C1, -C2…)</small>
                    </div>

                    <!-- 6. Physical Copies: one row per copy, each with its own accession and call number -->
                    <div class="form-group form-group-full" id="copiesSection">
                        <label>Physical Copies <span class="copies-count" id="copyCountBadge">{{ count($copyRows) }} {{ Str::plural('copy', count($copyRows)) }}</span></label>
                        <small class="field-hint" id="copiesHint">
                            Each copy has its own accession number, call number and QR label. Every call number must be different (add "c.2", "c.3"…).
                            <span id="researchCopiesHint" style="display:none;">Research and Innovation works keep at least 3 copies; their copies may share one accession number.</span>
                        </small>
                        <div class="table-wrap">
                            <table class="copy-rows-table">
                                <thead>
                                    <tr>
                                        <th style="width:60px;">Copy</th>
                                        <th>Accession No.</th>
                                        <th>Call No.</th>
                                        <th>Shelf Location</th>
                                        <th>Barcode / QR</th>
                                        @if($isEdit)<th style="width:100px;">Status</th>@endif
                                        <th style="width:40px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="copyRows">
                                @foreach($copyRows as $i => $row)
                                    @php
                                        $saved = !empty($row['id']) ? $existingById->get((int) $row['id']) : null;
                                        $copyLabel = $saved ? $saved->label() : 'new';
                                    @endphp
                                    <tr class="copy-row {{ $saved ? 'is-saved' : 'is-new' }}" data-copy-number="{{ $saved?->copy_number }}">
                                        <td class="copy-label">
                                            {{ $copyLabel }}
                                            @if($saved)<input type="hidden" name="copy_rows[{{ $i }}][id]" value="{{ $saved->id }}">@endif
                                        </td>
                                        <td><input type="text" name="copy_rows[{{ $i }}][accession_number]" value="{{ $row['accession_number'] ?? '' }}" maxlength="100" placeholder="e.g. 24-040683" aria-label="Accession number" class="@error('copy_rows.'.$i.'.accession_number') is-invalid @enderror"></td>
                                        <td><input type="text" name="copy_rows[{{ $i }}][call_number]" value="{{ $row['call_number'] ?? '' }}" maxlength="150" placeholder="e.g. QA76.73 .P98 2024 c.1" aria-label="Call number" class="copy-call @error('copy_rows.'.$i.'.call_number') is-invalid @enderror" @if(!empty($row['call_number'])) data-touched="1" @endif></td>
                                        <td><input type="text" name="copy_rows[{{ $i }}][shelf_location]" value="{{ $row['shelf_location'] ?? '' }}" maxlength="255" aria-label="Shelf location"></td>
                                        <td><input type="text" name="copy_rows[{{ $i }}][barcode]" value="{{ $row['barcode'] ?? '' }}" maxlength="120" placeholder="Automatic" aria-label="Barcode" class="@error('copy_rows.'.$i.'.barcode') is-invalid @enderror"></td>
                                        @if($isEdit)
                                            <td>@if($saved)<span class="copy-status status-{{ $saved->status }}">{{ $statusLabels[$saved->status] ?? $saved->status }}</span>@else<span class="copy-status">New</span>@endif</td>
                                        @endif
                                        <td>
                                            @unless($saved)
                                                <button type="button" class="btn-row-remove" onclick="removeCopyRow(this)" title="Remove this row" aria-label="Remove this row">&times;</button>
                                            @endunless
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="copies-actions">
                            <button type="button" class="btn-add-copy" onclick="addCopyRow()">+ Add copy</button>
                            @if($isEdit)
                                <a href="{{ route('admin.books', ['tab' => 'copies', 'copies_search' => $book->title]) }}" class="copies-link">Remove copies or change their status in Copies &amp; Inventory →</a>
                            @endif
                        </div>
                    </div>

                    <!-- 13. Subject/Keywords -->
                    <div class="form-group form-group-full">
                        <label for="subjectInput">Subject/Keywords</label>
                        <textarea name="subject" id="subjectInput" rows="3" placeholder="e.g., Mathematics, Programming, Databases">{{ old('subject', $book->subject ?? '') }}</textarea>
                        <small class="field-hint">Enter main subject (e.g., Mathematics)</small>
                    </div>

                    <!-- 14. Sub-Keywords -->
                    <div class="form-group form-group-full">
                        <label for="keywordsInput">Sub-Keywords (Optional)</label>
                        <textarea name="keywords" id="keywordsInput" rows="3" placeholder="e.g., Logic, Financial Math, Algebra, Calculus">{{ old('keywords', $book->keywords ?? '') }}</textarea>
                        <small class="field-hint">Separate keywords with commas</small>
                    </div>

                    <!-- 15. Table of Contents Images -->
                    <div class="form-group form-group-full">
                        <label>Table of Contents Images</label>

                        @if($isEdit && $book->tocImages && $book->tocImages->count() > 0)
                            <div style="margin-bottom:12px;">
                                <div style="font-size:0.8rem; font-weight:700; color:#374151; margin-bottom:8px;">Existing Pages:</div>
                                <div style="display:flex; flex-wrap:wrap; gap:12px;">
                                    @foreach($book->tocImages as $idx => $tocImg)
                                        <div style="position:relative; width:120px; border:1px solid #e5e7eb; border-radius:8px; overflow:hidden; background:#fff; box-shadow:0 2px 4px rgba(0,0,0,0.05); text-align:center;">
                                            <img src="{{ asset('storage/' . $tocImg->path) }}" alt="TOC Page" style="width:100%; height:110px; object-fit:cover;">
                                            <div style="padding:4px; font-size:0.72rem; color:#555;">Page {{ $idx + 1 }}</div>
                                            <label style="display:block; padding:4px; background:#fef2f2; border-top:1px solid #fecaca; font-size:0.68rem; color:#dc2626; cursor:pointer; font-weight:700;">
                                                <input type="checkbox" name="removed_toc_images[]" value="{{ $tocImg->id }}" style="vertical-align:middle; width:13px; height:13px; accent-color:#dc2626;"> Delete
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="toc-upload-container">
                            <div style="font-size:0.8rem; font-weight:600; color:#4b5563; margin-bottom:6px;">{{ $isEdit ? 'Upload Additional / Replacement TOC Pages:' : 'Upload TOC Pages:' }}</div>
                            <input type="file" name="toc_images[]" id="tocImagesInput" multiple accept="image/*" onchange="handleTocFiles(this)">
                            <div id="tocPreviewsGrid" class="toc-previews-grid" style="display:flex; flex-wrap:wrap; gap:12px; margin-top:12px;"></div>
                        </div>
                        <small class="field-hint">Pick multiple images to append to Table of Contents</small>
                    </div>

                    <!-- 16. New Acquisition -->
                    <div class="form-group">
                        <label>Acquisition Flags</label>
                        <div class="checkbox-group">
                            <input type="checkbox" name="is_new_acquisition" value="1" id="newAcq" {{ old('is_new_acquisition', $book->is_new_acquisition ?? false) ? 'checked' : '' }}>
                            <label for="newAcq">New Acquisition — recently added to collection</label>
                        </div>
                    </div>

                    <!-- 17. Filipiniana Criteria -->
                    <div class="form-group" id="filipinianaFields" style="display:none;">
                        <label>Filipiniana Criteria</label>
                        <small class="field-hint" style="display:block; margin-bottom:8px; color:#666;">Select the criteria that qualifies this book as Filipiniana:</small>
                        <div class="checkbox-group">
                            <input type="checkbox" name="is_filipino_author" value="1" id="isFilAuthor" {{ old('is_filipino_author', $book->is_filipino_author ?? false) ? 'checked' : '' }}>
                            <label for="isFilAuthor">Written by a Filipino author</label>
                        </div>
                        <div class="checkbox-group" style="margin-top:6px;">
                            <input type="checkbox" name="is_ph_published" value="1" id="isPhPub" {{ old('is_ph_published', $book->is_ph_published ?? false) ? 'checked' : '' }}>
                            <label for="isPhPub">Published in the Philippines</label>
                        </div>
                        <div class="checkbox-group" style="margin-top:6px;">
                            <input type="checkbox" name="is_ph_subject" value="1" id="isPhSubj" {{ old('is_ph_subject', $book->is_ph_subject ?? false) ? 'checked' : '' }}>
                            <label for="isPhSubj">About the Philippines (subject/content)</label>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            @if($isEdit)<polyline points="20 6 9 17 4 12"/>@else<path d="M12 5v14M5 12h14"/>@endif
                        </svg>
                        {{ $isEdit ? 'Save Changes' : 'Add Book' }}
                    </button>
                    <a href="{{ route('admin.books') }}" class="btn-outline">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
<style>
/* PUP Theme Variables */
.book-form-page {
    --pup-maroon: #800000;
    --pup-maroon-dark: #5a0000;
    --pup-gold: #FFC72C;
    --pup-gold-dark: #e6b328;
    --bg-main: #f5f5f5;
    --text: #1f2937;
    --text-muted: #6b7280;
    --border: #e5e7eb;
    --radius: 12px;
    --shadow: 0 1px 3px rgba(0,0,0,0.1);
    max-width: 1400px;
    margin: 0 auto;
    padding: 0 1rem;
}

.book-form-page h2 {
    margin: 0 0 8px 0;
    font-size: 1.75rem;
    font-weight: 700;
    color: var(--pup-maroon);
}

.book-form-page .page-subtitle {
    color: var(--text-muted);
    font-size: 0.9375rem;
    margin-bottom: 1.75rem;
}

.alert-error {
    background: #FEF2F2;
    color: #991B1B;
    padding: 1rem 1.25rem;
    border-radius: 10px;
    margin-bottom: 1.5rem;
    border-left: 4px solid #EF4444;
}

.card {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    overflow: hidden;
    margin-bottom: 1.75rem;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1.25rem 1.5rem;
    background: white;
    border-bottom: 1px solid var(--border);
}

.card-header h4 {
    margin: 0;
    font-size: 1.125rem;
    font-weight: 600;
    color: var(--text);
}

.card-badge {
    background: rgba(128, 0, 0, 0.1);
    color: var(--pup-maroon);
    padding: 0.35rem 0.75rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
}

.card-body {
    padding: 1.75rem;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1.25rem;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group-full {
    grid-column: span 2;
}

.form-group label {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--text);
    margin-bottom: 0.5rem;
}

.form-group label .required {
    color: #EF4444;
}

.form-group input,
.form-group select,
.form-group textarea {
    padding: 0.625rem 0.875rem;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 0.9375rem;
    transition: all 0.2s;
    background: white;
    font-family: inherit;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: var(--pup-maroon);
    box-shadow: 0 0 0 3px rgba(128, 0, 0, 0.1);
}

.field-hint {
    color: var(--text-muted);
    font-size: 0.75rem;
    margin-top: 0.375rem;
}

.loc-field {
    grid-column: span 2;
}

.loc-search {
    margin-top: 0.5rem;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-size: 0.875rem;
    width: 100%;
}

.loc-options {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.5rem;
    margin-top: 0.5rem;
    max-height: 200px;
    overflow-y: auto;
    padding: 0.5rem;
    background: #f9fafb;
    border-radius: 8px;
    border: 1px solid var(--border);
}

.loc-option {
    padding: 0.5rem 0.75rem;
    background: white;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-size: 0.8125rem;
    cursor: pointer;
    transition: all 0.2s;
}

.loc-option:hover {
    background: #FDF2F2;
    border-color: var(--pup-maroon);
}

.loc-option.selected {
    background: var(--pup-maroon);
    color: white;
    border-color: var(--pup-maroon);
}

.checkbox-group {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.checkbox-group input[type="checkbox"] {
    width: 1.125rem;
    height: 1.125rem;
    accent-color: var(--pup-maroon);
    cursor: pointer;
}

.checkbox-group label {
    margin-bottom: 0;
    cursor: pointer;
}

.form-actions {
    display: flex;
    gap: 1rem;
    margin-top: 2rem;
    padding-top: 1.5rem;
    border-top: 1px solid var(--border);
}

.btn-primary {
    background: var(--pup-maroon);
    color: white;
    border: none;
    padding: 0.75rem 1.5rem;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.9375rem;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.2s;
}

.btn-primary:hover {
    background: var(--pup-maroon-dark);
    transform: translateY(-1px);
}

.btn-outline {
    background: transparent;
    color: var(--text);
    border: 1px solid var(--border);
    padding: 0.75rem 1.5rem;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.9375rem;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    transition: all 0.2s;
}

.btn-outline:hover {
    background: #f9fafb;
    border-color: var(--text-muted);
}

/* Add-only: ISBN search button and auto-fill highlight */
.btn-fetch {
    background: var(--pup-maroon);
    color: white;
    border: none;
    padding: 0.625rem 1.25rem;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.875rem;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 44px;
    white-space: nowrap;
}
.btn-fetch:hover { background: var(--pup-maroon-dark); transform: translateY(-1px); }
.btn-fetch:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
.auto-filled { animation: highlightPulse 0.5s ease-in-out; }
@keyframes highlightPulse {
    0% { background-color: #fff3cd; border-color: #FFC72C; }
    100% { background-color: white; border-color: var(--border); }
}

/* Physical Copies */
.copies-count {
    display: inline-block;
    margin-left: 8px;
    background: rgba(128, 0, 0, 0.1);
    color: var(--pup-maroon);
    padding: 0.15rem 0.6rem;
    border-radius: 20px;
    font-size: 0.72rem;
    font-weight: 700;
}
.book-form-page .table-wrap { overflow-x: auto; margin-top: 0.5rem; border: 1px solid var(--border); border-radius: 8px; }
.copy-rows-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
.copy-rows-table th {
    background: #f9fafb;
    color: var(--text-muted);
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    text-align: left;
    padding: 0.5rem 0.625rem;
    border-bottom: 1px solid var(--border);
}
.copy-rows-table td { padding: 0.4rem 0.625rem; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
.copy-rows-table tr:last-child td { border-bottom: none; }
.copy-rows-table .copy-label { font-weight: 700; color: var(--pup-maroon); white-space: nowrap; }
.book-form-page .copy-rows-table input {
    width: 100%;
    min-width: 120px;
    padding: 0.45rem 0.6rem;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-size: 0.85rem;
    font-family: inherit;
}
.book-form-page .copy-rows-table input:focus { outline: none; border-color: var(--pup-maroon); box-shadow: 0 0 0 3px rgba(128, 0, 0, 0.1); }
.book-form-page .copy-rows-table input.is-invalid { border-color: #EF4444; background: #FEF2F2; }
.copy-status { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 0.72rem; font-weight: 700; background: #f3f4f6; color: #374151; white-space: nowrap; }
.copy-status.status-available { background: #ECFDF5; color: #059669; }
.copy-status.status-on_loan, .copy-status.status-reserved { background: #EEF2FF; color: #4F46E5; }
.copy-status.status-damaged { background: #FFFBEB; color: #B45309; }
.copy-status.status-lost, .copy-status.status-condemned, .copy-status.status-withdrawn { background: #FEF2F2; color: #DC2626; }
.btn-row-remove {
    width: 28px; height: 28px;
    border: 1px solid #FECACA; border-radius: 6px;
    background: white; color: #DC2626;
    font-size: 1.1rem; line-height: 1; cursor: pointer;
}
.btn-row-remove:hover { background: #FEF2F2; }
.copies-actions { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; margin-top: 0.625rem; }
.btn-add-copy {
    background: white; color: var(--pup-maroon);
    border: 1px dashed var(--pup-maroon); border-radius: 8px;
    padding: 0.45rem 1rem; font-weight: 600; font-size: 0.85rem; cursor: pointer;
}
.btn-add-copy:hover { background: #FDF2F2; }
.copies-link { font-size: 0.8rem; color: var(--pup-maroon); font-weight: 600; text-decoration: none; }
.copies-link:hover { text-decoration: underline; }

@media (max-width: 768px) {
    .form-grid { grid-template-columns: 1fr; }
    .form-group-full, .loc-field { grid-column: span 1; }
    .loc-options { grid-template-columns: repeat(2, 1fr); }
}
</style>

<script>
(function () {
    // Wrapped so the page can be opened again through hx-boost without "already declared" errors.
    const IS_EDIT = @json($isEdit);
    const collectionSelect = document.getElementById('collection');
    const locField = document.getElementById('locField');
    const locNumber = document.getElementById('locNumber');
    const locSearch = document.getElementById('locSearch');
    const shelfInput = document.getElementById('shelfLocationInput');
    const copyRowsBody = document.getElementById('copyRows');
    let allOptions = [];

    function selectedCollection() {
        return collectionSelect ? collectionSelect.options[collectionSelect.selectedIndex] : null;
    }

    function toggleLocField() {
        const selectedOpt = selectedCollection();
        if (!selectedOpt) return;
        const colName = selectedOpt.dataset.name || selectedOpt.text;
        const hasLoc = selectedOpt.dataset.hasLoc === 'true' || ['Library of Congress', 'Filipiniana', 'Circulation'].includes(colName);
        const hasResearch = selectedOpt.dataset.hasResearch === 'true' || colName === 'Research and Innovation' || colName === 'Thesis Collection';
        const isFil = colName === 'Filipiniana';

        if (locField) locField.style.display = hasLoc ? '' : 'none';

        const filFields = document.getElementById('filipinianaFields');
        if (filFields) filFields.style.display = isFil ? '' : 'none';

        const thesisField = document.getElementById('thesisCourseField');
        const researchTypeField = document.getElementById('researchTypeField');
        const isbnSection = document.getElementById('isbnSection');
        const researchHint = document.getElementById('researchCopiesHint');

        if (thesisField)       thesisField.style.display = hasResearch ? '' : 'none';
        if (researchTypeField) researchTypeField.style.display = hasResearch ? '' : 'none';
        if (isbnSection)       isbnSection.style.display = hasResearch ? 'none' : '';
        if (researchHint)      researchHint.style.display = hasResearch ? '' : 'none';

        padCopyRows();
    }
    window.toggleLocField = toggleLocField;

    // ─── Physical copies: one row per copy ───
    function copyRows() {
        return copyRowsBody ? Array.from(copyRowsBody.querySelectorAll('tr.copy-row')) : [];
    }

    function baseCallNumber() {
        const loc = locNumber && locField && locField.style.display !== 'none' ? locNumber.value.trim() : '';
        return loc.replace(/\s+c\.\s*\d+$/i, '');
    }

    // Renumber inputs (copy_rows[0..n]) and labels; new copies continue after the saved ones.
    function reindexCopyRows() {
        const rows = copyRows();
        let next = rows.reduce((max, tr) => tr.classList.contains('is-saved') ? Math.max(max, parseInt(tr.dataset.copyNumber || '0', 10)) : max, 0);
        rows.forEach((tr, i) => {
            tr.querySelectorAll('input[name^="copy_rows["]').forEach(inp => {
                inp.name = inp.name.replace(/^copy_rows\[\d+\]/, 'copy_rows[' + i + ']');
            });
            if (tr.classList.contains('is-new')) {
                next++;
                tr.dataset.copyNumber = next;
                tr.querySelector('.copy-label').textContent = 'c.' + next;
            }
        });
        const badge = document.getElementById('copyCountBadge');
        if (badge) badge.textContent = rows.length + (rows.length === 1 ? ' copy' : ' copies');
        suggestCallNumbers();
    }

    // Fill the call number of rows the admin has not typed in: "<class number> c.N" when there are several copies.
    function suggestCallNumbers() {
        const base = baseCallNumber();
        const rows = copyRows();
        rows.forEach(tr => {
            const input = tr.querySelector('input.copy-call');
            // Saved copies keep what they have; only new rows get a suggestion.
            if (!input || input.dataset.touched === '1' || tr.classList.contains('is-saved')) return;
            input.value = base === '' ? '' : (rows.length > 1 ? base + ' c.' + tr.dataset.copyNumber : base);
        });
    }

    function addCopyRow() {
        if (!copyRowsBody) return;
        const tr = document.createElement('tr');
        tr.className = 'copy-row is-new';
        const cell = (html) => { const td = document.createElement('td'); td.innerHTML = html; tr.appendChild(td); return td; };
        const label = cell('');
        label.className = 'copy-label';
        cell('<input type="text" name="copy_rows[0][accession_number]" maxlength="100" placeholder="e.g. 24-040683" aria-label="Accession number">');
        cell('<input type="text" name="copy_rows[0][call_number]" maxlength="150" class="copy-call" aria-label="Call number">');
        const shelf = cell('<input type="text" name="copy_rows[0][shelf_location]" maxlength="255" aria-label="Shelf location">');
        shelf.querySelector('input').value = shelfInput ? shelfInput.value : '';
        cell('<input type="text" name="copy_rows[0][barcode]" maxlength="120" placeholder="Automatic" aria-label="Barcode">');
        if (IS_EDIT) cell('<span class="copy-status">New</span>');
        cell('<button type="button" class="btn-row-remove" title="Remove this row" aria-label="Remove this row">&times;</button>')
            .querySelector('button').addEventListener('click', function () { removeCopyRow(this); });
        copyRowsBody.appendChild(tr);
        reindexCopyRows();
        return tr;
    }
    window.addCopyRow = function () {
        const tr = addCopyRow();
        if (tr) tr.querySelector('input').focus();
    };

    function removeCopyRow(btn) {
        const tr = btn.closest('tr');
        if (!tr || !tr.classList.contains('is-new')) return;
        const min = minCopies();
        if (copyRows().length <= Math.max(1, min)) {
            alert(min > 1 ? 'This collection needs at least ' + min + ' copies.' : 'A book needs at least one copy.');
            return;
        }
        tr.remove();
        reindexCopyRows();
    }
    window.removeCopyRow = removeCopyRow;

    function minCopies() {
        const opt = selectedCollection();
        return opt && opt.value ? parseInt(opt.dataset.minCopies || '1', 10) : 1;
    }

    // Research works start with (and keep) 3 copies.
    function padCopyRows() {
        const min = minCopies();
        while (copyRows().length < min) addCopyRow();
    }

    if (copyRowsBody) {
        copyRowsBody.addEventListener('input', (e) => {
            if (e.target.classList.contains('copy-call')) {
                e.target.dataset.touched = e.target.value.trim() === '' ? '' : '1';
            }
        });
    }
    if (locNumber) locNumber.addEventListener('input', suggestCallNumbers);

    // ─── A-Z classification picker ───
    function filterLocOptions() {
        const query = locSearch.value.toLowerCase();
        allOptions.forEach(opt => {
            opt.style.display = opt.textContent.toLowerCase().includes(query) ? '' : 'none';
        });
    }

    function initLocOptions() {
        allOptions = Array.from(document.querySelectorAll('.loc-option'));
        allOptions.forEach(option => {
            option.addEventListener('click', function () {
                allOptions.forEach(opt => opt.classList.remove('selected'));
                this.classList.add('selected');
                if (locNumber) {
                    locNumber.value = this.dataset.code;
                    locNumber.dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (locSearch) locSearch.value = '';
                filterLocOptions();
            });
        });
        if (locSearch) locSearch.addEventListener('input', filterLocOptions);
    }

    @unless($isEdit)
    // ============================================
    // ISBN AUTO-FILL FUNCTIONALITY
    // ============================================
    
    const fetchBtn = document.getElementById('fetchBookBtn');
    const isbnInput = document.getElementById('isbnInput');
    const loadingDiv = document.getElementById('isbnLoading');
    const errorDiv = document.getElementById('isbnError');
    
    // Form fields to auto-fill
    const titleInput = document.getElementById('titleInput');
    const authorInput = document.getElementById('authorInput');
    const publisherInput = document.getElementById('publisherInput');
    const publicationYearInput = document.getElementById('publicationYearInput');
    const subjectInput = document.getElementById('subjectInput');
    const keywordsInput = document.getElementById('keywordsInput');
    
    function highlightField(field) {
        if (!field) return;
        field.classList.add('auto-filled');
        setTimeout(() => {
            field.classList.remove('auto-filled');
        }, 500);
    }
    
    function setFieldValue(field, value) {
        if (field && value) {
            const oldValue = field.value;
            if (oldValue !== value) {
                field.value = value;
                highlightField(field);
                const event = new Event('change', { bubbles: true });
                field.dispatchEvent(event);
            }
        }
    }
    
    function setSelectValue(selectElement, value) {
        if (selectElement && value) {
            for (let i = 0; i < selectElement.options.length; i++) {
                if (selectElement.options[i].value === value) {
                    selectElement.selectedIndex = i;
                    highlightField(selectElement);
                    const event = new Event('change', { bubbles: true });
                    selectElement.dispatchEvent(event);
                    break;
                }
            }
        }
    }
    
    function clearError() {
        errorDiv.style.display = 'none';
        errorDiv.innerHTML = '';
    }
    
    function showError(message) {
        errorDiv.innerHTML = message;
        errorDiv.style.display = 'block';
        setTimeout(() => {
            if (errorDiv.style.display === 'block') {
                errorDiv.style.display = 'none';
            }
        }, 5000);
    }
    
    async function fetchBookByIsbn() {
        let isbn = isbnInput.value.trim();
        
        clearError();
        
        if (!isbn) {
            showError('Please enter an ISBN number.');
            isbnInput.focus();
            return;
        }
        
        isbn = isbn.replace(/[^0-9X]/gi, '');
        
        if (isbn.length < 10) {
            showError('Invalid ISBN format. Please enter at least 10 digits.');
            isbnInput.focus();
            return;
        }
        
        fetchBtn.disabled = true;
        loadingDiv.style.display = 'block';
        fetchBtn.innerHTML = `
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="2" x2="12" y2="6"/>
                <line x1="12" y1="18" x2="12" y2="22"/>
                <line x1="2" y1="12" x2="6" y2="12"/>
                <line x1="18" y1="12" x2="22" y2="12"/>
            </svg>
            Searching...
        `;
        
        try {
            // url() keeps the app's base path, so this also works under /library-api/public
            const response = await fetch(`{{ url('admin/books/fetch-by-isbn') }}/${encodeURIComponent(isbn)}`, {
                headers: { 'Accept': 'application/json' },
            });
            const result = await response.json();
            
            if (result.success && result.data) {
                const data = result.data;
                
                setFieldValue(titleInput, data.title);
                setFieldValue(authorInput, data.author);
                setFieldValue(publisherInput, data.publisher);
                setFieldValue(publicationYearInput, data.publication_year);
                setFieldValue(subjectInput, data.subject);
                
                if (data.keywords && keywordsInput) {
                    setFieldValue(keywordsInput, data.keywords);
                }
                
                if (data.collection && collectionSelect) {
                    setSelectValue(collectionSelect, data.collection);
                }
                
                let autoFilledFields = [];
                if (data.title) autoFilledFields.push('Title');
                if (data.author) autoFilledFields.push('Author');
                if (data.publisher) autoFilledFields.push('Publisher');
                if (data.publication_year) autoFilledFields.push('Publication Year');
                if (data.subject) autoFilledFields.push('Subject');
                if (data.keywords) autoFilledFields.push('Sub-Keywords');
                if (data.collection) autoFilledFields.push('Collection');
                
                const successMsg = document.createElement('div');
                successMsg.style.cssText = 'margin-top: 8px; color: #10b981; font-size: 0.75rem;';
                successMsg.innerHTML = `✅ Book information loaded! Auto-filled: ${autoFilledFields.join(', ')}. Please review and edit if needed.`;
                loadingDiv.parentNode.insertBefore(successMsg, loadingDiv.nextSibling);
                setTimeout(() => successMsg.remove(), 4000);
                
            } else {
                showError(result.message || 'Book not found. Please check the ISBN or enter details manually.');
            }
        } catch (error) {
            console.error('Fetch error:', error);
            showError('Network error. Please check your connection and try again.');
        } finally {
            fetchBtn.disabled = false;
            loadingDiv.style.display = 'none';
            fetchBtn.innerHTML = `
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="10" cy="10" r="7"/>
                    <line x1="21" y1="21" x2="15" y2="15"/>
                </svg>
                Search ISBN
            `;
        }
    }
    
    if (fetchBtn) {
        fetchBtn.addEventListener('click', fetchBookByIsbn);
    }
    
    if (isbnInput) {
        isbnInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                fetchBookByIsbn();
            }
        });
    }
    

    // ─── Next free barcode for the chosen collection (Add only) ───
    // Once the admin types their own barcode, suggestions stop overwriting it (until the field is cleared).
    const barcodeInput = document.getElementById('barcodeInput');
    let barcodeEdited = barcodeInput ? barcodeInput.value.trim() !== '' : false;
    if (barcodeInput) {
        barcodeInput.addEventListener('input', () => {
            barcodeEdited = barcodeInput.value.trim() !== '';
        });
    }

    async function suggestBarcode() {
        if (!barcodeInput || barcodeEdited) return;
        const selectedOpt = selectedCollection();
        const collection = selectedOpt && selectedOpt.value ? (selectedOpt.dataset.name || selectedOpt.text) : '';
        if (!collection) return;

        const url = new URL(@json(route('books.next-barcode')), window.location.origin);
        url.searchParams.set('collection', collection);
        url.searchParams.set('loc_class', locNumber ? locNumber.value : '');

        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) {
                console.warn('Barcode suggestion unavailable (HTTP ' + res.status + ')');
                return;
            }
            const data = await res.json();
            if (data.barcode && !barcodeEdited) barcodeInput.value = data.barcode;
        } catch (err) {
            console.warn('Barcode suggestion error:', err);
        }
    }

    if (collectionSelect) collectionSelect.addEventListener('change', suggestBarcode);
    if (locNumber) locNumber.addEventListener('input', suggestBarcode);
    if (collectionSelect && collectionSelect.value) suggestBarcode();
    @endunless

    if (collectionSelect) {
        collectionSelect.addEventListener('change', toggleLocField);
        toggleLocField();
    }
    initLocOptions();
    reindexCopyRows();

    // ─── Cover Image Preview ───
    window.previewCoverImage = function (input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function (e) {
                document.getElementById('coverPreviewImg').src = e.target.result;
                document.getElementById('coverPreviewArea').style.display = 'block';
            };
            reader.readAsDataURL(input.files[0]);
        }
    };

    window.removeCoverPreview = function () {
        const input = document.getElementById('coverImageInput');
        if (input) input.value = '';
        document.getElementById('coverPreviewArea').style.display = 'none';
        document.getElementById('coverPreviewImg').src = '#';
    };

    // ─── Table of Contents Multi-Image Preview & Management ───
    let selectedTocFiles = [];

    window.handleTocFiles = function (input) {
        const grid = document.getElementById('tocPreviewsGrid');
        if (!grid) return;
        grid.innerHTML = '';
        selectedTocFiles = Array.from(input.files);

        selectedTocFiles.forEach((file, index) => {
            const reader = new FileReader();
            reader.onload = function (e) {
                const card = document.createElement('div');
                card.className = 'toc-preview-card';
                card.style.cssText = 'position:relative; width:120px; height:150px; border:1.5px solid #e5e7eb; border-radius:8px; overflow:hidden; background:#fafafa; display:flex; flex-direction:column; align-items:center; justify-content:center; box-shadow:0 2px 6px rgba(0,0,0,0.05);';
                card.innerHTML = `
                    <img src="${e.target.result}" alt="TOC Page" style="width:100%; height:115px; object-fit:cover;">
                    <div style="font-size:0.7rem; color:#555; padding:3px 4px; text-align:center; width:100%; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                        New Page ${index + 1}
                    </div>
                    <button type="button" onclick="removeTocFile(${index})" style="position:absolute; top:4px; right:4px; background:rgba(220,38,38,0.9); color:#fff; border:none; border-radius:50%; width:22px; height:22px; font-size:12px; font-weight:bold; cursor:pointer; display:flex; align-items:center; justify-content:center;" title="Remove image">&times;</button>
                `;
                grid.appendChild(card);
            };
            reader.readAsDataURL(file);
        });
    };

    window.removeTocFile = function (index) {
        selectedTocFiles.splice(index, 1);
        const dt = new DataTransfer();
        selectedTocFiles.forEach(file => dt.items.add(file));
        const input = document.getElementById('tocImagesInput');
        input.files = dt.files;
        window.handleTocFiles(input);
    };
})();
</script>
