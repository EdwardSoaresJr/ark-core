@extends('install.layout')

@section('title', 'Welcome')

@section('content')
    <h1>Welcome to ARK</h1>
    <p class="lead">
        Setup configures this server for shop operations: database, shop identity, and the first administrator.
        After setup, use Settings for ordinary shop configuration. Card capture, customer messaging, hosted phone, and Dragon belong to ARK Shop when that product is connected.
    </p>
    <div class="actions" style="display:flex;flex-direction:column;gap:.75rem;align-items:flex-start;">
        <a class="btn btn-primary" href="{{ route('install.choose', ['mode' => 'fresh']) }}">Start a new shop</a>
        <a class="btn btn-secondary" href="{{ route('install.choose', ['mode' => 'import']) }}">Import an existing ARK shop</a>
    </div>
@endsection
