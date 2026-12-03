@extends('layouts.app')

@section('title', 'Page expired')

@section('content')
    <div class="card error-page">
        <div class="code">419</div>
        <h1>Page expired</h1>
        <p>Your session ran out. Reload the page and try again.</p>
        <a class="btn" href="{{ url('/') }}">Back to the report</a>
    </div>
@endsection
