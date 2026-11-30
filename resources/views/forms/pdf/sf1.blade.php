<html><head><meta charset="utf-8">
<style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    @page { margin: 18px 20px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #000; }
    h1 { font-size: 11px; text-align: center; margin: 0; }
    .sub { text-align: center; font-size: 7px; margin: 0 0 6px; }
    table { width: 100%; border-collapse: collapse; }
    .head td { padding: 2px 4px; font-size: 8px; }
    .head b { border-bottom: 1px solid #000; padding: 0 6px; }
    .grid th, .grid td { border: 1px solid #000; padding: 2px; vertical-align: middle; }
    .grid th { font-size: 6.5px; text-align: center; background: #eee; }
    .c { text-align: center; }
    .sum td { border: 1px solid #000; padding: 2px 4px; }
</style></head><body>
<h1>School Form 1 (SF 1) School Register</h1>
<p class="sub">(This replaces Form 1, Master List &amp; STS Form 2-Family Background and Profile)</p>
<table class="head"><tr>
    <td>School ID <b>{{ $h['school_id'] }}</b></td><td>Region <b>{{ $h['region'] }}</b></td><td>Division <b>{{ $h['division'] }}</b></td><td>District <b>&nbsp;</b></td>
</tr><tr>
    <td>School Name <b>{{ $h['school_name'] }}</b></td><td>School Year <b>{{ $h['school_year'] }}</b></td><td>Grade Level <b>{{ $h['grade_level'] }}</b></td><td>Section <b>{{ $h['section'] }}</b></td>
</tr></table>
<table class="grid" style="margin-top:6px">
    <tr>
        <th rowspan="2">LRN</th><th rowspan="2">NAME<br>(Last Name, First Name, Middle Name)</th><th rowspan="2">Sex<br>(M/F)</th><th rowspan="2">BIRTH DATE<br>(mm/dd/yyyy)</th>
        <th rowspan="2">AGE as of 1st Friday June</th><th rowspan="2">MOTHER TONGUE</th><th rowspan="2">IP (Ethnic Group)</th><th rowspan="2">RELIGION</th>
        <th colspan="4">ADDRESS</th><th colspan="2">PARENTS</th><th colspan="2">GUARDIAN (if not parent)</th><th rowspan="2">Contact Number of Parent or Guardian</th><th rowspan="2">REMARKS</th>
    </tr>
    <tr><th>House #/ Street/ Sitio/ Purok</th><th>Barangay</th><th>Municipality/ City</th><th>Province</th><th>Father's Name</th><th>Mother's Maiden Name</th><th>Name</th><th>Relationship</th></tr>
    @foreach(['MALE' => $boys, 'FEMALE' => $girls] as $label => $group)
        @foreach($group as $r)
            <tr>
                <td>{{ $r['lrn'] }}</td><td>{{ $r['name'] }}</td><td class="c">{{ $r['sex'] }}</td><td class="c">{{ $r['birthdate'] }}</td><td class="c">{{ $r['age'] }}</td>
                <td></td><td></td><td>{{ $r['religion'] }}</td><td colspan="4">{{ $r['address'] }}</td>
                <td>{{ $r['father'] }}</td><td>{{ $r['mother'] }}</td><td>{{ $r['guardian'] }}</td><td>{{ $r['relationship'] }}</td><td>{{ $r['phone'] }}</td><td></td>
            </tr>
        @endforeach
        <tr><td></td><td><b>{{ $group->count() }}</b> &lt;=== TOTAL {{ $label }}</td><td colspan="16"></td></tr>
    @endforeach
    <tr><td></td><td><b>{{ $boys->count() + $girls->count() }}</b> &lt;=== COMBINED</td><td colspan="16"></td></tr>
</table>
<table style="margin-top:8px"><tr>
    <td style="width:55%"></td>
    <td><table class="sum"><tr><td>REGISTERED</td><td>BoSY</td></tr><tr><td>MALE</td><td class="c">{{ $boys->count() }}</td></tr><tr><td>FEMALE</td><td class="c">{{ $girls->count() }}</td></tr><tr><td>TOTAL</td><td class="c">{{ $boys->count() + $girls->count() }}</td></tr></table></td>
    <td class="c">Prepared by:<br><br><b>{{ $h['adviser'] }}</b><br>(Signature of Adviser over Printed Name)</td>
    <td class="c">Certified Correct:<br><br><b>{{ $h['school_head'] }}</b><br>(Signature of School Head over Printed Name)</td>
</tr></table>
</body></html>
