<html><head><meta charset="utf-8">
<style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    @page { margin: 18px 20px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #000; }
    h1 { font-size: 11px; text-align: center; margin: 0; }
    .sub { text-align: center; font-size: 7px; margin: 0 0 6px; }
    table { width: 100%; border-collapse: collapse; }
    .head td { padding: 2px 4px; font-size: 8px; }
    .head b { border-bottom: 1px solid #000; padding: 0 6px; }
    .grid { margin-top: 6px; }
    .grid th, .grid td { border: 1px solid #000; padding: 2px; vertical-align: middle; }
    .grid th { font-size: 6.5px; text-align: center; background: #eee; }
    .c { text-align: center; }
    .sign { margin-top: 10px; }
    .sign td { text-align: center; padding-top: 6px; }
</style></head><body>
<h1>School Form 3 (SF3) Books Issued and Returned</h1>
<p class="sub">(This replaces Form 3 &amp; STS Form 1-2)</p>
<table class="head"><tr>
    <td>School ID <b>{{ $h['school_id'] }}</b></td><td>Region <b>{{ $h['region'] }}</b></td><td>Division <b>{{ $h['division'] }}</b></td><td>District <b>{{ $h['district'] ?: ' ' }}</b></td>
</tr><tr>
    <td>School Name <b>{{ $h['school_name'] }}</b></td><td>School Year <b>{{ $h['school_year'] }}</b></td><td>Grade Level <b>{{ $h['grade_level'] }}</b></td><td>Section <b>{{ $h['section'] }}</b></td>
</tr></table>
<table class="grid">
    <tr>
        <th rowspan="2">No.</th><th rowspan="2">LEARNER'S NAME<br>(Last Name, First Name, Middle Name)</th>
        @forelse($books as $b)<th colspan="2">{{ $b->title }}</th>@empty<th colspan="2">No books issued this school year</th>@endforelse
        <th rowspan="2">REMARKS / ACTION TAKEN</th>
    </tr>
    <tr>@for($i = 0; $i < max(1, $books->count()); $i++)<th>Date Issued</th><th>Date Returned</th>@endfor</tr>
    @foreach(['MALE' => $boys, 'FEMALE' => $girls] as $label => $group)
        <tr><td colspan="{{ 3 + 2 * max(1, $books->count()) }}"><b>{{ $label }}</b></td></tr>
        @foreach($group as $i => $r)
            <tr>
                <td class="c">{{ $i + 1 }}</td><td>{{ $r['name'] }}</td>
                @if($books->isEmpty())<td></td><td></td>@endif
                @foreach($r['cells'] as $cell)<td class="c">{{ $cell['issued'] ?? '' }}</td><td class="c">{{ $cell['returned'] ?? '' }}</td>@endforeach
                <td>{{ $r['remarks'] }}</td>
            </tr>
        @endforeach
        <tr><td></td><td><b>{{ $group->count() }}</b> &lt;=== TOTAL {{ $label }}</td><td colspan="{{ 1 + 2 * max(1, $books->count()) }}"></td></tr>
    @endforeach
</table>
<table class="sign"><tr>
    <td>Prepared by:<br><br><b>{{ $h['adviser'] }}</b><br>(Signature of Adviser over Printed Name)</td>
    <td>Certified Correct:<br><br><b>{{ $h['school_head'] }}</b><br>(Signature of School Head over Printed Name)</td>
</tr></table>
</body></html>
