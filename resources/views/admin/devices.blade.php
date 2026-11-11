@extends('admin.layout')
@section('title','Devices')
@section('content')
<div class="page-heading"><div><p class="eyebrow">YOUR DEVICE FLEET</p><h1>Connected phones</h1><p class="muted">Manage each gateway independently. One explicitly selected SIM per phone.</p></div><form method="post" action="{{ route('devices.pair') }}">@csrf<button>+ Pair another device</button></form></div>
<div class="filter-bar"><form method="get" class="inline-form"><label>Show<select name="state"><option value="">All devices</option><option value="active" @selected(request('state')==='active')>Paired devices</option><option value="revoked" @selected(request('state')==='revoked')>Revoked devices</option></select></label><button class="secondary">Apply</button></form>@include('admin.partials.live-toolbar')</div>
<div data-live-region="devices">@include('admin.partials.device-grid')</div>
<p class="hint">Readiness is inferred from the phone's heartbeat, permission and SIM reports. A heartbeat older than 90 seconds is stale.</p>
@endsection
