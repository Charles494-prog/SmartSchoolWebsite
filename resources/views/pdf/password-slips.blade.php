<html><head>@include('pdf._head')</head><body>
@foreach($slips as $slip)
    <div style="border:1px dashed #555;padding:10px;margin-bottom:10px;page-break-inside:avoid">
        <div class="c b">{{ $school }} – PORTAL SIGN-IN</div>
        <p><b>{{ $slip['user']->name }}</b> · {{ $slip['user']->roleLabel() }}@if($slip['user']->role !== 'student') of {{ $slip['student']->full_name }}@endif · {{ $slip['student']->student_no }}</p>
        <table class="grid">
            <tr><th style="width:30%">Sign-in page</th><td>{{ route('login') }}</td></tr>
            @if($slip['password'])
                <tr><th>Email</th><td>{{ $slip['user']->email }}</td></tr>
                <tr><th>Temporary password</th><td class="b" style="font-family: DejaVu Sans Mono, monospace; font-size: 13px">{{ $slip['password'] }}</td></tr>
            @else
                <tr><th>Student number</th><td>{{ $slip['student']->student_no }}</td></tr>
                <tr><th>Set-up page</th><td>{{ route('account.setup.code') }}</td></tr>
                <tr><th>Set-up code</th><td class="b" style="font-family: DejaVu Sans Mono, monospace; font-size: 13px">{{ $slip['code'] }}</td></tr>
            @endif
        </table>
        @if($slip['password'])
            <p class="muted">You must choose a new password when you first sign in. Keep this slip private, then destroy it.</p>
        @else
            <img src="{{ $slip['qr'] }}" style="width:90px;height:90px;float:right">
            <p class="muted">Scan the code, or open the set-up page and type your student number and the code, then choose your own password. Valid for {{ \App\Services\AccountSetup::DAYS }} days, once. Keep this slip private.</p>
        @endif
    </div>
@endforeach
</body></html>
