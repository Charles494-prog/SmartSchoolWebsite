<html><head>@include('pdf._head')</head><body>
@foreach($slips as $slip)
    <div style="border:1px dashed #555;padding:10px;margin-bottom:10px;page-break-inside:avoid">
        <div class="c b">{{ $school }} – PORTAL SIGN-IN</div>
        <p><b>{{ $slip['user']->name }}</b> · {{ $slip['user']->roleLabel() }}@if($slip['user']->role !== 'student') of {{ $slip['student']->full_name }}@endif · {{ $slip['student']->student_no }}</p>
        <table class="grid">
            <tr><th style="width:30%">Sign-in page</th><td>{{ route('login') }}</td></tr>
            <tr><th>Email</th><td>{{ $slip['user']->email }}</td></tr>
            <tr><th>Temporary password</th><td class="b" style="font-family: DejaVu Sans Mono, monospace; font-size: 13px">{{ $slip['password'] }}</td></tr>
        </table>
        <p class="muted">You must choose a new password when you first sign in. Keep this slip private, then destroy it.</p>
    </div>
@endforeach
</body></html>
