@extends('admin.layout')
@section('title','Manage device')
@section('content')
<a class="back-link" href="{{ route('devices') }}">← All devices</a>
<div class="page-heading"><div><p class="eyebrow">DEVICE SETTINGS</p><h1>{{ $device->display_name }}</h1><p class="muted">{{ $device->readiness() }}</p></div></div>
<div class="two-columns"><section class="card">
@if($device->revoked_at)<div class="notice error">Revoked {{ $device->revoked_at }} UTC. Pair this phone again with a new code to restore access.</div>
@else
<form method="post" action="{{ route('devices.update',$device) }}">@csrf @method('patch')
<label>Device name<input name="display_name" value="{{ old('display_name',$device->display_name) }}" maxlength="80" required></label>
<label>Dispatch availability<select name="paused"><option value="0" @selected(!old('paused',$device->paused_at !== null))>Available for new jobs</option><option value="1" @selected(old('paused',$device->paused_at !== null))>Paused by administrator</option></select></label>
<p class="hint">Pause blocks new claims and start acknowledgments. Heartbeats and reports for already-started messages continue. Resuming does not start the Android app.</p><button>Save device</button></form>
@endif
</section><section class="card"><h2>Device identity</h2><dl><dt>Server ID</dt><dd class="break-all">{{ $device->id }}</dd><dt>Paired</dt><dd>{{ $device->paired_at }} UTC</dd><dt>App / Android</dt><dd>{{ $device->app_version }} / {{ $device->android_version }}</dd></dl>
@unless($device->revoked_at)<div class="danger-zone"><h3>Revoke access</h3><p class="muted">Invalidates this phone's credential. Its in-flight jobs become “Needs review.” Queued jobs assigned to it stay queued; cancel and explicitly create a new message to change their sender.</p><form method="post" action="{{ route('devices.revoke',$device) }}" data-confirm="Revoke this device? In-flight jobs will need manual review and assigned queued messages will remain blocked.">@csrf<button class="danger">Revoke device</button></form></div>@endunless
</section></div>
@endsection
