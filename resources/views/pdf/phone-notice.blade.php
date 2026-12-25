<html><head>@include('pdf._head')
<style>
    @page { margin: 30px 40px; }
    .school { font-size: 25px; font-weight: bold; margin: 6px 0 2px; }
    .title { font-size: 18px; }
    .qr { width: 350px; height: 350px; margin: 12px 0 4px; }
    .address { font-size: 10px; color: #444; word-wrap: break-word; }
    .big { margin-top: 16px; font-size: 14px; }
    .big > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 14px; }
    .big h2 { font-size: 16px; margin: 0 0 8px; }
    ol { margin: 0; padding: 0 0 0 22px; }
    li { margin-bottom: 9px; }
    .first { font-weight: bold; margin-bottom: 9px; }
    .who { font-size: 10.5px; color: #444; margin-top: 8px; }
    .sheet { table-layout: fixed; margin-top: 6px; }
    .sheet > tbody > tr > td { width: 50%; height: 318px; border: 1px dashed #777; padding: 8px 10px; vertical-align: top; }
    .small { font-size: 8px; margin-top: 4px; }
    .small td { width: 50%; vertical-align: top; padding: 0 4px; }
    .small ol { padding-left: 13px; }
    .small li, .small .first { margin-bottom: 3px; }
    .small-school { font-size: 12px; font-weight: bold; }
    .small-qr { width: 138px; height: 138px; margin: 4px 0 1px; }
    .small-address { font-size: 7px; color: #444; word-wrap: break-word; }
</style></head><body>
<div class="c">
    @include('pdf._phone-logo', ['height' => 60])
    <div class="school">{{ $school }}</div>
    <div class="title">{{ __('mobile.page_title', [], 'en') }}<br>{{ __('mobile.page_title', [], 'fil') }}</div>
    <img class="qr" src="{{ $qr }}">
</div>
<table class="big"><tbody><tr>
    @foreach(['en' => 'English', 'fil' => 'Filipino'] as $locale => $language)
        <td>
            <h2>{{ $language }}</h2>
            @if($wifiOnly)<div class="first">{{ __('mobile.step_wifi', [], $locale) }}</div>@endif
            <ol>@foreach(\App\Support\PhoneAddress::steps($locale) as $step)<li>{{ $step }}</li>@endforeach</ol>
            <div class="who">@foreach($audience as $key)<div style="margin-bottom:4px">{{ __($key, [], $locale) }}</div>@endforeach</div>
        </td>
    @endforeach
</tr></tbody></table>
<div class="address c" style="margin-top:12px">{{ __('mobile.school_address', [], 'en') }} / {{ __('mobile.school_address', [], 'fil') }}: {{ $address }}</div>
<div class="page-break"></div>
<div class="c muted">{{ __('mobile.cut_out', [], 'en') }} / {{ __('mobile.cut_out', [], 'fil') }}</div>
<table class="sheet"><tbody>
@for($row = 0; $row < 3; $row++)
    <tr>
        @for($column = 0; $column < 2; $column++)
            <td>
                <div class="c">
                    <div class="small-school">{{ \Illuminate\Support\Str::limit($school, 60) }}</div>
                    <img class="small-qr" src="{{ $qr }}">
                    <div class="small-address">{{ __('mobile.school_address', [], 'en') }}: {{ $address }}</div>
                </div>
                <table class="small"><tbody><tr>
                    @foreach(['en', 'fil'] as $locale)
                        <td>@if($wifiOnly)<div class="first">{{ __('mobile.step_wifi', [], $locale) }}</div>@endif<ol>@foreach(\App\Support\PhoneAddress::steps($locale) as $step)<li>{{ $step }}</li>@endforeach</ol></td>
                    @endforeach
                </tr></tbody></table>
            </td>
        @endfor
    </tr>
@endfor
</tbody></table>
</body></html>
