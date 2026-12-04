@extends('layouts.admin')

@section('title', 'Books')

@php
    // Library-wide totals for the stat cards; the tables below are filtered and
    // paginated on the server (see App\Queries\AdminBookFilters).
    $totalBooks     = (int) ($allBooksStats->total_books ?? 0);
    $totalCopies    = (int) ($allBooksStats->total_copies ?? 0);
    $availableCount = (int) ($allBooksStats->available_count ?? 0);
    $borrowedCount  = (int) ($allBooksStats->borrowed_count ?? 0);
    $condemnedCount = (int) ($allBooksStats->condemned_count ?? 0);
    $archivedCount  = (int) ($allBooksStats->archived_count ?? 0);
    $activeTab      = $activeTab ?? 'catalog';
@endphp
@section('content')
<style>
/* ── Variables ─────────────────────────────────────── */
.books-page {
    --pup-maroon: #800000;
    --pup-maroon-dark: #5a0000;
    --pup-gold: #FFC72C;
    --pup-gold-dark: #e6b328;
    --bg-main: #f5f5f5;
    --text: #1f2937;
    --text-muted: #6b7280;
    --border: #e5e7eb;
    --radius: 12px;
    --shadow: 0 1px 3px rgba(0,0,0,0.08);
    --shadow-md: 0 4px 12px rgba(0,0,0,0.1);
    max-width: 1400px;
    margin: 0 auto;
    padding: 0 1rem;
}

/* ── Page Header ─────────────────────────────────── */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 24px;
    border-left: 4px solid var(--pup-gold);
    padding-left: 16px;
}
.page-header h1 {
    margin: 0 0 4px;
    font-size: 1.75rem;
    font-weight: 700;
    color: var(--pup-maroon);
    letter-spacing: -0.025em;
}
.page-header p { margin: 0; color: var(--text-muted); font-size: 0.9375rem; }

/* ── Alerts ─────────────────────────────────────── */
.alert { padding: 1rem 1.25rem; border-radius: 10px; margin-bottom: 1.5rem; border-left: 4px solid; }
.alert-success { background: #ECFDF5; color: #065F46; border-left-color: #10B981; }
.alert-danger  { background: #FEF2F2; color: #991B1B; border-left-color: #EF4444; }

/* ── Stat Cards ──────────────────────────────────── */
.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 12px;
    margin-bottom: 20px;
}
.stat-mini {
    background: white;
    border-radius: 12px;
    padding: 16px;
    text-align: center;
    border: 1px solid var(--border);
    border-left: 4px solid var(--border);
    box-shadow: var(--shadow);
    transition: transform 0.18s, box-shadow 0.18s;
}
.stat-mini:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
.stat-mini.total     { border-left-color: var(--pup-maroon); }
.stat-mini.available { border-left-color: #10B981; }
.stat-mini.borrowed  { border-left-color: #6366F1; }
.stat-mini.condemned { border-left-color: #EF4444; }
.stat-mini.archived  { border-left-color: #F59E0B; }
.stat-mini-icon {
    margin: 0 auto 8px;
    width: 38px; height: 38px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
}
.stat-mini.total     .stat-mini-icon { background: rgba(128,0,0,0.1); color: var(--pup-maroon); }
.stat-mini.available .stat-mini-icon { background: #ECFDF5; color: #059669; }
.stat-mini.borrowed  .stat-mini-icon { background: #EEF2FF; color: #4F46E5; }
.stat-mini.condemned .stat-mini-icon { background: #FEF2F2; color: #DC2626; }
.stat-mini.archived  .stat-mini-icon { background: #FEF3C7; color: #D97706; }
.stat-mini-num {
    font-size: 1.8rem;
    font-weight: 700;
    line-height: 1.1;
    color: var(--pup-maroon);
}
.stat-mini.available .stat-mini-num { color: #059669; }
.stat-mini.borrowed  .stat-mini-num { color: #4F46E5; }
.stat-mini.condemned .stat-mini-num { color: #DC2626; }
.stat-mini.archived  .stat-mini-num { color: #D97706; }
.stat-mini-label { font-size: 0.78rem; color: var(--text-muted); margin-top: 3px; font-weight: 500; }


/* ── Filter Bar ──────────────────────────────────── */
.filter-sort-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
    background: white;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 16px;
    align-items: flex-end;
    box-shadow: var(--shadow);
}
.selection-banner {
    padding: 10px 20px; background: #FFF8E1; border-bottom: 1px solid #FDE68A;
    color: #5a0000; font-size: 0.85rem; text-align: center;
}
.link-btn {
    background: none; border: none; padding: 0; font: inherit; font-weight: 700;
    color: var(--pup-maroon, #800000); text-decoration: underline; cursor: pointer;
}
.link-btn:disabled { opacity: 0.6; cursor: progress; }
.filter-group { flex: 1 1 155px; display: flex; flex-direction: column; gap: 4px; }
.filter-label { font-size: 0.71rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px; }
.filter-input, .filter-select {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 0.875rem;
    background: white;
    transition: all 0.2s;
    font-family: inherit;
}
.filter-input:focus, .filter-select:focus {
    outline: none;
    border-color: var(--pup-maroon);
    box-shadow: 0 0 0 3px rgba(128,0,0,0.1);
}
.btn-reset {
    background: var(--pup-maroon);
    color: white;
    border: none;
    padding: 9px 20px;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.875rem;
    cursor: pointer;
    transition: all 0.2s;
    white-space: nowrap;
    align-self: flex-end;
    font-family: inherit;
}
.btn-reset:hover { background: var(--pup-maroon-dark); transform: translateY(-1px); }

/* ── Cards ───────────────────────────────────────── */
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
    padding: 1.125rem 1.5rem;
    border-bottom: 1px solid var(--border);
    background: white;
    flex-wrap: wrap;
    gap: 0.75rem;
}
.card-header h3 { margin: 0; font-weight: 600; color: var(--pup-maroon); font-size: 1.05rem; }
.card-badge {
    font-size: 0.75rem;
    color: var(--text-muted);
    background: var(--bg-main);
    padding: 0.3rem 0.75rem;
    border-radius: 20px;
    display: inline-block;
}

/* ── Table ───────────────────────────────────────── */
.table-responsive { overflow-x: auto; }
.data-table { width: 100%; border-collapse: collapse; }
.data-table th {
    background: #6a0000;
    color: white;
    padding: 12px 14px;
    text-align: left;
    font-weight: 600;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.data-table td {
    padding: 11px 14px;
    border-bottom: 1px solid var(--border);
    font-size: 0.875rem;
    vertical-align: middle;
}
.data-table tbody tr:nth-child(even) { background: #fafafa; }
.data-table tbody tr:hover { background: #FEFCE8; }

/* ── Export menu ─────────────────────────────────── */
.export-menu { position: relative; }
.export-menu > summary { list-style: none; cursor: pointer; }
.export-menu > summary::-webkit-details-marker { display: none; }
.export-menu-list {
    position: absolute;
    right: 0;
    top: calc(100% + 6px);
    z-index: 30;
    min-width: 210px;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 10px;
    box-shadow: var(--shadow-md);
    padding: 6px;
}
.export-menu-list a {
    display: flex;
    flex-direction: column;
    gap: 1px;
    padding: 9px 12px;
    border-radius: 7px;
    color: var(--text);
    text-decoration: none;
    font-size: 0.875rem;
}
.export-menu-list a span { color: var(--text-muted); font-size: 0.75rem; }
.export-menu-list a:hover,
.export-menu-list a:focus-visible { background: #FEFCE8; outline: none; }

/* ── Import options (duplicates + default copies) ── */
.import-options {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 14px;
    padding: 14px 16px;
    margin-bottom: 14px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
}
.import-options label { display: block; font-size: 0.8rem; font-weight: 700; color: #0f172a; margin-bottom: 6px; }
.import-options select,
.import-options input {
    width: 100%;
    padding: 8px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.875rem;
    background: #fff;
    color: #0f172a;
}
.import-options small { display: block; margin-top: 5px; color: #475569; font-size: 0.75rem; line-height: 1.4; }
.dup-badge {
    display: inline-block;
    margin-left: 6px;
    font-size: 0.7rem;
    font-weight: 600;
    padding: 2px 7px;
    border-radius: 4px;
    border: 1px solid #fde68a;
    background: #fef3c7;
    color: #92400e;
}
@media (max-width: 640px) { .import-options { grid-template-columns: 1fr; } }

/* ── Cover thumbnail + call number (Books tab) ───── */
.cover-thumb {
    position: relative;
    width: 40px;
    height: 56px;
    border-radius: 4px;
    overflow: hidden;
    background: #f3f0ee;
    border: 1px solid var(--border);
    color: #b9a8a8;
    display: flex;
    align-items: center;
    justify-content: center;
}
/* The photo sits on top of the book icon; if it fails to load it is removed and the icon shows. */
.cover-thumb img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.call-no {
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
    font-size: 0.78rem;
    color: var(--text);
    white-space: nowrap;
}
.call-no.is-empty { color: var(--text-muted); }

/* ── Status Badges ───────────────────────────────── */
.badge-available, .badge-archived, .badge-condemned, .badge-borrowed, .badge-reserved {
    display: inline-block;
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    border: 1px solid transparent;
}
.badge-available { background: rgba(255,199,44,0.18); color: #5a2d00; border-color: rgba(255,199,44,0.5); }
.badge-archived  { background: rgba(128,0,0,0.07); color: #800000; border-color: rgba(128,0,0,0.2); }
.badge-condemned { background: #800000; color: white; border-color: #800000; }
.badge-borrowed  { background: rgba(128,0,0,0.1); color: #800000; border-color: rgba(128,0,0,0.28); }
.badge-reserved  { background: #fef9c3; color: #854d0e; border-color: #fde68a; }
.status-badge { display: inline-block; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 600; border: 1px solid transparent; }
.status-badge.borrowed { background: rgba(128,0,0,0.1); color: #800000; border-color: rgba(128,0,0,0.28); }
.status-badge.returned { background: rgba(255,199,44,0.18); color: #5a2d00; border-color: rgba(255,199,44,0.5); }


/* ── Edition Group Row ───────────────────────────── */
.edition-group-row td {
    background: linear-gradient(90deg, rgba(128,0,0,0.06), transparent);
    padding: 8px 14px 8px 10px;
    border-bottom: 1px solid rgba(128,0,0,0.1);
    cursor: pointer;
    user-select: none;
}
.edition-group-row:hover td { background: linear-gradient(90deg, rgba(128,0,0,0.1), transparent); }
.edition-group-toggle {
    display: inline-flex; align-items: center; gap: 8px;
    font-size: 0.8rem; font-weight: 700; color: #800000;
}
.edition-chevron { transition: transform 0.2s; }

/* ── Action Buttons ──────────────────────────────── */
.action-btn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 5px 11px;
    border-radius: 6px;
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.18s;
    border: 1.5px solid transparent;
    text-decoration: none;
    font-family: inherit;
    line-height: 1.4;
    white-space: nowrap;
}
.action-btn:hover { transform: translateY(-1px); }
.btn-edit      { background: #FFF7DC; color: #6b3d00; border-color: #FFC72C; }
.btn-edit:hover { background: #FFC72C; color: #5a0000; border-color: #FFC72C; }
.btn-archive   { background: rgba(128,0,0,0.05); color: #800000; border-color: rgba(128,0,0,0.35); }
.btn-archive:hover { background: #800000; color: white; border-color: #800000; }
.btn-unarchive { background: rgba(255,199,44,0.1); color: #5a3000; border-color: rgba(255,199,44,0.55); }
.btn-unarchive:hover { background: #FFC72C; color: #5a0000; border-color: #FFC72C; }
.btn-condemn   { background: #800000; color: white; border-color: #800000; }
.btn-condemn:hover { background: #5a0000; color: white; border-color: #5a0000; }
.btn-uncondemn { background: #FFC72C; color: #5a0000; border-color: #FFC72C; }
.btn-uncondemn:hover { background: #e6b328; color: #5a0000; border-color: #e6b328; }
.btn-print     { background: rgba(128,0,0,0.04); color: #800000; border-color: rgba(128,0,0,0.22); border-style: dashed; }
.btn-print:hover { background: rgba(128,0,0,0.1); border-style: solid; }
.actions-cell  { display: flex; gap: 4px; flex-wrap: wrap; align-items: flex-start; }


/* ── Empty State ─────────────────────────────────── */
.empty-state { text-align: center; padding: 3rem; color: var(--text-muted); }
.empty-state svg { margin-bottom: 1rem; opacity: 0.45; }
.empty-state p { margin: 0; font-size: 0.9375rem; }

/* ── Primary Button ──────────────────────────────── */
.btn-primary {
    background: var(--pup-gold); color: var(--pup-maroon);
    border: none; padding: 0.625rem 1.25rem; border-radius: 8px;
    font-weight: 700; cursor: pointer; transition: all 0.2s;
    display: inline-flex; align-items: center; gap: 0.5rem;
    text-decoration: none; font-family: inherit; font-size: 0.9rem; white-space: nowrap;
}
.btn-primary:hover { background: var(--pup-gold-dark); transform: translateY(-1px); }


/* ── Pagination ──────────────────────────────────── */
.pagination-container {
    padding: 1rem 1.5rem; border-top: 1px solid var(--border);
    background: white; display: flex; justify-content: space-between;
    align-items: center; flex-wrap: wrap; gap: 0.75rem;
}
.pagination-info { font-size: 0.85rem; color: var(--text-muted); }
.pagination-controls { display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap; }
.pagination-btn {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 6px 12px; background: white; border: 1px solid var(--border);
    border-radius: 7px; color: var(--text); font-size: 0.85rem;
    font-weight: 500; cursor: pointer; transition: all 0.2s; font-family: inherit;
}
.pagination-btn:hover:not(:disabled) { background: var(--pup-gold); border-color: var(--pup-gold); color: var(--pup-maroon); }
.pagination-btn:disabled { opacity: 0.45; cursor: not-allowed; }
.page-numbers { display: flex; gap: 4px; flex-wrap: wrap; }
.page-number {
    min-width: 34px; height: 34px; display: flex; align-items: center;
    justify-content: center; padding: 0 6px; background: white;
    border: 1px solid var(--border); border-radius: 7px; color: var(--text);
    font-size: 0.85rem; font-weight: 500; cursor: pointer;
    transition: all 0.2s; font-family: inherit;
}
.page-number:hover { background: var(--pup-gold); border-color: var(--pup-gold); color: var(--pup-maroon); }
.page-number.active { background: var(--pup-maroon); border-color: var(--pup-maroon); color: white; }

/* ── Condemn Modal Animation ─────────────────────── */
@keyframes condemnSlideIn {
    from { opacity: 0; transform: translateY(-28px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0)    scale(1); }
}
@keyframes condemnBackdropIn {
    from { opacity: 0; }
    to   { opacity: 1; }
}

/* ── Tab Navigation ───────────────────────────────── */
.books-tabs-nav {
    display: flex;
    gap: 10px;
    margin-bottom: 22px;
    border-bottom: 2px solid var(--border);
    padding-bottom: 10px;
    flex-wrap: wrap;
}
.tab-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    border-radius: 10px;
    border: 1.5px solid var(--border);
    background: white;
    color: var(--text-muted);
    font-size: 0.9rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    font-family: inherit;
    box-shadow: var(--shadow);
}
.tab-pill:hover {
    color: var(--pup-maroon);
    background: #FFFDF5;
    border-color: rgba(255,199,44,0.6);
    transform: translateY(-1px);
}
.tab-pill.active {
    background: var(--pup-maroon);
    color: white;
    border-color: var(--pup-maroon);
    box-shadow: 0 4px 14px rgba(128,0,0,0.25);
}
.tab-pill.active .pill-badge {
    background: var(--pup-gold);
    color: var(--pup-maroon);
}
.pill-badge {
    font-size: 0.72rem;
    padding: 3px 9px;
    border-radius: 20px;
    background: rgba(0,0,0,0.07);
    color: inherit;
    font-weight: 700;
}
.copy-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 4px 10px;
    border-radius: 8px;
    font-size: 0.8rem;
    font-weight: 700;
}
.copy-pill.total     { background: rgba(128,0,0,0.09); color: var(--pup-maroon); }
.copy-pill.available { background: #ECFDF5; color: #059669; }
.copy-pill.borrowed  { background: #EEF2FF; color: #4F46E5; }
.copy-pill.empty     { background: #FEF2F2; color: #DC2626; }

/* ── Copies tab: a title with several copies is a folder ── */
.copy-folder-toggle { display:inline-flex; align-items:center; gap:6px; background:none; border:0; padding:2px 0; cursor:pointer; font:inherit; color:inherit; }
.copy-folder-toggle .chevron { color:var(--text-muted); transition:transform .15s; flex-shrink:0; }
.copy-folder-toggle[aria-expanded="true"] .chevron { transform:rotate(90deg); color:var(--pup-maroon); }
.copy-folder-toggle .folder-icon { color:#b45309; flex-shrink:0; }
.copy-folder-toggle:focus-visible { outline:2px solid var(--pup-maroon); outline-offset:2px; border-radius:4px; }
.copy-folder-toggle .acc-badge { background:rgba(128,0,0,0.08); color:var(--pup-maroon); padding:4px 8px; border-radius:6px; font-family:monospace; font-weight:700; font-size:0.8rem; border:1px solid rgba(128,0,0,0.18); }
.copy-folder-toggle .acc-more { font-size:0.72rem; font-weight:700; color:#b45309; }
.copy-title-row.is-open > td { background:#fffbeb; }
.copy-folder-row > td { padding:0 !important; background:#fafafa; }
.copy-folder { padding:12px 16px 16px 40px; border-left:3px solid #b45309; }
.copy-folder-errors { background:#FEF2F2; color:#991B1B; border-left:3px solid #EF4444; padding:8px 12px; border-radius:6px; margin-bottom:10px; font-size:0.82rem; }
.copy-list { width:100%; border-collapse:collapse; font-size:0.82rem; background:#fff; border:1px solid #e5e7eb; border-radius:8px; }
.copy-list th { background:#f3f4f6; color:#374151; text-align:left; padding:7px 10px; font-size:0.72rem; text-transform:uppercase; letter-spacing:0.4px; font-weight:700; }
.copy-list td { padding:7px 10px; border-top:1px solid #f1f5f9; vertical-align:middle; }
.copy-list .mono { font-family:monospace; }
.copy-list .muted, .copy-folder .muted { color:var(--text-muted); }
.copy-actions { display:flex; gap:6px; justify-content:flex-end; align-items:center; }
.copy-actions form { margin:0; }
.copy-status { display:inline-block; padding:2px 8px; border-radius:10px; font-size:0.72rem; font-weight:700; background:#f3f4f6; color:#374151; }
.copy-status.status-available { background:#ECFDF5; color:#059669; }
.copy-status.status-on_loan, .copy-status.status-reserved { background:#EEF2FF; color:#4F46E5; }
.copy-status.status-damaged { background:#FFFBEB; color:#B45309; }
.copy-status.status-lost, .copy-status.status-condemned, .copy-status.status-withdrawn { background:#FEF2F2; color:#DC2626; }
.dup-flag { display:inline-block; margin-left:6px; font-family:inherit; font-size:0.68rem; font-weight:700; color:#B45309; background:#FFFBEB; border:1px solid #FDE68A; padding:1px 6px; border-radius:8px; }
.btn-qr { background:#fff; color:var(--pup-maroon); border:1px solid rgba(128,0,0,0.3); }
.btn-remove { background:#fff; color:#DC2626; border:1px solid #FECACA; }
.btn-remove:disabled { opacity:0.45; cursor:not-allowed; }
.btn-save { background:var(--pup-maroon); color:#fff; border:1px solid var(--pup-maroon); }
.copy-form { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; }
.copy-form label { display:flex; flex-direction:column; gap:3px; font-size:0.72rem; font-weight:700; color:#374151; }
.copy-form input, .copy-form select { padding:6px 8px; border:1px solid #d1d5db; border-radius:6px; font-size:0.82rem; min-width:140px; font-family:inherit; }
.copy-form input:focus, .copy-form select:focus { outline:none; border-color:var(--pup-maroon); box-shadow:0 0 0 2px rgba(128,0,0,0.12); }
.copy-form-buttons { display:flex; gap:6px; }
.copy-add-form { margin-top:12px; padding:10px 12px; background:#fff; border:1px dashed #d1d5db; border-radius:8px; }
.copy-add-title { width:100%; font-size:0.8rem; color:var(--pup-maroon); }

/* ── Responsive ──────────────────────────────────── */
@media (max-width: 768px) {
    .books-page { padding: 0 0.5rem; }
    .page-header h1 { font-size: 1.4rem; }
    .data-table th, .data-table td { padding: 8px; font-size: 0.75rem; }
    .cover-thumb { width: 32px; height: 44px; }
    .filter-sort-bar { gap: 8px; padding: 12px; }
    .stats-row { grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); }
    .tab-pill { padding: 8px 14px; font-size: 0.82rem; }
}
</style>
{{-- hx-history="false": HTMX must not keep a localStorage copy of this page; Back reloads it from the server with the filters in the URL. --}}
<div class="books-page" hx-history="false">

    {{-- ── Header ──────────────────────────────────────── --}}
    <div class="page-header">
        <div>
            <h1>Books Management</h1>
            <p>Manage the library catalog — add, edit, archive, or condemn books.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <a href="{{ route('admin.books.create') }}" class="btn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
                Add New Book
            </a>
            <button type="button" onclick="openImportModal()" class="btn-primary" style="background:#5a0000; color:#FFC72C; border:1px solid #FFC72C;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                Import Books (CSV / Excel)
            </button>
            <details class="export-menu" id="exportMenu">
                <summary class="btn-primary" style="background:#fff; color:var(--pup-maroon); border:1px solid var(--pup-maroon);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
                    Export Catalog
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </summary>
                <div class="export-menu-list" role="menu">
                    <a role="menuitem" href="{{ route('admin.books.export', 'xlsx') }}"><strong>Excel</strong><span>.xlsx, every column</span></a>
                    <a role="menuitem" href="{{ route('admin.books.export', 'csv') }}"><strong>CSV</strong><span>.csv, every column</span></a>
                    <a role="menuitem" href="{{ route('admin.books.export', 'pdf') }}"><strong>PDF</strong><span>printable summary</span></a>
                </div>
            </details>
            <a href="/admin/archive-scanner" class="btn-primary" style="background:var(--pup-maroon); color:white;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 7h.01M11 7h.01M15 7h.01M7 11h10M7 15h7"/></svg>
                Batch Scan &amp; Archive
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    {{-- ── Stat Cards ───────────────────────────────────── --}}
    <div class="stats-row">
        <div class="stat-mini total">
            <div class="stat-mini-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
            </div>
            <div class="stat-mini-num">{{ $totalBooks }}</div>
            <div class="stat-mini-label">Total Books</div>
        </div>
        <div class="stat-mini available">
            <div class="stat-mini-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
            </div>
            <div class="stat-mini-num">{{ $availableCount }}</div>
            <div class="stat-mini-label">Available</div>
        </div>
        <div class="stat-mini borrowed">
            <div class="stat-mini-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div class="stat-mini-num">{{ $borrowedCount }}</div>
            <div class="stat-mini-label">Borrowed</div>
        </div>
        <div class="stat-mini condemned">
            <div class="stat-mini-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            </div>
            <div class="stat-mini-num">{{ $condemnedCount }}</div>
            <div class="stat-mini-label">Condemned</div>
        </div>
        <div class="stat-mini archived">
            <div class="stat-mini-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>
            </div>
            <div class="stat-mini-num">{{ $archivedCount }}</div>
            <div class="stat-mini-label">Archived</div>
        </div>
    </div>


    {{-- ── Tab Navigation ───────────────────────────────── --}}
    <div class="books-tabs-nav">
        <button type="button" class="tab-pill {{ $activeTab === 'catalog' ? 'active' : '' }}" id="tabCatalogBtn" onclick="switchBookTab('catalog')">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
            All Books
            <span class="pill-badge">{{ $totalBooks }}</span>
        </button>
        <button type="button" class="tab-pill {{ $activeTab === 'copies' ? 'active' : '' }}" id="tabCopiesBtn" onclick="switchBookTab('copies')">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
            Copies & Inventory
            <span class="pill-badge" style="background:#800000; color:#fff;">{{ $totalCopies }} copies</span>
        </button>
    </div>

    {{-- Which tab is open and each tab's current page travel with the other tab's
         requests, so the URL always describes the whole view. --}}
    <input type="hidden" id="booksTabInput" name="tab" value="{{ $activeTab }}">
    <input type="hidden" id="catalogPageInput" name="page" value="{{ $books->currentPage() > 1 ? $books->currentPage() : '' }}">
    <input type="hidden" id="copiesPageInput" name="{{ \App\Queries\AdminBookFilters::COPIES_PAGE }}" value="{{ $copiesBooks->currentPage() > 1 ? $copiesBooks->currentPage() : '' }}">

    {{-- ── TAB 1: ALL BOOKS CATALOG ─────────────────────── --}}
    <div id="tab-catalog-view" @if($activeTab !== 'catalog') style="display:none;" @endif>
        {{-- Filter Bar: filtered on the server; HTMX swaps only the results below --}}
        <form id="catalogFilterForm" class="filter-sort-bar" role="search" aria-label="Filter books"
              action="{{ route('admin.books') }}" method="GET"
              hx-get="{{ route('admin.books') }}" hx-target="#catalogResults" hx-select="#catalogResults"
              hx-swap="outerHTML show:none" hx-push-url="true" hx-sync="this:replace"
              hx-trigger="submit, change from:.catalog-filter, input changed delay:300ms from:#bookSearch"
              hx-include="#copiesFilterForm, #booksTabInput, #copiesPageInput" hx-indicator="#htmxProgressBar">
            <div class="filter-group" style="flex:2 1 220px;">
                <label class="filter-label" for="bookSearch">Search</label>
                <input type="search" id="bookSearch" name="search" class="filter-input" value="{{ $catalogFilters['search'] }}" autocomplete="off" placeholder="Title, author, ISBN, Accession No, call no…">
            </div>
            <div class="filter-group">
                <label class="filter-label" for="collectionFilter">Collection</label>
                <select id="collectionFilter" name="collection" class="filter-select catalog-filter">
                    <option value="">All Collections</option>
                    @foreach($collectionTypes ?? [] as $ct)
                        <option value="{{ $ct->name }}" @selected($catalogFilters['collection'] === $ct->name)>{{ $ct->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label" for="statusFilter">Status</label>
                <select id="statusFilter" name="status" class="filter-select catalog-filter">
                    <option value="">All Statuses</option>
                    @foreach(['available' => 'Available', 'borrowed' => 'Borrowed', 'archived' => 'Archived', 'condemned' => 'Condemned'] as $value => $label)
                        <option value="{{ $value }}" @selected($catalogFilters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label" for="researchTypeFilter">Research Type</label>
                <select id="researchTypeFilter" name="research_type" class="filter-select catalog-filter">
                    <option value="">All</option>
                    <option value="capstone" @selected($catalogFilters['research_type'] === 'capstone')>Capstone</option>
                    <option value="thesis" @selected($catalogFilters['research_type'] === 'thesis')>Thesis</option>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label" for="programFilter">Program / Course</label>
                <select id="programFilter" name="course_id" class="filter-select catalog-filter">
                    <option value="">All Programs</option>
                    @foreach($courses ?? [] as $course)
                        <option value="{{ $course->id }}" @selected($catalogFilters['course_id'] === (string) $course->id)>{{ $course->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label" for="sortSelect">Sort By</label>
                <select id="sortSelect" name="sort" class="filter-select catalog-filter">
                    @foreach(['title' => 'Title A–Z', 'author' => 'Author A–Z', 'year-desc' => 'Newest First', 'year-asc' => 'Oldest First'] as $value => $label)
                        <option value="{{ $value }}" @selected($catalogFilters['sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn-reset" onclick="resetBookFilters()">Reset</button>
        </form>

        {{-- Table Card --}}
        <div class="card">
            <div class="card-header">
                <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                    <h3 style="margin:0;">Books Catalog</h3>
                    <button type="button" id="btnPrintSelectedQr" class="btn-primary" style="display:none; background:#800000; color:#fff; padding:6px 14px; font-size:0.82rem; align-items:center; gap:6px; border:1px solid rgba(255,255,255,0.2);" onclick="printSelectedBookQrs()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                        Print Selected QR Codes (<span id="selectedBooksCount">0</span>)
                    </button>
                </div>
                <span class="card-badge" id="visibleCount">{{ $books->total() }} {{ Str::plural('book', $books->total()) }}</span>
            </div>
            {{-- Shown once every book on the page is ticked (see updateSelectionUi) --}}
            <div id="selectionBanner" class="selection-banner" role="status" aria-live="polite" hidden></div>
            @include('books._catalog-results')
        </div>
    </div>

    {{-- ── TAB 2: COPIES INVENTORY ──────────────────────── --}}
    <div id="tab-copies-view" @if($activeTab !== 'copies') style="display:none;" @endif>
        {{-- Copies Filter Bar: filtered on the server like the catalog --}}
        <form id="copiesFilterForm" class="filter-sort-bar" role="search" aria-label="Filter copies"
              action="{{ route('admin.books') }}" method="GET"
              hx-get="{{ route('admin.books') }}" hx-target="#copiesResults" hx-select="#copiesResults"
              hx-swap="outerHTML show:none" hx-push-url="true" hx-sync="this:replace"
              hx-trigger="submit, change from:.copies-filter, input changed delay:300ms from:#copiesSearch"
              hx-include="#catalogFilterForm, #booksTabInput, #catalogPageInput" hx-indicator="#htmxProgressBar">
            <div class="filter-group" style="flex:2 1 220px;">
                <label class="filter-label" for="copiesSearch">Search Copies</label>
                <input type="search" id="copiesSearch" name="copies_search" class="filter-input" value="{{ $copiesFilters['copies_search'] }}" autocomplete="off" placeholder="Title, author, ISBN, Accession No…">
            </div>
            <div class="filter-group">
                <label class="filter-label" for="copiesSortSelect">Sort by Copies</label>
                <select id="copiesSortSelect" name="copies_sort" class="filter-select copies-filter">
                    @foreach(['most-copies' => 'Most Copies First', 'least-copies' => 'Least Copies First', 'most-borrowed' => 'Most Borrowed Copies', 'title' => 'Title A–Z', 'author' => 'Author A–Z'] as $value => $label)
                        <option value="{{ $value }}" @selected($copiesFilters['copies_sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label" for="copiesAvailabilityFilter">Copy Availability</label>
                <select id="copiesAvailabilityFilter" name="availability" class="filter-select copies-filter">
                    <option value="">All Copy Levels</option>
                    @foreach(['available' => 'Available (> 0 copies)', 'low-stock' => 'Low Stock (≤ 1 copy)', 'out-of-stock' => 'Out of Stock (0 available)', 'multiple' => 'Multiple Copies (> 1)', 'single' => 'Single Copy (1 copy)'] as $value => $label)
                        <option value="{{ $value }}" @selected($copiesFilters['availability'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label" for="copiesCollectionFilter">Collection</label>
                <select id="copiesCollectionFilter" name="copies_collection" class="filter-select copies-filter">
                    <option value="">All Collections</option>
                    @foreach($collectionTypes ?? [] as $ct)
                        <option value="{{ $ct->name }}" @selected($copiesFilters['copies_collection'] === $ct->name)>{{ $ct->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn-reset" onclick="resetCopiesFilters()">Reset</button>
        </form>

        {{-- Copies Table Card --}}
        <div class="card">
            <div class="card-header">
                <div style="display:flex; align-items:center; gap:10px;">
                    <h3>Copies & Physical Inventory</h3>
                    <span class="card-badge" style="background:rgba(128,0,0,0.1); color:var(--pup-maroon); font-weight:700;">
                        {{ $totalCopies }} Total Copies across {{ $totalBooks }} Titles
                    </span>
                </div>
                <span class="card-badge" id="copiesVisibleCount">{{ $copiesBooks->total() }} {{ Str::plural('title', $copiesBooks->total()) }}</span>
            </div>
            @include('books._copies-results')
        </div>
    </div>

</div>

<script>
// ── Tab Switcher ───────────────────────────────────────
// The open tab is kept in the URL (?tab=copies) so refresh, bookmarks and Back return to it.
function switchBookTab(tab) {
    var isCopies    = tab === 'copies';
    var catalogView = document.getElementById('tab-catalog-view');
    var copiesView  = document.getElementById('tab-copies-view');
    var catalogBtn  = document.getElementById('tabCatalogBtn');
    var copiesBtn   = document.getElementById('tabCopiesBtn');
    var tabInput    = document.getElementById('booksTabInput');

    if (catalogView) catalogView.style.display = isCopies ? 'none' : 'block';
    if (copiesView)  copiesView.style.display  = isCopies ? 'block' : 'none';
    if (catalogBtn)  catalogBtn.classList.toggle('active', !isCopies);
    if (copiesBtn)   copiesBtn.classList.toggle('active', isCopies);
    if (tabInput)    tabInput.value = isCopies ? 'copies' : 'catalog';

    try {
        var url = new URL(window.location.href);
        if (isCopies) url.searchParams.set('tab', 'copies'); else url.searchParams.delete('tab');
        history.replaceState(history.state, '', url.toString());
    } catch (e) {}
}

// ── Batch Selection & QR Code Printing ──────────────────────────
// Ticked books are remembered by id while paging (id -> QR label fields), so a
// selection can span pages. Changing a filter clears it (see the htmx listeners).
var MATCHING_IDS_URL = @json(route('admin.books.matching-ids'));
var bookSelection = new Map();
var bookSelectionAllMatching = false;
var bookSelectionVersion = 0; // bumped on every filter change; stale "select all" replies are ignored

function selectableBookCheckboxes() {
    return Array.from(document.querySelectorAll('#booksTableBody .book-select-chk:not(:disabled)'));
}

function bookLabelFromCheckbox(chk) {
    return {
        id: chk.dataset.id || chk.value,
        title: chk.dataset.title || 'Untitled',
        author: chk.dataset.author || '',
        accession: chk.dataset.accession || '',
        isbn: chk.dataset.isbn || '',
        callno: chk.dataset.callno || ''
    };
}

function onBookCheckboxChange(chk) {
    if (chk.checked) {
        bookSelection.set(String(chk.value), bookLabelFromCheckbox(chk));
    } else {
        bookSelection.delete(String(chk.value));
        bookSelectionAllMatching = false;
    }
    updateSelectionUi();
}

// Master checkbox: ticks every selectable book on this page, or clears them if all are ticked.
function toggleSelectAllBooks(master) {
    var chks = selectableBookCheckboxes();
    var allTicked = chks.length > 0 && chks.every(function (c) { return bookSelection.has(String(c.value)); });
    chks.forEach(function (c) {
        if (allTicked) bookSelection.delete(String(c.value));
        else bookSelection.set(String(c.value), bookLabelFromCheckbox(c));
    });
    if (allTicked) bookSelectionAllMatching = false;
    updateSelectionUi();
}

function selectAllMatchingBooks(btn) {
    var form = document.getElementById('catalogFilterForm');
    if (!form) return;
    var params = new URLSearchParams(new FormData(form));
    var version = bookSelectionVersion;
    if (btn) { btn.disabled = true; btn.textContent = 'Selecting…'; }

    fetch(MATCHING_IDS_URL + '?' + params.toString(), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
    })
    .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
    })
    .then(function (data) {
        if (version !== bookSelectionVersion) return; // filters changed meanwhile
        bookSelection = new Map();
        (data.books || []).forEach(function (b) { bookSelection.set(String(b.id), b); });
        bookSelectionAllMatching = true;
        updateSelectionUi();
    })
    .catch(function (err) {
        console.warn('Select all matching books failed:', err);
        if (typeof showToast === 'function') showToast('Could not select all matching books. Please try again.', 'error');
        updateSelectionUi();
    });
}

function clearBookSelection() {
    bookSelection = new Map();
    bookSelectionAllMatching = false;
    updateSelectionUi();
}

// Syncs checkboxes, the master checkbox, the print button and the banner with
// bookSelection. Runs after every table swap, so ticks survive paging.
function updateSelectionUi() {
    var chks = selectableBookCheckboxes();
    var onPage = 0;
    chks.forEach(function (c) {
        c.checked = bookSelection.has(String(c.value));
        if (c.checked) onPage++;
    });

    var master = document.getElementById('selectAllBooks');
    if (master) {
        master.disabled      = chks.length === 0;
        master.checked       = chks.length > 0 && onPage === chks.length;
        master.indeterminate = onPage > 0 && onPage < chks.length;
    }

    var total   = bookSelection.size;
    var countEl = document.getElementById('selectedBooksCount');
    var btn     = document.getElementById('btnPrintSelectedQr');
    if (countEl) countEl.textContent = total;
    if (btn) btn.style.display = total > 0 ? 'inline-flex' : 'none';

    var banner  = document.getElementById('selectionBanner');
    var results = document.getElementById('catalogResults');
    if (!banner || !results) return;
    var selectableTotal = parseInt(results.dataset.selectableTotal || '0', 10);
    var noun = results.dataset.filtered === '1' ? 'matching books' : 'books in the catalog';

    if (bookSelectionAllMatching && total > 0) {
        banner.innerHTML = 'All <strong>' + total + '</strong> ' + noun + ' are selected. '
            + '<button type="button" class="link-btn" onclick="clearBookSelection()">Clear selection</button>';
        banner.hidden = false;
    } else if (chks.length > 0 && onPage === chks.length && selectableTotal > total) {
        banner.innerHTML = 'All <strong>' + onPage + '</strong> books on this page are selected'
            + (total > onPage ? ' (' + total + ' in total)' : '') + '. '
            + '<button type="button" class="link-btn" onclick="selectAllMatchingBooks(this)">Select all ' + selectableTotal + ' ' + noun + '</button>';
        banner.hidden = false;
    } else {
        banner.hidden = true;
        banner.innerHTML = '';
    }
}

function printSelectedBookQrs() {
    var items = Array.from(bookSelection.values());
    if (items.length === 0) {
        alert('Please select at least one available book to print QR codes (condemned books cannot be selected).');
        return;
    }
    // One label per physical copy: each copy has its own QR, accession and call number.
    fetch(COPY_LABELS_URL + '?book_ids=' + encodeURIComponent(items.map(function (b) { return b.id; }).join(',')), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
    })
    .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
    })
    .then(function (data) {
        var labels = data.labels || [];
        if (labels.length === 0) { alert('None of the selected books have printable copies.'); return; }
        if (labels.length > 100 && !confirm('Print ' + labels.length + ' QR code labels (one per copy)?')) return;
        openQrPrintWindow(labels);
    })
    .catch(function (err) {
        console.warn('Loading copy labels failed:', err);
        alert('Could not load the copies for printing. Please try again.');
    });
}

// Label for one physical copy (Copies & Inventory tab)
function printCopyQr(btn) {
    var d = btn.dataset;
    openQrPrintWindow([{
        id: d.bookId, copy_id: d.copyId, title: d.title || 'Untitled', author: d.author || '',
        accession: d.accession || '', callno: d.callno || '', copy: d.copy || ''
    }]);
}

function printSingleBookQr(id, title, author, accession, callno) {
    openQrPrintWindow([{
        id: id,
        title: title || 'Untitled',
        author: author || '',
        accession: accession || '',
        callno: callno || ''
    }]);
}

var COPY_LABELS_URL = @json(route('admin.books.copy-labels'));
var BOOK_QR_URL = @json(route('admin.qrcode.book', ['book' => '__ID__']));
var COPY_QR_URL = @json(route('admin.qrcode.copy', ['copy' => '__ID__']));
function qrImageUrl(item) {
    return item.copy_id
        ? COPY_QR_URL.replace('__ID__', encodeURIComponent(item.copy_id))
        : BOOK_QR_URL.replace('__ID__', encodeURIComponent(item.id));
}

function openQrPrintWindow(items) {
    const printWin = window.open('', '_blank', 'width=900,height=700');
    if (!printWin) {
        alert('Please allow popups to print QR code labels.');
        return;
    }
    printWin.document.open();
    printWin.document.write(generateQrPrintHtml(items));
    printWin.document.close();
}

function generateQrPrintHtml(items) {
    let cardsHtml = items.map(item => `
        <div class="qr-sticker">
            <div class="qr-sticker-header">
                <div class="qr-brand">PUPSJ LIBRIS NEXUS</div>
                <div class="qr-sub">Polytechnic University of the Philippines — San Juan</div>
            </div>
            <div class="qr-body">
                <div class="qr-code-box">
                    <img src="${qrImageUrl(item)}" alt="QR Code" class="qr-img">
                </div>
                <div class="qr-meta">
                    <div class="qr-title">${escapeHtml(item.title)}${item.copy ? ' <span style="font-weight:600;color:#800000;">(' + escapeHtml(item.copy) + ')</span>' : ''}</div>
                    ${item.author ? `<div class="qr-author">By: ${escapeHtml(item.author)}</div>` : ''}
                    <div class="qr-pill-wrap">
                        ${item.accession ? `<span class="qr-pill">ACC: <strong>${escapeHtml(item.accession)}</strong></span>` : ''}
                        ${item.callno ? `<span class="qr-pill">CALL: <strong>${escapeHtml(item.callno)}</strong></span>` : ''}
                    </div>
                </div>
            </div>
            <div class="qr-sticker-footer">Scan at Kiosk for instant borrow / return</div>
        </div>
    `).join('');

    return `<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Print QR Code Labels</title>
<style>
@page { size: 58mm 40mm; margin: 0; }
body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; margin: 0 auto; padding: 16px; background: #f8fafc; color: #111; }
.qr-grid { display: block; width: 58mm; margin: 0 auto; }
.qr-sticker { width: 58mm; height: 40mm; max-height: 40mm; border: 1.5px solid #800000; border-radius: 6px; padding: 1.5mm 2mm; margin: 0 auto 8px; background: #fff; display: flex; flex-direction: column; justify-content: space-between; box-sizing: border-box; box-shadow: 0 1px 4px rgba(0,0,0,0.06); overflow: hidden; }
.qr-sticker-header { border-bottom: 1px solid #fee2e2; padding-bottom: 1px; margin-bottom: 2px; text-align: center; }
.qr-brand { font-size: 7pt; font-weight: 800; color: #800000; letter-spacing: 0.3px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.qr-sub { font-size: 5pt; color: #6b7280; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.qr-body { display: flex; flex-direction: row; align-items: center; justify-content: flex-start; gap: 2mm; width: 100%; box-sizing: border-box; }
.qr-code-box { width: 22mm; height: 22mm; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
.qr-img { width: 22mm; height: 22mm; display: block; object-fit: contain; }
.qr-meta { flex: 1; min-width: 0; text-align: left; }
.qr-title { font-size: 7pt; font-weight: 700; color: #111; line-height: 1.2; margin-bottom: 2px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; word-break: break-word; }
.qr-author { font-size: 6pt; color: #4b5563; margin-bottom: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.qr-pill-wrap { display: flex; flex-direction: column; align-items: flex-start; gap: 1px; }
.qr-pill { font-size: 5.5pt; font-family: monospace; background: #fef2f2; color: #800000; padding: 0.5px 3px; border-radius: 2px; border: 1px solid #fecaca; display: inline-block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.qr-sticker-footer { margin-top: 1px; padding-top: 1px; border-top: 1px dashed #e5e7eb; font-size: 5pt; color: #9ca3af; text-align: center; font-style: italic; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media print {
    html, body { width: 58mm; ${items.length === 1 ? 'height: 40mm; overflow: hidden;' : ''} margin: 0; padding: 0; background: #fff; }
    .no-print { display: none !important; }
    .qr-grid { width: 58mm; margin: 0; padding: 0; }
    .qr-sticker { width: 58mm; height: 40mm; max-height: 40mm; margin: 0; padding: 1.5mm 2mm; box-shadow: none; border: none; border-radius: 0; page-break-inside: avoid; page-break-after: always; overflow: hidden; box-sizing: border-box; }
    .qr-sticker:last-child { page-break-after: auto; }
}
@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
</style>
</head>
<body>
<div class="no-print" style="margin-bottom:14px; padding:12px 18px; background:#fff; border:1.5px solid #e2e8f0; border-radius:10px; display:flex; justify-content:space-between; align-items:center; box-shadow:0 2px 8px rgba(0,0,0,0.05); flex-wrap:wrap; gap:10px;">
    <div>
        <strong style="color:#800000; font-size:0.95rem;">Print Preview (${items.length} label${items.length === 1 ? '' : 's'})</strong>
        <p style="margin:2px 0 0; font-size:0.78rem; color:#64748b;">ESC/POS thermal printer integration (cuts cleanly at 40mm).</p>
    </div>
    <div style="display:flex; align-items:center; gap:8px;">
        <button id="btnPrintNow" onclick="sendEscposPrintJob(this)" style="background:linear-gradient(135deg,#800000,#5a0000); color:#fff; border:none; padding:9px 22px; border-radius:8px; font-weight:700; cursor:pointer; font-size:0.88rem; display:inline-flex; align-items:center; gap:7px; box-shadow:0 2px 8px rgba(128,0,0,0.25); transition:all 0.18s;">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            <span>Print Labels Now</span>
        </button>
        <button type="button" onclick="window.print()" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; padding:9px 14px; border-radius:8px; font-weight:600; cursor:pointer; font-size:0.82rem;" title="Fallback: Native Browser Print">Browser Print</button>
    </div>
</div>
<div id="printToast" style="display:none; margin-bottom:14px; padding:11px 16px; border-radius:8px; font-size:0.86rem; font-weight:600;"></div>
<div class="qr-grid">
${cardsHtml}
</div>
<` + `script>
const bookIds = ${JSON.stringify(items.filter(i => !i.copy_id).map(i => i.id))};
const copyIds = ${JSON.stringify(items.filter(i => i.copy_id).map(i => i.copy_id))};
const printUrl = '{{ route("admin.books.print-qr") }}';
const csrfToken = '{{ csrf_token() }}';

function showToast(msg, type) {
    const toast = document.getElementById('printToast');
    if (!toast) return;
    toast.style.display = 'block';
    if (type === 'success') {
        toast.style.background = '#dcfce7';
        toast.style.color = '#15803d';
        toast.style.border = '1px solid #86efac';
        toast.innerHTML = '✓ ' + msg;
    } else {
        toast.style.background = '#fee2e2';
        toast.style.color = '#991b1b';
        toast.style.border = '1px solid #fca5a5';
        toast.innerHTML = '⚠ ' + msg;
    }
}

async function sendEscposPrintJob(btn) {
    if (!btn) btn = document.getElementById('btnPrintNow');
    const labelSpan = btn.querySelector('span') || btn;
    btn.disabled = true;
    btn.style.opacity = '0.85';
    labelSpan.innerHTML = '<svg style="animation:spin 1s linear infinite;width:14px;height:14px;display:inline-block;vertical-align:middle;margin-right:6px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10" stroke-opacity="0.25"></circle><path d="M12 2a10 10 0 0 1 10 10" stroke-linecap="round"></path></svg> Sending to Printer...';

    try {
        // Copy labels and (for titles without copy records) title labels go as separate jobs.
        const jobs = [];
        if (copyIds.length) jobs.push({ copy_ids: copyIds });
        if (bookIds.length) jobs.push({ book_ids: bookIds });
        const messages = [];
        for (const job of jobs) {
            const response = await fetch(printUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(job)
            });

            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Printer command failed');
            }
            messages.push(data.message || 'Successfully sent to thermal printer.');
        }

        btn.style.background = '#16a34a';
        btn.style.opacity = '1';
        labelSpan.textContent = '✓ Print Job Sent!';
        showToast(messages.join(' '), 'success');
    } catch (err) {
        btn.disabled = false;
        btn.style.background = '#dc2626';
        btn.style.opacity = '1';
        labelSpan.textContent = 'Print Failed — Retry';
        showToast(err.message, 'error');
    }
}
<` + `/script>
</body>
</html>`;
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// ── Server-side filters (HTMX) ─────────────────────────
// Each filter form swaps only its results card (#catalogResults / #copiesResults)
// and pushes the filters into the URL. See App\Queries\AdminBookFilters.

// Brings the top of a results card into view after a page change, instantly and
// only when it has scrolled above the window (sort and filter changes never scroll).
function bringResultsIntoView(results) {
    var card = results && results.closest('.card');
    if (!card) return;
    var top = card.getBoundingClientRect().top;
    if (top < 0) window.scrollTo({ top: window.scrollY + top - 80, behavior: 'instant' });
}

function syncResultsChrome(results) {
    if (!results) return;
    var total = parseInt(results.dataset.total || '0', 10);
    var page  = parseInt(results.dataset.page || '1', 10);
    if (results.id === 'catalogResults') {
        var badge = document.getElementById('visibleCount');
        if (badge) badge.textContent = total + (total === 1 ? ' book' : ' books');
        var pageInput = document.getElementById('catalogPageInput');
        if (pageInput) pageInput.value = page > 1 ? page : '';
        updateSelectionUi();
    } else if (results.id === 'copiesResults') {
        var cbadge = document.getElementById('copiesVisibleCount');
        if (cbadge) cbadge.textContent = total + (total === 1 ? ' title' : ' titles');
        var cpageInput = document.getElementById('copiesPageInput');
        if (cpageInput) cpageInput.value = page > 1 ? page : '';
    }
}

// The layout calls these after every HTMX swap; keep them cheap and safe on other pages.
window.initBooksPage  = function () { updateSelectionUi(); };
window.initCopiesPage = function () {};

if (!window.__booksPageHtmxListeners) {
    window.__booksPageHtmxListeners = true;

    // Keep the URL readable: leave out empty filters and default values, so the
    // address bar (and a bookmark) only carries what is actually set.
    var BOOKS_FILTER_DEFAULTS = { sort: 'title', copies_sort: 'most-copies', tab: 'catalog' };
    document.addEventListener('htmx:configRequest', function (evt) {
        var elt = evt.detail && evt.detail.elt;
        if (!elt || (elt.id !== 'catalogFilterForm' && elt.id !== 'copiesFilterForm')) return;
        var params = evt.detail.parameters;
        Object.keys(params).forEach(function (key) {
            if (params[key] === '' || BOOKS_FILTER_DEFAULTS[key] === params[key]) delete params[key];
        });
    });

    // A changed filter starts a new selection: the old one may include books no longer shown.
    document.addEventListener('htmx:beforeRequest', function (evt) {
        var elt = evt.detail && evt.detail.elt;
        if (elt && elt.id === 'catalogFilterForm' && typeof clearBookSelection === 'function') {
            bookSelectionVersion++;
            clearBookSelection();
        }
    });

    // Remember which table a pagination link was clicked in (HTMX reports a boosted
    // link's request as coming from a container, not the link itself).
    var pagedResultsId = null;
    document.addEventListener('click', function (evt) {
        var link = evt.target.closest && evt.target.closest('.results-pagination a');
        var results = link && link.closest('#catalogResults, #copiesResults');
        if (results) pagedResultsId = results.id;
    }, true);

    document.addEventListener('htmx:afterSwap', function (evt) {
        var target = evt.detail && evt.detail.target;
        if (!target || (target.id !== 'catalogResults' && target.id !== 'copiesResults')) return;
        var results = document.getElementById(target.id); // the freshly swapped-in card
        syncResultsChrome(results);
        if (pagedResultsId === target.id) {
            pagedResultsId = null;
            bringResultsIntoView(results);
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { updateSelectionUi(); });
} else {
    updateSelectionUi();
}

function resetFilterForm(formId) {
    var form = document.getElementById(formId);
    if (!form) return;
    form.querySelectorAll('input[type="search"], input[type="text"]').forEach(function (i) { i.value = ''; });
    form.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
    if (form.requestSubmit) form.requestSubmit(); else htmx.trigger(form, 'submit');
}

function resetBookFilters()   { resetFilterForm('catalogFilterForm'); }
function resetCopiesFilters() { resetFilterForm('copiesFilterForm'); }

// Copies tab: open/close a title's folder of copies, and a copy's edit form.
function toggleCopyFolder(btn) {
    var row = document.getElementById(btn.getAttribute('aria-controls'));
    if (!row) return;
    var open = btn.getAttribute('aria-expanded') !== 'true';
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    row.hidden = !open;
    var titleRow = btn.closest('tr');
    if (titleRow) titleRow.classList.toggle('is-open', open);
}
function toggleCopyEdit(copyId) {
    var row = document.getElementById('copy-edit-' + copyId);
    if (!row) return;
    row.hidden = !row.hidden;
    if (!row.hidden) { var first = row.querySelector('input:not([type=hidden])'); if (first) first.focus(); }
}

function openCondemnModal(bookId, bookTitle, actionUrl) {
    document.getElementById('condemnForm').action = actionUrl;
    document.getElementById('condemn-book-title').textContent = bookTitle;
    document.querySelectorAll('input[name="reason"]').forEach(function(r) {
        r.checked = false;
        if (r.id === 'cm_others') r.value = 'others';
    });
    document.querySelectorAll('.cm-reason-label').forEach(function(l) {
        l.classList.remove('cm-reason-selected');
    });
    const othersText = document.getElementById('cm_others_text');
    if (othersText) { othersText.value = ''; othersText.style.display = 'none'; }
    const fileInput = document.querySelector('#condemnForm input[type="file"]');
    if (fileInput) fileInput.value = '';

    const modal = document.getElementById('condemnModal');
    modal.showModal();
    modal.addEventListener('click', function onBd(e) {
        if (e.target === modal) { modal.close(); modal.removeEventListener('click', onBd); }
    });
}

function closeCondemnModal() {
    document.getElementById('condemnModal').close();
}

function onCondemnReasonChange() {
    var checkedRadio = document.querySelector('input[name="reason"]:checked');
    var val = checkedRadio ? checkedRadio.id.replace('cm_', '') : '';
    document.querySelectorAll('.cm-reason-label').forEach(function(l) {
        l.classList.remove('cm-reason-selected');
    });
    if (val) {
        var lbl = document.getElementById('cm_label_' + val);
        if (lbl) lbl.classList.add('cm-reason-selected');
    }
    var othersText = document.getElementById('cm_others_text');
    if (othersText) othersText.style.display = (val === 'others') ? 'block' : 'none';
}

function prepareCondemnModalReason() {
    var checkedRadio = document.querySelector('input[name="reason"]:checked');
    if (!checkedRadio) { alert('Please select a condemnation reason.'); return false; }
    if (checkedRadio.value === 'others' || checkedRadio.id === 'cm_others') {
        var txt = document.getElementById('cm_others_text')?.value.trim();
        checkedRadio.value = txt ? 'Others: ' + txt : 'Others';
    }
    return true;
}

</script>

{{-- Condemn Modal --}}
<style>
.cm-reason-label {
    display:flex;align-items:center;gap:14px;
    padding:14px 18px;border:2px solid #e5e7eb;border-radius:12px;
    cursor:pointer;margin-bottom:10px;transition:border-color 0.15s,background 0.15s;background:#fafafa;
}
.cm-reason-label:hover { border-color:#800000; background:rgba(128,0,0,0.04); }
.cm-reason-label.cm-reason-selected { border-color:#800000; background:rgba(128,0,0,0.06); }
#condemnModal::backdrop { background:rgba(0,0,0,0.6); }
#condemnModal { animation: condemnSlideIn 0.24s cubic-bezier(0.34,1.45,0.64,1); }
</style>
<dialog id="condemnModal" aria-labelledby="condemn-modal-heading"
        style="border:none;border-radius:18px;width:calc(100% - 40px);max-width:560px;padding:0;box-shadow:0 24px 64px rgba(0,0,0,0.35);overflow:hidden;margin:auto;">
    <div class="condemn-card"
         style="background:#fff;border-radius:18px;overflow:hidden;">
        {{-- Header --}}
        <div style="background:linear-gradient(135deg,#800000,#5a0000);padding:22px 28px;display:flex;align-items:center;justify-content:space-between;border-bottom:3px solid #FFC72C;">
            <div style="display:flex;align-items:center;gap:14px;">
                <div style="width:48px;height:48px;background:rgba(255,255,255,0.15);border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#FFC72C" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                </div>
                <div>
                    <h3 id="condemn-modal-heading" style="margin:0;color:#fff;font-size:1.1rem;font-weight:700;">Condemn Book</h3>
                    <p id="condemn-book-title" style="margin:3px 0 0;color:rgba(255,255,255,0.75);font-size:0.85rem;max-width:380px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></p>
                </div>
            </div>
            <button onclick="closeCondemnModal()" aria-label="Close" style="background:rgba(255,255,255,0.15);border:none;color:#fff;border-radius:8px;width:34px;height:34px;cursor:pointer;font-size:1.2rem;display:flex;align-items:center;justify-content:center;flex-shrink:0;">×</button>
        </div>
        {{-- Body --}}
        <form id="condemnForm" method="POST" action="" enctype="multipart/form-data" onsubmit="return prepareCondemnModalReason()">
            @csrf
            <div style="padding:26px 28px 18px;">
                <p style="font-size:0.8rem;font-weight:700;color:#6b7280;margin:0 0 16px;text-transform:uppercase;letter-spacing:0.6px;">Select condemnation reason</p>
                @foreach(['damaged'=>'Damaged beyond repair','lost'=>'Lost','obsolete'=>'Obsolete','others'=>'Others'] as $val=>$label)
                <label id="cm_label_{{ $val }}" class="cm-reason-label" for="cm_{{ $val }}">
                    <input type="radio" name="reason" id="cm_{{ $val }}" value="{{ $val }}"
                           style="width:20px;height:20px;accent-color:#800000;cursor:pointer;flex-shrink:0;"
                           onchange="onCondemnReasonChange()">
                    <span style="font-size:0.95rem;font-weight:600;color:#1f2937;">{{ $label }}</span>
                </label>
                @endforeach
                <input type="text" id="cm_others_text" placeholder="Describe the reason…" aria-label="Other reason description"
                       style="display:none;width:100%;margin-top:4px;margin-bottom:4px;padding:11px 14px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.9rem;font-family:inherit;box-sizing:border-box;"
                       onfocus="this.style.borderColor='#800000'" onblur="this.style.borderColor='#d1d5db'">
                <div style="margin-top:18px;padding-top:18px;border-top:1px solid #f0f0f0;">
                    <label for="condemn-proof-image" style="display:block;font-size:0.8rem;font-weight:600;color:#6b7280;margin-bottom:7px;">Proof Image <span style="font-weight:400;">(optional)</span></label>
                    <input type="file" id="condemn-proof-image" name="proof_image" accept="image/*" style="font-size:0.85rem;width:100%;">
                </div>
            </div>
            <div style="padding:14px 28px 24px;display:flex;gap:10px;justify-content:flex-end;border-top:1px solid #f0f0f0;">
                <button type="button" onclick="closeCondemnModal()" style="background:#f3f4f6;color:#374151;border:none;padding:11px 24px;border-radius:10px;font-weight:600;font-size:0.9rem;cursor:pointer;font-family:inherit;">Cancel</button>
                <button type="submit" style="background:linear-gradient(135deg,#800000,#5a0000);color:#fff;border:none;padding:11px 28px;border-radius:10px;font-weight:700;font-size:0.9rem;cursor:pointer;font-family:inherit;display:flex;align-items:center;gap:7px;box-shadow:0 4px 14px rgba(128,0,0,0.3);">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                    Confirm Condemn
                </button>
            </div>
        </form>
    </div>
</dialog>

{{-- ══════════════════════════════════════════════════════════════════ --}}
{{-- IMPORT BOOKS MODAL (CSV & EXCEL .XLSX) --}}
{{-- ══════════════════════════════════════════════════════════════════ --}}
<dialog id="importBooksModal" style="border:none;border-radius:18px;width:calc(100% - 40px);max-width:720px;padding:0;box-shadow:0 24px 64px rgba(0,0,0,0.35);overflow:hidden;margin:auto;">
    <div style="background:#fff;border-radius:18px;overflow:hidden;">
        {{-- Header --}}
        <div style="background:linear-gradient(135deg,#800000,#5a0000);padding:22px 28px;display:flex;align-items:center;justify-content:space-between;border-bottom:3px solid #FFC72C;">
            <div style="display:flex;align-items:center;gap:14px;">
                <div style="width:48px;height:48px;background:rgba(255,255,255,0.15);border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#FFC72C" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                </div>
                <div>
                    <h3 style="margin:0;color:#fff;font-size:1.15rem;font-weight:700;">Import Books Catalog</h3>
                    <p style="margin:3px 0 0;color:rgba(255,255,255,0.8);font-size:0.85rem;">Upload CSV or Excel (.xlsx) file to batch add library books.</p>
                </div>
            </div>
            <button onclick="closeImportModal()" aria-label="Close" style="background:rgba(255,255,255,0.15);border:none;color:#fff;border-radius:8px;width:34px;height:34px;cursor:pointer;font-size:1.2rem;display:flex;align-items:center;justify-content:center;flex-shrink:0;">×</button>
        </div>

        {{-- Step 1: File Upload Section --}}
        <div style="padding:24px 28px;">
            <div id="importUploadSection">
                <div style="background:#f8fafc; border:2px dashed #94a3b8; border-radius:14px; padding:28px 20px; text-align:center; cursor:pointer;" onclick="document.getElementById('importFileInput').click()">
                    <input type="file" id="importFileInput" accept=".csv,.xlsx,.txt" style="display:none;" onchange="handleImportFileSelected(event)">
                    <div style="width:50px; height:50px; background:rgba(128,0,0,0.1); color:#800000; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 12px;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
                    </div>
                    <h4 style="margin:0 0 6px; font-size:1.05rem; color:#0f172a; font-weight:800;">Click or drag file to upload</h4>
                    <p style="margin:0 0 12px; font-size:0.88rem; color:#334155; font-weight:600;">Supports <strong style="color:#0f172a;">CSV (.csv)</strong> and <strong style="color:#0f172a;">Excel (.xlsx)</strong></p>
                    <span id="selectedFileName" style="display:inline-block; font-size:0.85rem; font-weight:700; color:#0f172a; background:#e2e8f0; border:1.5px solid #94a3b8; padding:6px 16px; border-radius:20px; display:none; box-shadow:0 1px 3px rgba(0,0,0,0.08);"></span>
                </div>

                {{-- Template Download Links --}}
                <div style="display:flex; justify-content:space-between; align-items:center; margin-top:16px; padding:12px 16px; background:#f1f5f9; border-radius:10px; font-size:0.84rem; border:1px solid #cbd5e1;">
                    <span style="color:#0f172a; font-weight:700;">Need a starter template?</span>
                    <div style="display:flex; gap:8px;">
                        <a href="data:text/csv;charset=utf-8,title%2Cauthor%2Cisbn%2Caccession_number%2Ccollection%2Cshelf_location%2Cpublisher%2Cpublication_year%2Ccopies%2Csubject%0AIntroduction%20to%20Algorithms%2CThomas%20Cormen%2C9780262033848%2CACC-8001%2CLibrary%20of%20Congress%2CLevel%202%20Shelf%20B%2CMIT%20Press%2C2022%2C1%2CComputer%20Science%0AClean%20Code%2CRobert%20Martin%2C9780132350884%2CACC-8002%2CSpecial%20Collections%2CLevel%201%20Shelf%20A%2CPrentice%20Hall%2C2008%2C1%2CSoftware%20Engineering" download="books_import_template.csv" style="color:#800000; text-decoration:underline; font-weight:800;">Download CSV Template</a>
                    </div>
                </div>

                <div id="importErrorAlert" style="display:none; margin-top:16px; padding:16px 20px; border-radius:10px; background:#fff1f2; border:1.5px solid #fecdd3; border-left:5px solid #dc2626; color:#0f172a; font-size:0.88rem; max-height:220px; overflow-y:auto; box-shadow:0 2px 8px rgba(0,0,0,0.06);">
                    <strong style="display:block; margin-bottom:8px; font-size:0.95rem; color:#991b1b; font-weight:800;">Validation Errors Found (File Rejected):</strong>
                    <ul id="importErrorList" style="margin:0; padding-left:20px; color:#111827;"></ul>
                </div>
            </div>

            {{-- Step 2: Preview & Validation Table --}}
            <div id="importPreviewSection" style="display:none;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                    <div>
                        <span style="background:#bbf7d0; color:#14532d; font-weight:800; padding:5px 14px; border-radius:20px; font-size:0.82rem; border:1px solid #86efac;">✓ File Validated Successfully</span>
                    </div>
                    <div style="font-size:0.88rem; color:#0f172a; font-weight:700;">
                        <strong><span id="previewUniqueTitles">0</span></strong> titles<span id="previewCopiesNote"></span>
                    </div>
                </div>

                <div class="import-options">
                    <div>
                        <label for="importDuplicateMode">If a book is already in the catalog (same ISBN or title)</label>
                        <select id="importDuplicateMode" onchange="refreshDuplicateBadges()">
                            <option value="add_copies" selected>Add as new copies (raise the copy count)</option>
                            <option value="skip">Skip it (leave the existing book unchanged)</option>
                            <option value="update">Overwrite / update the existing record</option>
                        </select>
                        <small id="importDuplicateHint"></small>
                    </div>
                    <div>
                        <label for="importDefaultCopies">Default copies for new books</label>
                        <input type="number" id="importDefaultCopies" min="1" max="500" step="1" inputmode="numeric" placeholder="Auto">
                        <small>Used when a row has no copies value. Auto gives 3 for Research and Innovation and 1 for other collections. Research works never get fewer than 3.</small>
                    </div>
                </div>

                <div style="max-height:260px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:10px; margin-bottom:16px;">
                    <table style="width:100%; border-collapse:collapse; font-size:0.85rem;">
                        <thead style="background:#800000; position:sticky; top:0; z-index:2;">
                            <tr>
                                <th style="padding:10px 14px; text-align:left; color:#ffffff; font-weight:600; font-size:0.8rem;">Title</th>
                                <th style="padding:10px 14px; text-align:left; color:#ffffff; font-weight:600; font-size:0.8rem;">Author</th>
                                <th style="padding:10px 14px; text-align:left; color:#ffffff; font-weight:600; font-size:0.8rem;">Accession / Barcode</th>
                                <th style="padding:10px 14px; text-align:left; color:#ffffff; font-weight:600; font-size:0.8rem;">Collection</th>
                                <th style="padding:10px 14px; text-align:right; color:#ffffff; font-weight:600; font-size:0.8rem;">Copies</th>
                            </tr>
                        </thead>
                        <tbody id="importPreviewTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Footer Actions --}}
        <div style="padding:14px 28px 24px;display:flex;gap:10px;justify-content:flex-end;border-top:1px solid #f0f0f0;">
            <button type="button" onclick="closeImportModal()" style="background:#f3f4f6;color:#374151;border:none;padding:11px 24px;border-radius:10px;font-weight:600;font-size:0.9rem;cursor:pointer;">Cancel</button>
            <button type="button" id="btnPreviewImport" onclick="uploadAndPreview()" style="background:#800000;color:#FFC72C;border:none;padding:11px 28px;border-radius:10px;font-weight:700;font-size:0.9rem;cursor:pointer;display:inline-flex;align-items:center;gap:7px;">
                <span>Verify &amp; Preview</span>
            </button>
            <button type="button" id="btnProcessImport" onclick="confirmImportExecution()" style="display:none;background:linear-gradient(135deg,#800000,#5a0000);color:#fff;border:none;padding:11px 28px;border-radius:10px;font-weight:700;font-size:0.9rem;cursor:pointer;align-items:center;gap:7px;">
                <span>Confirm &amp; Import Books</span>
            </button>
        </div>
    </div>
</dialog>

<script>
var parsedGroupedBooks = window.parsedGroupedBooks || [];
var importExistingCount = 0;

// What each "already in the catalog" choice does, shown under the dropdown and as row badges.
// (var, not const: HTMX re-runs this script when Back restores the page.)
var DUPLICATE_MODE_TEXT = {
    add_copies: { badge: 'Existing: +copies', hint: "The row's copies are added to the existing book's count (1 if the row has no count)." },
    skip:       { badge: 'Existing: skipped', hint: 'Rows that match an existing book are ignored. Only new titles are imported.' },
    update:     { badge: 'Existing: update',  hint: "The existing record takes the file's details. Blank cells keep the old value. A copies value is the total owned: copies on loan are subtracted." },
};

function refreshDuplicateBadges() {
    const mode = document.getElementById('importDuplicateMode').value;
    const text = DUPLICATE_MODE_TEXT[mode];
    const hint = document.getElementById('importDuplicateHint');
    hint.textContent = (importExistingCount
        ? `${importExistingCount} title(s) in this file are already in the catalog. `
        : 'No title in this file is in the catalog yet. ') + text.hint;
    document.querySelectorAll('#importPreviewTbody .dup-badge').forEach(b => { b.textContent = text.badge; });
}

// Close the Export menu when clicking elsewhere or pressing Escape.
document.addEventListener('click', (e) => {
    const menu = document.getElementById('exportMenu');
    if (menu && menu.open && !menu.contains(e.target)) menu.open = false;
});
document.addEventListener('keydown', (e) => {
    const menu = document.getElementById('exportMenu');
    if (e.key === 'Escape' && menu && menu.open) menu.open = false;
});

function openImportModal() {
    const m = document.getElementById('importBooksModal');
    if (m) {
        resetImportState();
        m.showModal();
    }
}

function closeImportModal() {
    const m = document.getElementById('importBooksModal');
    if (m) m.close();
}

function resetImportState() {
    parsedGroupedBooks = [];
    importExistingCount = 0;
    document.getElementById('importDuplicateMode').value = 'add_copies';
    document.getElementById('importDefaultCopies').value = '';
    document.getElementById('importFileInput').value = '';
    document.getElementById('selectedFileName').style.display = 'none';
    document.getElementById('importErrorAlert').style.display = 'none';
    document.getElementById('importPreviewSection').style.display = 'none';
    document.getElementById('importUploadSection').style.display = 'block';
    document.getElementById('btnPreviewImport').style.display = 'inline-flex';
    document.getElementById('btnProcessImport').style.display = 'none';
}

function handleImportFileSelected(e) {
    const file = e.target.files[0];
    if (file) {
        const span = document.getElementById('selectedFileName');
        span.textContent = `Selected: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
        span.style.display = 'inline-block';
        document.getElementById('importErrorAlert').style.display = 'none';
    }
}

async function uploadAndPreview() {
    const fileInput = document.getElementById('importFileInput');
    if (!fileInput.files || fileInput.files.length === 0) {
        alert('Please choose a CSV or Excel file to import.');
        return;
    }

    const file = fileInput.files[0];
    const formData = new FormData();
    formData.append('file', file);
    formData.append('_token', '{{ csrf_token() }}');

    const btn = document.getElementById('btnPreviewImport');
    btn.disabled = true;
    btn.textContent = 'Analyzing file...';

    try {
        const res = await fetch('{{ route("admin.books.import.preview") }}', {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body: formData
        });

        const data = await res.json();
        btn.disabled = false;
        btn.innerHTML = '<span>Verify &amp; Preview</span>';

        if (!res.ok || !data.valid) {
            // Show errors and reject file
            const alertBox = document.getElementById('importErrorAlert');
            const list = document.getElementById('importErrorList');
            list.innerHTML = (data.errors || [{ message: 'Validation failed.' }]).map(err => `
                <li style="margin-bottom:6px; color:#0f172a; font-size:0.86rem; line-height:1.45;">
                    ${err.row ? `<strong style="color:#991b1b; font-weight:800;">Row ${err.row}:</strong> ` : ''}
                    ${err.field ? `<span style="color:#334155; font-weight:700;">[${err.field}]</span> ` : ''}
                    <span style="color:#0f172a; font-weight:600;">${err.message}</span>
                </li>
            `).join('');
            alertBox.style.display = 'block';
            return;
        }

        // Success preview
        parsedGroupedBooks = data.grouped_books || [];
        importExistingCount = data.existing_count || 0;
        document.getElementById('previewUniqueTitles').textContent = data.unique_titles_count || parsedGroupedBooks.length;
        const defaultCount = data.default_copies_count || 0;
        document.getElementById('previewCopiesNote').textContent =
            ` (${data.total_copies_count || 0} copies listed` +
            (defaultCount ? `; ${defaultCount} without a count use the default)` : ')');

        // Values come from the uploaded file, so they are escaped before display.
        const tbody = document.getElementById('importPreviewTbody');
        tbody.innerHTML = (data.preview_sample || []).map((b, idx) => `
            <tr style="border-bottom:1px solid #e2e8f0; background:${idx % 2 === 1 ? '#fafafa' : '#ffffff'};">
                <td style="padding:10px 14px; font-weight:normal; color:#0f172a;">
                    ${escapeHtml(b.title)}
                    ${b.is_existing_book ? '<span class="dup-badge"></span>' : ''}
                </td>
                <td style="padding:10px 14px; font-weight:normal; color:#0f172a;">${escapeHtml(b.author || '—')}</td>
                <td style="padding:10px 14px; font-family:monospace; font-weight:normal; color:#800000;">${escapeHtml(b.accession_number || b.barcode || 'Auto (ACC-)')}</td>
                <td style="padding:10px 14px; font-weight:normal; color:#0f172a;">${escapeHtml(b.collection || '—')}</td>
                <td style="padding:10px 14px; text-align:right; font-weight:normal; color:${b.copies == null ? '#64748b' : '#0f172a'};">${b.copies == null ? 'Default' : escapeHtml(b.copies)}</td>
            </tr>
        `).join('');
        refreshDuplicateBadges();

        document.getElementById('importPreviewSection').style.display = 'block';
        btn.style.display = 'none';
        document.getElementById('btnProcessImport').style.display = 'inline-flex';
    } catch (e) {
        btn.disabled = false;
        btn.innerHTML = '<span>Verify &amp; Preview</span>';
        alert('Failed to process file: ' + e.message);
    }
}

async function confirmImportExecution() {
    if (!parsedGroupedBooks || parsedGroupedBooks.length === 0) {
        alert('No validated books found to import.');
        return;
    }

    const duplicateMode = document.getElementById('importDuplicateMode').value;
    const defaultInput = document.getElementById('importDefaultCopies');
    const defaultCopies = defaultInput.value.trim();
    if (defaultCopies !== '' && !(Number.isInteger(+defaultCopies) && +defaultCopies >= 1 && +defaultCopies <= 500)) {
        alert('Default copies must be a whole number from 1 to 500, or left blank for Auto.');
        defaultInput.focus();
        return;
    }
    if (duplicateMode === 'update' && importExistingCount > 0 &&
        !confirm(`${importExistingCount} book(s) already in the catalog will be overwritten with the file's values. Continue?`)) {
        return;
    }

    const btn = document.getElementById('btnProcessImport');
    btn.disabled = true;
    btn.textContent = 'Importing books...';

    try {
        const res = await fetch('{{ route("admin.books.import.process") }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                books: parsedGroupedBooks,
                duplicate_mode: duplicateMode,
                default_copies: defaultCopies === '' ? null : parseInt(defaultCopies, 10),
            })
        });

        const data = await res.json();
        if (!res.ok) {
            const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
            throw new Error(firstError || data.message || 'Import failed.');
        }

        alert(data.message || 'Books imported successfully!');
        window.location.reload();
    } catch (e) {
        btn.disabled = false;
        btn.textContent = 'Confirm & Import Books';
        alert('Import error: ' + e.message);
    }
}
</script>

@endsection
