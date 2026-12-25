@php
    $path = \App\Models\Setting::get('logo_path');
    $disk = \Illuminate\Support\Facades\Storage::disk('local');
@endphp
@if($path && $disk->exists($path))<img src="data:{{ $disk->mimeType($path) }};base64,{{ base64_encode($disk->get($path)) }}" style="height:{{ $height }}px">@endif
