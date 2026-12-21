@extends('backend.layouts.app')

@section('content')
    <div class="row justify-content-center my-5">
        <div class="col-lg-12">

            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span><i class="fas fa-sync-alt me-2"></i>Stock Sync with External App</span>
                    <div class="d-flex gap-2 flex-wrap">
                        @can('stock_sync.update')
                            <form action="{{ route('stock-sync.all') }}" method="POST" class="d-inline"
                                  data-confirm="Pull all stock from the external stock app and update matching SKUs in the shop?"
                                  data-confirm-title="Sync all stock?"
                                  data-confirm-icon="question"
                                  data-confirm-button="Yes, sync now">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="fas fa-rotate me-1"></i>Sync All Stock
                                </button>
                            </form>
                        @endcan
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <div class="border rounded p-3 h-100">
                                <div class="text-muted" style="font-size:12px;">Status</div>
                                <div class="fw-bold mt-1">
                                    @if(! $enabled)
                                        <span class="badge bg-secondary">Disabled</span>
                                    @elseif(! $configured)
                                        <span class="badge bg-warning text-dark">Missing config</span>
                                    @else
                                        <span class="badge bg-success">Enabled</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded p-3 h-100">
                                <div class="text-muted" style="font-size:12px;">Stock App Base URL</div>
                                <div class="mt-1" style="word-break:break-all;font-size:13px;">
                                    {{ $baseUrl ?: '—' }}
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded p-3 h-100">
                                <div class="text-muted" style="font-size:12px;">Auto Push / Auto Pull</div>
                                <div class="mt-1">
                                    <span class="badge {{ $autoPush ? 'bg-success' : 'bg-secondary' }}">Push {{ $autoPush ? 'on' : 'off' }}</span>
                                    <span class="badge {{ $autoPull ? 'bg-success' : 'bg-secondary' }}">Pull {{ $autoPull ? 'on' : 'off' }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded p-3 h-100">
                                <div class="text-muted" style="font-size:12px;">Webhook URL (for stock app)</div>
                                <div class="mt-1" style="word-break:break-all;font-size:12px;">
                                    <code>{{ $webhookUrl }}</code>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if(is_array($summary))
                        <div class="alert alert-info mt-3 mb-0">
                            <div class="fw-bold mb-1">
                                Last sync result
                                @if(!empty($summary['completed_at']))
                                    <span class="fw-normal text-muted">({{ $summary['completed_at'] }})</span>
                                @endif
                            </div>
                            <div style="font-size:13px;">{{ $summary['message'] ?? '' }}</div>
                            @if(!empty($summary['error']))
                                <div class="text-danger mt-1" style="font-size:12.5px;">{{ $summary['error'] }}</div>
                            @endif
                        </div>
                    @endif

                    <div class="text-muted mt-3" style="font-size:12px;">
                        Configured in <code>.env</code>: <code>STOCK_SYNC_ENABLED</code>, <code>STOCK_SYNC_BASE_URL</code>,
                        <code>STOCK_SYNC_API_KEY</code>, <code>STOCK_SYNC_TIMEOUT</code>,
                        <code>STOCK_SYNC_AUTO_PUSH</code>, <code>STOCK_SYNC_AUTO_PULL</code>.
                        After changing <code>.env</code> run <code>php artisan config:clear</code>.
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-list me-2"></i>Sync Log</span>
                    <a href="{{ route('stock-sync.index') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-refresh me-1"></i>Refresh
                    </a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table theme-table mb-0" style="font-size:12.5px;">
                            <thead>
                            <tr>
                                <th>Time</th>
                                <th>SKU</th>
                                <th>Direction</th>
                                <th>Status</th>
                                <th>Before</th>
                                <th>After</th>
                                <th>Remote</th>
                                <th>Message</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($logs as $log)
                                <tr>
                                    <td class="text-nowrap">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                    <td><code>{{ $log->sku ?: '—' }}</code></td>
                                    <td class="text-nowrap">{{ $log->direction }}</td>
                                    <td>
                                        @php
                                            $badge = match ($log->status) {
                                                'success' => 'bg-success',
                                                'unchanged' => 'bg-info text-dark',
                                                'failed' => 'bg-danger',
                                                'unknown_sku', 'missing_sku' => 'bg-warning text-dark',
                                                'conflict' => 'bg-dark',
                                                default => 'bg-secondary',
                                            };
                                        @endphp
                                        <span class="badge {{ $badge }}">{{ $log->status }}</span>
                                    </td>
                                    <td>{{ $log->local_before ?? '—' }}</td>
                                    <td>{{ $log->local_after ?? '—' }}</td>
                                    <td>{{ $log->remote_value ?? '—' }}</td>
                                    <td style="max-width:420px; white-space:normal;">{{ $log->message }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No stock sync activity yet.</td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if($logs->hasPages())
                    <div class="card-footer d-flex justify-content-center">
                        {{ $logs->links() }}
                    </div>
                @endif
            </div>

        </div>
    </div>
@endsection
