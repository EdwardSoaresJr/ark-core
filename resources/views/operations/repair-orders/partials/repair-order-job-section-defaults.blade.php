@php
    $jobSectionDefaults = $jobSectionDefaults ?? ['lines'];
@endphp
<details class="ark-job-defaults" data-ro-job-defaults>
    <summary class="btn btn-sm">My defaults</summary>
    <form
        class="card card-body mt-2"
        method="POST"
        action="{{ route('operations.repair-orders.job-section-defaults') }}"
        data-ro-job-defaults-form
    >
        @csrf
        <p class="small text-secondary mb-2">These defaults apply to this employee in this shop. Opening or closing a section on one repair order does not change them.</p>
        @foreach (['details' => 'Job details', 'lines' => 'Parts & labor', 'activity' => 'Authorization & activity'] as $key => $label)
            <label class="form-check">
                <input
                    class="form-check-input"
                    type="checkbox"
                    name="sections[]"
                    value="{{ $key }}"
                    @checked(in_array($key, $jobSectionDefaults, true))
                >
                <span class="form-check-label">{{ $label }}</span>
            </label>
        @endforeach
        <button type="submit" class="btn btn-primary btn-sm mt-2">Save defaults</button>
    </form>
</details>
