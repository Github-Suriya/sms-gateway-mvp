<div class="device-grid">
@forelse($devices as $device)
<article class="card device-card">
    <div class="device-card-top"><div class="device-avatar" aria-hidden="true">▣</div><span class="status-pill {{ $device->readiness()==='Ready'?'status-delivered':($device->revoked_at?'status-failed':'status-queued') }}">{{ $device->readiness() }}</span></div>
    <h2>{{ $device->display_name }}</h2><p class="device-id">{{ $device->id }}</p>
    <dl><dt>Last heartbeat</dt><dd>{{ $device->last_seen_at?->diffForHumans() ?? 'Never received' }}</dd><dt>Selected SIM</dt><dd>{{ $device->sim_label ?? 'Not selected' }}</dd><dt>Battery</dt><dd>{{ $device->battery_pct !== null ? $device->battery_pct.'%' : 'Not reported' }}</dd><dt>App / Android</dt><dd>{{ $device->app_version }} / {{ $device->android_version }}</dd><dt>SMS permission</dt><dd>{{ ($device->capabilities_json['sms_permission_granted'] ?? false) ? 'Granted' : 'Not confirmed' }}</dd></dl>
    <div class="device-card-actions"><a class="button secondary" href="{{ route('devices.edit',$device) }}">Manage device</a><a href="{{ route('messages',['device'=>$device->id]) }}">Messages →</a></div>
</article>
@empty
<div class="card empty full-width"><span class="empty-icon">↔</span><h2>No devices in this view</h2><p>Pair a phone to connect its SIM to your workspace.</p></div>
@endforelse
</div>
<div class="pagination-wrap">{{ $devices->links() }}</div>
