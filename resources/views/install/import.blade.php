@extends('install.layout')

@section('title', 'Import shop')

@section('content')
    <h1>Import existing ARK shop</h1>
    <p class="lead">Upload a Portable Shop Archive v1 bundle. ARK validates the manifest and preview before you continue. Import runs on the same trusted service as <code>ark:shop-archive-import</code> after database migration.</p>

    @if ($error)
        <p class="badge fail">{{ $error }}</p>
    @endif

    @if ($preview)
        <p class="badge pass">Archive validated ({{ $preview['preview']['tables']['customers']['rows'] ?? 0 }} customers in preview).</p>
    @endif

    <form method="post" action="{{ route('install.import.store') }}" enctype="multipart/form-data">
        @csrf
        <label for="archive">Portable archive (.zip)</label>
        <input id="archive" name="archive" type="file" accept=".zip,application/zip" required>

        <label for="source_app_key">Source APP_KEY (optional)</label>
        <input id="source_app_key" name="source_app_key" type="password" autocomplete="off" placeholder="Only if the archive includes portable encrypted fields">

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.database') }}">Back</a>
            <button class="btn btn-primary" type="submit">Validate and continue</button>
        </div>
    </form>
@endsection