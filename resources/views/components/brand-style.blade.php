@php $brandCss = \App\Support\BrandColor::css(); @endphp
@if($brandCss !== '')<style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" data-brand-color="{{ \App\Support\BrandColor::current() }}">{!! $brandCss !!}</style>@endif
