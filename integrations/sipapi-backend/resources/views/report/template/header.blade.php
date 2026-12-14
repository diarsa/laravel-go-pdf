<!DOCTYPE html>
<html>

<head>
    <meta content="text/html; charset=utf-8" http-equiv="Content-Type">
    <style></style>

    @stack('css')

    <title>{{ $title }}</title>

</head>

@php
    $isLocal = config('app.env') == 'local';
@endphp

<body>
    <header>
        <div class="header">
            @if (!empty($goPdf))
                <img src="{{ 'file://'.public_path('logo-pemprov-bali.png') }}" class="header-image" />
            @elseif (isset($isPublicPath) && !empty($isPublicPath) && $isLocal)
                <img src="{{ public_path('logo-pemprov-bali.png') }}" class="header-image" />
            @else
                <img src="{{ asset('logo-pemprov-bali.png') }}" class="header-image" />
            @endif
            <div class="header-title">
                <div class="title">PEMERINTAH PROVINSI BALI</div>
                <div class="title">DINAS PEKERJAAN UMUM, PENATAAN RUANG,</div>
                <div class="title">PERUMAHAN DAN KAWASAN PERMUKIMAN</div>
                <div class="big-title">UPTD. PENGELOLAAN AIR LIMBAH</div>
                <div class="subtitle">Jalan Melati No. 16 Telp.(0361) 225996, (0361) 2079777</div>
            </div>
        </div>
    </header>
    <div class="sub-header">
        <div class="sub-header-title">
            {{ $title }}
        </div>
        <div class="sub-header-subtitle">
            {!! $subtitle !!}
        </div>
    </div>

</body>

</html>
