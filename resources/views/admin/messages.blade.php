@extends('admin.layout')
@section('title','Messages')
@section('content')
<div class="page-heading"><div><p class="eyebrow">MESSAGE ACTIVITY</p><h1>Every message. Every update.</h1><p class="muted">Track progress across your phones without refreshing the page.</p></div><a class="button" href="{{ route('messages.create') }}">+ Compose message</a></div>
<section class="card"><div class="filter-bar"><form class="inline-form" method="get"><label>Status<select name="status"><option value="">All statuses</option>@foreach(['queued','leased','sending','sent','delivered','failed','unknown','cancelled'] as $state)<option value="{{ $state }}" @selected(request('status')===$state)>{{ ucfirst($state) }}</option>@endforeach</select></label><label>Device<select name="device"><option value="">All devices</option>@foreach($devices as $d)<option value="{{ $d->id }}" @selected(request('device')===$d->id)>{{ $d->display_name }}{{ $d->revoked_at?' (revoked)':'' }}</option>@endforeach</select></label><button class="secondary">Apply filters</button><a class="quiet" href="{{ route('messages') }}">Reset</a></form></div>
@include('admin.partials.live-toolbar')
<div data-live-region="messages">@include('admin.partials.message-table')</div></section>
@endsection
