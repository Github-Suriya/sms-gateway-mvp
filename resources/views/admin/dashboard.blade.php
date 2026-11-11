@extends('admin.layout')
@section('title','Overview')
@section('content')
<div class="page-heading"><div><p class="eyebrow">CONTROL CENTER</p><h1>Your messaging, in sync.</h1><p class="muted">Every phone, every message, and a clear view of what happens next.</p></div><a class="button" href="{{ route('messages.create') }}">+ Compose message</a></div>
@include('admin.partials.live-toolbar')
<div data-live-region="overview">@include('admin.partials.overview')</div>
@endsection
