{{-- System Activity Logs results: swapped in place by HTMX when filters, sort or page change. --}}
<div id="auditResults" data-total="{{ $logs->total() }}">
            {{-- Table --}}
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:140px;">Timestamp</th>
                            <th>Action</th>
                            <th>Module</th>
                            <th>Performed By</th>
                            <th>Affected User / Book</th>
                            <th>Description &amp; Remarks</th>
                            <th style="width:130px;" class="col-center">Audit Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                        @php
                            $meta = $log->metadata ?? [];
                            $actionBadge = 'badge-blue';
                            if (str_contains($log->action, 'banned') || str_contains($log->action, 'delete') || str_contains($log->action, 'failed') || str_contains($log->action, 'rejected')) {
                                $actionBadge = 'badge-red';
                            } elseif (str_contains($log->action, 'created') || str_contains($log->action, 'paid') || str_contains($log->action, 'resolved') || str_contains($log->action, 'unban') || str_contains($log->action, 'approved') || str_contains($log->action, 'restored')) {
                                $actionBadge = 'badge-green';
                            } elseif (str_contains($log->action, 'warning') || str_contains($log->action, 'overdue') || str_contains($log->action, 'fine') || str_contains($log->action, 'archive') || str_contains($log->action, 'suspend')) {
                                $actionBadge = 'badge-amber';
                            }

                            $modBadge = 'badge-gray';
                            if ($log->module === 'users') $modBadge = 'badge-blue';
                            elseif ($log->module === 'books') $modBadge = 'badge-amber';
                            elseif ($log->module === 'circulation' || $log->module === 'kiosk') $modBadge = 'badge-green';
                            elseif ($log->module === 'auth') $modBadge = 'badge-purple';
                            elseif ($log->module === 'operations') $modBadge = 'badge-red';

                            $affectedUser = $meta['affected_user'] ?? $meta['patron'] ?? null;
                            $affectedBook = $meta['affected_book'] ?? $meta['book_title'] ?? null;
                            $remarks = $meta['remarks'] ?? $meta['reason'] ?? $meta['notes'] ?? null;
                            $before = $meta['before'] ?? null;
                            $after = $meta['after'] ?? null;
                        @endphp
                        <tr>
                            <td class="text-muted-sm" style="white-space:nowrap;">
                                <div style="font-weight:600;color:#1e293b;">{{ $log->created_at?->format('M d, Y') ?? '—' }}</div>
                                <div style="font-size:0.75rem;color:#64748b;">{{ $log->created_at?->format('h:i:s A') ?? '' }}</div>
                            </td>
                            <td>
                                <span class="badge {{ $actionBadge }}" style="font-weight:700;font-size:0.75rem;">
                                    {{ $log->action_label }}
                                </span>
                            </td>
                            <td>
                                <span class="badge {{ $modBadge }}" style="font-size:0.72rem;">
                                    {{ $log->module_label }}
                                </span>
                            </td>
                            <td>
                                <strong style="color:#111827;font-size:0.875rem;">{{ $log->performer_name }}</strong>
                                <div style="font-size:0.72rem;color:#6b7280;font-weight:600;text-transform:uppercase;">{{ ucfirst($log->performed_by_type ?? 'Admin') }}</div>
                            </td>
                            <td>
                                @if($affectedUser)
                                    <div style="font-weight:600;color:#1e293b;font-size:0.85rem;">{{ $affectedUser }}</div>
                                @endif
                                @if($affectedBook)
                                    <div style="font-size:0.78rem;color:#475569;font-style:italic;">📖 {{ $affectedBook }}</div>
                                @endif
                                @if(!$affectedUser && !$affectedBook)
                                    <span class="text-muted-sm">—</span>
                                @endif
                            </td>
                            <td style="max-width:320px;white-space:normal;">
                                <div style="font-size:0.84rem;color:#334155;line-height:1.4;">{{ $log->description }}</div>
                                @if($remarks && !str_contains($log->description, $remarks))
                                    <div style="margin-top:4px;font-size:0.76rem;color:#475569;background:#f1f5f9;padding:2px 8px;border-radius:6px;display:inline-block;">
                                        <strong>Note:</strong> {{ $remarks }}
                                    </div>
                                @endif
                            </td>
                            <td class="col-center">
                                <button type="button" class="btn-inspect" onclick="openLogModal({{ json_encode([
                                    'id' => $log->id,
                                    'action' => $log->action_label,
                                    'module' => $log->module_label,
                                    'performer' => $log->performer_name,
                                    'performer_type' => ucfirst($log->performed_by_type ?? 'Admin'),
                                    'timestamp' => $log->created_at?->format('M d, Y h:i:s A'),
                                    'description' => $log->description,
                                    'affected_user' => $affectedUser,
                                    'affected_book' => $affectedBook,
                                    'remarks' => $remarks,
                                    'before' => $before,
                                    'after' => $after,
                                    'metadata' => $meta
                                ]) }})">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
                                    Inspect
                                </button>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state-content">
                                    <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                    <p style="font-weight:600;font-size:1rem;color:#475569;margin-bottom:4px;">No audit logs match your criteria</p>
                                    <p style="font-size:0.82rem;color:#94a3b8;margin:0;">Try adjusting your date range, module, or search filters.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination: HTMX swaps the results and updates the URL --}}
            @if($logs->hasPages())
            <div class="audit-pagination-wrap results-pagination"
                 hx-boost="true" hx-target="#auditResults" hx-select="#auditResults"
                 hx-swap="outerHTML show:none" hx-push-url="true" hx-indicator="#htmxProgressBar">
                {{ $logs->links() }}
            </div>
            @endif
</div>
