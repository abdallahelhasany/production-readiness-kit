@extends('layouts.app')

@section('title', 'Too many requests')

@section('content')
    <div class="card error-page">
        <div class="code">429</div>
        <h1>Too many requests</h1>
        <p>Slow down and try again in a moment.</p>
        <a class="btn" href="{{ url('/') }}">Back to the report</a>
    </div>
@endsection
