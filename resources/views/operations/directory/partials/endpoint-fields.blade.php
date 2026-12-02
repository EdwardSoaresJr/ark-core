@php
    /** @var \Illuminate\Support\Collection<int, \App\Ark\Operations\Directory\DirectoryEndpoint> $existing */
    $rows = old('endpoints');
    if (! is_array($rows)) {
        $rows = $existing->map(fn ($e) => [
            'channel' => $e->channel->value,
            'label' => $e->label,
            'value' => $e->value,
            'is_primary' => $e->is_primary,
        ])->values()->all();
        $blank = max(2, 4 - count($rows));
        for ($i = 0; $i < $blank; $i++) {
            $rows[] = ['channel' => $i === 0 ? 'phone' : 'email', 'label' => '', 'value' => '', 'is_primary' => false];
        }
    }
@endphp

<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Phone, email, address, website</h3></div>
    <div class="card-body">
        @foreach ($rows as $i => $row)
            <div class="row g-2 mb-2 align-items-end" data-directory-endpoint-row>
                <div class="col-6 col-md-2">
                    <label class="form-label @if ($i > 0) d-md-none @endif" for="endpoint-channel-{{ $i }}">Type</label>
                    <select id="endpoint-channel-{{ $i }}" name="endpoints[{{ $i }}][channel]" class="form-select">
                        @foreach (\App\Ark\Operations\Directory\Enums\EndpointChannel::cases() as $channel)
                            <option value="{{ $channel->value }}" @selected(($row['channel'] ?? '') === $channel->value)>{{ ucfirst($channel->value) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label @if ($i > 0) d-md-none @endif" for="endpoint-label-{{ $i }}">Label</label>
                    <input id="endpoint-label-{{ $i }}" name="endpoints[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" class="form-control" placeholder="work, mobile, claims">
                </div>
                <div class="col-12 col-md">
                    <label class="form-label @if ($i > 0) d-md-none @endif" for="endpoint-value-{{ $i }}">Value</label>
                    <input id="endpoint-value-{{ $i }}" name="endpoints[{{ $i }}][value]" value="{{ $row['value'] ?? '' }}" class="form-control">
                </div>
                <div class="col-12 col-md-auto">
                    <input type="hidden" name="endpoints[{{ $i }}][is_primary]" value="0">
                    <label class="form-check mb-2">
                        <input type="checkbox" class="form-check-input" name="endpoints[{{ $i }}][is_primary]" value="1" @checked(! empty($row['is_primary']))>
                        <span class="form-check-label">Primary</span>
                    </label>
                </div>
            </div>
        @endforeach
        <div class="text-secondary small mt-2">Leave a row blank to skip it. Clearing a value removes that entry on save.</div>
        @error('endpoints.*')
            <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
    </div>
</div>
