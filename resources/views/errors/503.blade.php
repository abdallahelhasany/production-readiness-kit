@extends('layouts.app')

@section('title', 'Back soon')

@section('content')
    <div class="card error-page">
        <div class="code">503</div>
        <h1>Back soon</h1>
        <p>The app is down for maintenance.</p>
        <a class="btn" href="{{ url('/') }}">Back to the report</a>
    </div>
@endsection
