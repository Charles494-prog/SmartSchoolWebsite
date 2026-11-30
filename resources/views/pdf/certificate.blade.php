<html><head>@include('pdf._head')
<style>
    .frame { border: 6px double #7a5c3e; padding: 36px 48px; height: 440px; }
    .title { font-size: 32px; letter-spacing: 3px; color: #3d2b1f; margin: 18px 0 6px; }
    .name { font-size: 26px; font-weight: bold; border-bottom: 1px solid #555; display: inline-block; padding: 0 30px 4px; margin: 10px 0; }
    .qr { width: 90px; height: 90px; }
</style></head><body>
<div class="frame">
    <div class="c">
        <h1>{{ \App\Models\Setting::get('school_name') }}</h1>
        <div class="muted">{{ \App\Models\Setting::get('school_address') }}</div>
        <div class="title">CERTIFICATE OF COMPLETION</div>
        <div>This certifies that</div>
        <div class="name">{{ $student->full_name }}</div>
        <div>has completed all graded work in <b>{{ $class->subject->name }}</b> ({{ $class->section->name }})</div>
        <div style="margin-top:4px">with an overall score of {{ rtrim(rtrim(number_format($cert->percent, 2), '0'), '.') }}%, on {{ $cert->issued_at->format('M j, Y') }}.</div>
    </div>
    <table style="margin-top:40px">
        <tr>
            <td style="width:30%"><img class="qr" src="{{ $qr }}"><div class="muted">Serial {{ $cert->serial }}</div></td>
            <td class="c" style="vertical-align:bottom">______________________________<br>{{ $class->teacher?->name }}<br>Teacher</td>
            <td class="r muted" style="width:30%;vertical-align:bottom">Check at<br>{{ $url }}</td>
        </tr>
    </table>
</div>
</body></html>
