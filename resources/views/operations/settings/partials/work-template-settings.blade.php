@php
    $canBrowseCannedJobs = \App\Ark\Runtime\Authorization\CannedJobCatalogAccess::canBrowse(auth()->user());
@endphp

<div data-settings-work-templates>
    <p class="mb-2">Reusable shop jobs are managed in the Canned Jobs library.</p>
    @if ($canBrowseCannedJobs)
        <a href="{{ route('operations.canned-jobs.index') }}" class="btn">Open Canned Jobs</a>
    @endif
</div>
