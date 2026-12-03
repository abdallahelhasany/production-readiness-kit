@extends('layouts.app')

@section('title', 'Page not found')

@section('content')
    <div class="card error-page">
        <div class="code">404</div>
        <h1>Page not found</h1>
        <p>That address does not exist in this app.</p>
        <a class="btn" href="{{ url('/') }}">Back to the report</a>
    </div>
@endsection
