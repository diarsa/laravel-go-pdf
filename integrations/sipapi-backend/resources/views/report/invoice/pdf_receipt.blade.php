@extends('report.template.pdf')
@section('title')
    {{ $title }}
@endsection
@php
    use App\Helpers\GlobalHelper;
@endphp

@push('css')
    <style>
        table {
            width: 100%;
            border: none;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.4;
            color: #000;
        }

        td {
            border: none;
            font-size: 15px;
        }

        tr {
            border: none;
        }

        td:last-child {
            border: none;
        }

        .table-tagihan {
            width: 80%;
            border: none;
            padding-top: 16px;
        }

        .table-tagihan td {
            border-bottom: 1.5px solid #000;
            border-left: 1.5px solid #000;
        }

        .table-tagihan td:last-child {
            border-right: 1.5px solid #000;
        }

        .table-tagihan tr td {
            padding: 0px 10px;
        }

        .table-tagihan thead td {
            text-align: center;
            border-top: 1.5px solid #000;
        }

        .table-tagihan thead {
            border-right: 1.5px solid #000;
        }

        .page-break {
            page-break-before: always;
        }
    </style>
@endpush

@section('content')
    @foreach ($datas as $key => $data)
        @if ($data['subscriberData'] == null)
            @continue
        @endif
        @if ($data['subscriberData']?->invoiceSubscriber == null || count($data['subscriberData']?->invoiceSubscriber) == 0)
            @continue
        @endif
        <table cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td style="width:20%;">Telah diterima dari</td>
                <td style="width:3%;">:</td>
                <td style="width:57%;">{{ $data['subscriberData']?->invoiceSubscriber[0]?->subscriber_name ?? '' }}</td>
                <td rowspan="4" style="width:20%;"><img src="{{ $data['qrcode'] }}" style="width:2.5cm; height:2.5cm; object-fit:contain;"
                        alt=""></td>
            </tr>
            <tr>
                <td style="width:20%;">No sambungan :</td>
                <td style="width:3%;">:</td>
                <td style="width:57%;">{{ $data['subscriberData']?->invoiceSubscriber[0]?->no_connection ?? '' }}</td>
                <td></td>
            </tr>
            <tr>
                <td style="width:20%;">Kategori</td>
                <td style="width:3%;">:</td>
                <td style="width:57%;">
                    {{ $data['subscriberData']?->invoiceSubscriber[0] != null ? $data['subscriberData']?->categoryDetail?->category_name ?? '' : '' }}
                </td>
                <td></td>
            </tr>
            <tr>
                <td style="width:20%;">Alamat</td>
                <td style="width:3%;">:</td>
                <td style="width:57%;">
                    {{ $data['subscriberData']?->invoiceSubscriber[0] != null ? $data['subscriberData']?->building_address ?? '' : '' }}
                </td>
                <td></td>
            </tr>
            <tr>
                <td style="width:20%;">Uang sebesar</td>
                <td style="width:3%;">:</td>
                <td style="width:57%; font-size:18px;">
                    <b>{{ $data['subscriberData']?->invoiceSubscriber[0] != null ? 'Rp. ' . GlobalHelper::formatNumber($data['totalBill']) : '' }}</b>
                </td>
                <td></td>
            </tr>
            <tr>
                <td style="width:20%; vertical-align:top;">Untuk Pembayaran</td>
                <td style="width:3%; vertical-align:top;">:</td>
                <td style="width:65%;">
                    <table class="table-tagihan" cellpadding="0" cellspacing="0">
                        <thead>
                            <tr>
                                <td>NO</td>
                                <td>BULAN</td>
                                <td>TAHUN</td>
                                <td>TAGIHAN</td>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($data['subscriberData']?->invoiceSubscriber != null)
                                @foreach ($data['subscriberData']?->invoiceSubscriber as $item)
                                    <tr>
                                        <td style="text-align: center;">{{ $loop->iteration }}</td>
                                        <td style="text-align: center;">{{ GlobalHelper::getMonthName($item->month) }}</td>
                                        <td style="text-align: center;">{{ $item->year }}</td>
                                        <td style="text-align: right;">Rp.{{ GlobalHelper::formatNumber($item->bill) }}
                                        </td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td colspan="4" style="text-align: center;">Data tidak ditemukan</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </td>
                <td></td>
            </tr>
        </table>

        <table style="margin-top:24px;">
            <tr>
                <td style="width:70%;"></td>
                <td style="text-align:center;">Denpasar, {{ GlobalHelper::dateToIndo(now()) }}</td>
            </tr>
            <tr>
                <td style="width:70%;"></td>
                <td style="text-align:center;">Yang Menerima</td>
            </tr>
            <tr>
                <td style="width:70%;"></td>
                <td style="text-align:center; height:100px;"></td>
            </tr>
            <tr>
                <td style="width:70%;"></td>
                <td style="text-align:center;">{{ $data['subscriberData']?->invoiceSubscriber[0]?->user?->name ?? '' }}
                </td>
            </tr>
        </table>
        @if ($key < count($datas) - 1)
            <div class="page-break"></div>
            @include('report.template.header', ['title' => $title, 'subtitle' => $subtitle])
        @endif
    @endforeach
@endsection
