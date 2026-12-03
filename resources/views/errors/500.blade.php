@extends('layouts.app')

@section('title', 'Something went wrong')

@section('content')
    <div class="card error-page">
        <div class="code">500</div>
        <h1>Something went wrong</h1>
        <p>The error was logged. Try again shortly.</p>
        <a class="btn" href="{{ url('/') }}">Back to the report</a>
    </div>
@endsection
