@extends('admin.layout')
@section('title','Action unavailable')
@section('content')<h1>Action unavailable</h1><div class="notice error">{{ $message }}</div><a href="{{ route('dashboard') }}">Return to overview →</a>@endsection
