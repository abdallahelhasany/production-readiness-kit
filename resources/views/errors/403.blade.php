@extends('layouts.app')

@section('title', 'Not allowed')

@section('content')
    <div class="card error-page">
        <div class="code">403</div>
        <h1>Not allowed</h1>
        <p>You do not have access to this page.</p>
        <a class="btn" href="{{ url('/') }}">Back to the report</a>
    </div>
@endsection
