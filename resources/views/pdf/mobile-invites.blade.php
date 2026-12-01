<html><head>@include('pdf._head')
<style>
    .slip { border: 1px dashed #777; padding: 14px; margin-bottom: 12px; page-break-inside: avoid; }
    .qr { width: 130px; height: 130px; }
    .code { font-size: 15px; font-weight: bold; letter-spacing: 2px; }
</style></head><body>
@foreach($slips as $s)
    <div class="slip">
        <table><tr>
            <td style="width:150px"><img class="qr" src="{{ $s['qr'] }}"></td>
            <td>
                <h1>{{ $school }} mobile app</h1>
                <div style="margin:4px 0">For: <b>{{ $s['name'] }}</b></div>
                <ol style="margin:6px 0 6px 16px; padding:0">
                    <li>Install the E-Skwela app on your phone.</li>
                    <li>Tap "Connect to my school" and scan this QR code.</li>
                    <li>No camera? Type the school address and code below.</li>
                </ol>
                <div class="muted">School address: {{ $server }}</div>
                <div>Code: <span class="code">{{ $s['code'] }}</span></div>
                <div class="muted" style="margin-top:4px">Works once, for {{ $days }} days. Keep it private; anyone with this code can see this account.</div>
            </td>
        </tr></table>
    </div>
@endforeach
</body></html>
