@php
    use App\Ark\Operations\Learn\LearnArkMedia;
    use App\Ark\Operations\Learn\LearnArticleKey;

    $articleKey = LearnArticleKey::make($role, $article['slug']);
@endphp

<details class="card mb-3" @if ($errors->has('slot') || $errors->has('file') || $errors->has('youtube_url')) open @endif>
    <summary class="card-header" style="cursor: pointer;">Guide Media - Upload Images, Video, or YouTube</summary>

    <div class="card-body">
        @if (session('learn_media_saved'))
            <div class="alert alert-success" role="status">{{ session('learn_media_saved') }}</div>
        @endif

        <p class="text-secondary">
            Slot names must match the guide markup:
            figure screenshots use the filename (e.g. <code>intake-recognition-band.png</code>);
            walkthrough video uses <code>video:main</code>;
            optional poster image uses its filename (e.g. <code>poster.jpg</code>).
        </p>

        <form
            method="POST"
            action="{{ route('operations.learn.media.store', ['role' => $role, 'article' => $article['slug']]) }}"
            enctype="multipart/form-data"
            class="row g-3"
        >
            @csrf

            <div class="col-md-6">
                <label class="form-label" for="learn-media-slot">Slot</label>
                <input
                    id="learn-media-slot"
                    type="text"
                    name="slot"
                    value="{{ old('slot', 'video:main') }}"
                    required
                    class="form-control"
                    placeholder="video:main"
                >
            </div>

            <div class="col-md-6">
                <label class="form-label" for="learn-media-kind">Type</label>
                <select id="learn-media-kind" name="kind" class="form-select">
                    <option value="image" @selected(old('kind') === 'image')>Image</option>
                    <option value="video" @selected(old('kind', 'video') === 'video')>Video Upload</option>
                    <option value="youtube" @selected(old('kind') === 'youtube')>YouTube Embed</option>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="learn-media-file">File</label>
                <input
                    id="learn-media-file"
                    type="file"
                    name="file"
                    accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
                    class="form-control"
                >
            </div>

            <div class="col-md-6">
                <label class="form-label" for="learn-media-youtube">YouTube URL or ID</label>
                <input
                    id="learn-media-youtube"
                    type="text"
                    name="youtube_url"
                    value="{{ old('youtube_url') }}"
                    class="form-control"
                    placeholder="https://www.youtube.com/watch?v=…"
                >
            </div>

            @if ($errors->any())
                <div class="col-12">
                    <div class="alert alert-danger mb-0" role="alert">
                        <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <div class="col-12">
                <button type="submit" class="btn btn-primary">Save Media</button>
            </div>
        </form>

        @if ($articleMedia->isNotEmpty())
            <div class="list-group list-group-flush mt-3">
                @foreach ($articleMedia as $media)
                    <div class="list-group-item d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="fw-semibold">{{ $media->slot }}</div>
                            <div class="small text-secondary">
                                {{ ucfirst($media->kind) }}
                                @if ($media->original_name)
                                    · {{ $media->original_name }}
                                @elseif ($media->youtube_video_id)
                                    · {{ $media->youtube_video_id }}
                                @endif
                            </div>
                            @if ($media->isImage())
                                <img src="{{ LearnArkMedia::mediaUrl($media) }}" alt="" class="mt-2" style="max-width: 12rem;">
                            @elseif ($media->isYoutube())
                                <div class="badge bg-red-lt mt-2">YouTube</div>
                            @elseif ($media->isVideo())
                                <div class="badge bg-azure-lt mt-2">MP4</div>
                            @endif
                        </div>
                        <form
                            method="POST"
                            action="{{ route('operations.learn.media.destroy', ['role' => $role, 'article' => $article['slug'], 'media' => $media]) }}"
                            onsubmit="return confirm('Remove this media from the guide?');"
                        >
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-secondary mb-0 mt-3">No uploaded media for this guide yet.</p>
        @endif
    </div>
</details>
