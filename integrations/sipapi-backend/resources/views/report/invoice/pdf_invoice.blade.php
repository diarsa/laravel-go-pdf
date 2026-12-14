<!DOCTYPE html>
<html lang="en">

<head>
    <title>{{ $title }}</title>

    <style>
        body {
            margin: 0;
            font-family: 'Courier New', 'Go Mono', monospace;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.15;
            color: #000;
        }

        .header-section {
            display: inline-block;
            border-bottom: 1.5px solid #000;
            padding-bottom: 4px;
            width: 100%;
        }

        .header-top {
            display: inline-block;
            width: 91.1%;
            margin-right: auto;
        }

        .header-title {
            /* display: flex; */
            /* flex-direction: column; */
        }

        .subHeader-title {
            text-align: center;
            margin-left: 10%;
        }

        .qrcode {
            display: inline-block;
            position: relative;
            width: 8%;
        }

        .qrcode img {
            width: 100%;
            object-fit: contain;
            height: 2cm;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            line-height: 1.15;
            padding: 0px;
        }

        .page-break {
            page-break-before: always;
        }
    </style>
</head>

<body>
    @php
        use App\Helpers\GlobalHelper;

    @endphp
    @foreach ($datas as $key => $data)
        @foreach ($data['monthsNotPaid'] as $keyMonth => $item)
            <div class="header-section">
                <div class="header-top">
                    <div class="header-title">
                        DINAS PEKERJAAN UMUM DAN PENATAAN RUANG PROVINSI BALI<br>JL MELATI NO 16 TELP 0811394540, 0811394556 Fax: (0361) 225996<br>DENPASAR
                    </div>
                    <div class="subHeader-title">
                        INFORMASI TAGIHAN REKENING RETRIBUSI PENGOLAHAN LIMBAH CAIR
                    </div>
                </div>
            </div>
            <div style="margin-top: 8px;">
                <table border="0">
                    <tr>
                        <td colspan="3">Kepada Yth:</td>
                    </tr>
                    <tr>
                        <td style="width:20%;">Nama</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">{{ $data['subscriberData']->owner_name }}</td>
                    </tr>
                    <tr>
                        <td style="width:20%;">No. Sambungan</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">{{ $data['subscriberData']->no_connection }}</td>
                    </tr>
                    <tr>
                        <td style="width:20%;">Alamat</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">{{ $data['subscriberData']->building_address }}</td>
                    </tr>
                    <tr>
                        <td style="width:20%;">No Telepon / HP</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">{{ $data['subscriberData']->owner_phone_number }}</td>
                    </tr>
                    <tr>
                        <td style="width:20%;">Golongan</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">{{ $data['subscriberData']->categoryDetail->category_code }}</td>
                    </tr>
                    <tr>
                        <td colspan="3" style="padding-top: 12px; line-height:normal;">Dengan ini diberitahukan bahwa
                            tagihan
                            rekening Retribusi Pengolahan Limbah Cair
                            saudara/i sebagai berikut :</td>
                    </tr>
                    @if ($data['type'] != 'summary')
                        <tr>
                            <td style="width:20%;">Bulan Tunggakan</td>
                            <td style="width:4%;">:</td>
                            <td style="width: 76%;">{{ GlobalHelper::monthYearToIndonesian($item) }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="width:20%;">Tunggakan</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">{{ $data['type'] == 'summary' ? $data['totalMonths'] : '1' }} Bulan X
                            {{ GlobalHelper::formatNumber($data['listPrice'][$keyMonth]) }}
                        </td>
                    </tr>
                    <tr>
                        <td style="width:20%;">Denda</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">Rp. 0</td>
                    </tr>
                    <tr>
                        <td style="width:20%;">Jumlah</td>
                        <td style="width:4%;">:</td>
                        <td style="width: 76%;">Rp.
                            {{ $data['type'] == 'summary' ? GlobalHelper::formatNumber($data['totalReceivables']) : GlobalHelper::formatNumber($data['listPrice'][$keyMonth]) }}
                        </td>
                    </tr>
                    <tr>
                        <td colspan="3" style="text-align: justify; padding-top: 12px; line-height:normal;">Mohon segera dilunasi di Kantor UPTD.PAL DPUPR Bali (Jl. Melati No. 16 Denpasar), atau melalui Portal Pelanggan <a href="https://dsdp.baliprov.go.id/portal">(https://dsdp.baliprov.go.id/portal)</a>, atau bisa juga melalui Bank BPD terdekat selambat-lambatnya tanggal 25 setiap bulan. Apabila tagihan Rekening tersebut sampai akhir masa pembayaran masih belum dilunasi, akan dikenakan Denda. Demikian disampaikan dan atas kerjasamanya diucapkan terima kasih.</td>
                    </tr>
                </table>

                <table style="margin-top: 8px;">
                    <tr>
                        <td style="width:60%; vertical-align: top;">
                            <table style="width: 100%;">
                                <tr>
                                    <td>Catatan:</td>
                                </tr>
                                <tr>
                                    <td>: Informasi Pembayaran Hubungi: 0811394540, 0811394556</td>
                                </tr>
                                <tr>
                                    <td>: Informasi Pengaduan Hubungi: 0811394540, 0811394556</td>
                                </tr>
                                <tr>
                                    <td>: Jln Melati No. 16 Denpasar.</td>
                                </tr>
                                <tr>
                                    <td>: Loket Pelayanan dan Pembayaran buka pada:</td>
                                </tr>
                                <tr>
                                    <td>- pukul 08.00 wita - 15.00 wita (senin s/d kamis)</td>
                                </tr>
                                <tr>
                                    <td>- pukul 08.00 wita - 12.30 wita (jumat)</td>
                                </tr>
                                <tr>
                                    <td>: Apabila telah membayar mohon diabaikan.</td>
                                </tr>
                                <tr>
                                    <td>Suported By : BPD Bali dan UPTD Pelita</td>
                                </tr>
                            </table>
                        </td>
                        <td style="width:40%; vertical-align: top; text-align: left;">
                            <div>Denpasar, {{ GlobalHelper::dateToIndo(now()) }}</div>
                            <div>UPTD. PAL</div>
                            <div>Dinas PUPR KIM Provinsi Bali</div>
                            <div style="margin-top: 10px;">
                                <img src="{{ $data['qrcode'] }}" alt="" style="width: 2cm; height: 2cm; object-fit: contain;">
                            </div>
                            <div style="text-decoration: underline;">
                                I Putu Sujana, ST, M.SI
                            </div>
                            <div>Pembina (IV/a)</div>
                            <div>NIP. 19710215 199803 1 010</div>
                        </td>
                    </tr>
                </table>

            </div>
            @if (count($data['monthsNotPaid']) > 1 && $keyMonth < count($data['monthsNotPaid']) - 1)
                <div class="page-break"></div>
            @endif
        @endforeach
        @if ($key < count($datas) - 1)
            <div class="page-break"></div>
        @endif
    @endforeach

</body>

</html>
