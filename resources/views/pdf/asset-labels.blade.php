<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4 portrait;
            margin: 6mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #000;
            margin: 0;
            padding: 0;
        }
        table.sheet {
            width: 100%;
            border-collapse: separate;
            border-spacing: 2mm 2mm;
            page-break-inside: auto;
        }
        table.sheet tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }
        td.cell {
            width: {{ 100 / $dims['per_row'] }}%;
            vertical-align: top;
            padding: 0;
            page-break-inside: avoid;
        }

        .cut-guide {
            width: {{ $dims['width'] }}mm;
            border: 0.2mm dashed #999;
            padding: 0.8mm;
            display: block;
            page-break-inside: avoid;
        }

        table.label {
            width: {{ $dims['width'] }}mm;
            height: {{ $dims['height'] }}mm;
            border: 0.35mm solid #000;
            border-collapse: collapse;
            table-layout: fixed;
            page-break-inside: avoid;
        }
        table.label > tbody > tr > td,
        table.label > tr > td {
            padding: 0;
            vertical-align: middle;
        }

        .logo-col {
            width: {{ $dims['logo_pct'] }}%;
            height: {{ $dims['height'] }}mm;
            text-align: center;
            vertical-align: middle;
            border-right: 0.35mm solid #000;
            padding: 0.5mm 0.5mm;
        }
        .logo-col img {
            height: {{ $dims['logo_height'] }}mm;
            width: auto;
            display: block;
            margin: 0 auto;
        }
        .brand-text {
            margin-top: 0.6mm;
            font-size: {{ $dims['brand_font'] }}pt;
            font-weight: bold;
            letter-spacing: 0.4pt;
            line-height: 1;
            color: #000;
        }

        .info-col {
            width: {{ $dims['info_pct'] }}%;
            height: {{ $dims['height'] }}mm;
            padding: 0;
            vertical-align: top;
        }
        .info-table {
            width: 100%;
            height: {{ $dims['height'] }}mm;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .info-table tr.header-tr,
        .info-table tr.header-tr td {
            height: {{ $dims['header_height'] }}mm;
        }
        .info-table td.header-row {
            text-align: center;
            vertical-align: middle;
            font-size: {{ $dims['header_font'] }}pt;
            font-weight: bold;
            letter-spacing: 0.2pt;
            line-height: 1.1;
            border-bottom: 0.35mm solid #000;
            padding: 0 1mm;
        }
        .info-table tr.body-tr,
        .info-table tr.body-tr td.body-row {
            height: {{ $dims['body_height'] }}mm;
            vertical-align: middle;
            padding: 0.3mm 1.2mm;
        }

        table.kv-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.kv-table td {
            font-size: {{ $dims['body_font'] }}pt;
            line-height: 1.22;
            vertical-align: top;
            padding: {{ $dims['kv_pad'] }}mm 0;
            border: none;
        }
        table.kv-table td.kv-label {
            width: {{ $dims['label_pct'] }}%;
            white-space: nowrap;
        }
        table.kv-table td.kv-colon {
            width: {{ $dims['colon_pct'] }}%;
            text-align: center;
        }
        table.kv-table td.kv-value {
            width: {{ $dims['value_pct'] }}%;
            word-wrap: break-word;
            word-break: break-word;
        }

        .qr-col {
            width: {{ $dims['qr_pct'] }}%;
            height: {{ $dims['height'] }}mm;
            text-align: center;
            vertical-align: middle;
            border-left: 0.35mm solid #000;
            padding: 0;
        }
        .qr-col img {
            width: {{ $dims['qr'] }}mm;
            height: {{ $dims['qr'] }}mm;
            display: block;
            margin: 0 auto;
        }
    </style>
</head>
<body>
<table class="sheet">
    @foreach ($rows as $row)
        <tr>
            @foreach ($row as $label)
                <td class="cell">
                    <div class="cut-guide">
                        <table class="label">
                            <colgroup>
                                <col style="width: {{ $dims['logo_pct'] }}%;">
                                <col style="width: {{ $dims['info_pct'] }}%;">
                                <col style="width: {{ $dims['qr_pct'] }}%;">
                            </colgroup>
                            <tr>
                                <td class="logo-col">
                                    @if ($logo)
                                        <img src="{{ $logo }}" alt="Logo SIBIMA">
                                    @endif
                                    <div class="brand-text">SIBIMA</div>
                                </td>
                                <td class="info-col">
                                    <table class="info-table">
                                        <tr class="header-tr">
                                            <td class="header-row">INFORMASI DATA ASET</td>
                                        </tr>
                                        <tr class="body-tr">
                                            <td class="body-row">
                                                <table class="kv-table">
                                                    <colgroup>
                                                        <col style="width: {{ $dims['label_pct'] }}%;">
                                                        <col style="width: {{ $dims['colon_pct'] }}%;">
                                                        <col style="width: {{ $dims['value_pct'] }}%;">
                                                    </colgroup>
                                                    <tr>
                                                        <td class="kv-label">Kode Barang</td>
                                                        <td class="kv-colon">:</td>
                                                        <td class="kv-value">{{ $label['kode'] }}</td>
                                                    </tr>
                                                    <tr>
                                                        <td class="kv-label">Nama Barang</td>
                                                        <td class="kv-colon">:</td>
                                                        <td class="kv-value">{{ $label['name'] }}</td>
                                                    </tr>
                                                    <tr>
                                                        <td class="kv-label">Tahun</td>
                                                        <td class="kv-colon">:</td>
                                                        <td class="kv-value">{{ $label['tahun'] }}</td>
                                                    </tr>
                                                    <tr>
                                                        <td class="kv-label">Nilai Aset</td>
                                                        <td class="kv-colon">:</td>
                                                        <td class="kv-value">{{ $label['nilai'] }}</td>
                                                    </tr>
                                                </table>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                <td class="qr-col">
                                    <img src="{{ $label['qr'] }}" alt="QR Code Aset {{ $label['kode'] }}">
                                </td>
                            </tr>
                        </table>
                    </div>
                </td>
            @endforeach
            @for ($i = $row->count(); $i < $dims['per_row']; $i++)
                <td class="cell"></td>
            @endfor
        </tr>
    @endforeach
</table>
</body>
</html>
