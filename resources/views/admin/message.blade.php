@extends('admin.layout')
@section('title','Message detail')
@section('content')
<a class="back-link" href="{{ route('messages') }}">← All messages</a>
<div class="page-heading"><div><p class="eyebrow">MESSAGE DETAIL</p><h1>{{ $message->maskedDestination() }}</h1><p class="muted break-all">{{ $message->id }}</p></div>@include('admin.partials.live-toolbar')</div>
<div class="two-columns"><div><section class="card" data-live-region="message-status">@include('admin.partials.message-status')</section><section class="card"><h2>Message content</h2><details><summary>Reveal recipient, content and consent reference</summary><p>{{ $message->destination_e164 }}</p><p class="message-body">{{ $message->body ?? '[Content removed by retention policy]' }}</p><p>{{ $message->consent_reference }}</p></details><p class="hint">This content stays in place while delivery status refreshes.</p></section></div><section class="card" data-live-region="message-events">@include('admin.partials.message-events')</section></div>
@endsection
