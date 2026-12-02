{{-- Stand-alone forms the gateway "Test connection" / "Connect webhook" buttons submit (form="…"), so the buttons can sit inside another form. --}}
@foreach(['paymongo', 'paypal'] as $p)
    <form id="gw-{{ $p }}-test" method="post" action="{{ route($p.'.test') }}" class="hidden">@csrf</form>
    <form id="gw-{{ $p }}-webhook" method="post" action="{{ route($p.'.webhook.register') }}" class="hidden">@csrf</form>
@endforeach
