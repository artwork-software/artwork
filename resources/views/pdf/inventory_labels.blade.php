@php
    $pageWidth = $isSheet ? 210 : $layout['label_width_mm'];
    $pageHeight = $isSheet ? 297 : $layout['label_height_mm'];
    $codeSize = max(6, min($layout['label_height_mm'] - 4, $layout['label_width_mm'] * 0.45));
    $hasText = $layout['show_name'] || $layout['show_inventory_number'];
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Inventory labels') }}</title>
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; color: #000; }
        .page {
            position: relative;
            width: {{ $pageWidth }}mm;
            height: {{ $pageHeight }}mm;
            overflow: hidden;
            page-break-after: always;
        }
        .page:last-child { page-break-after: auto; }
        .label {
            position: absolute;
            width: {{ $layout['label_width_mm'] }}mm;
            height: {{ $layout['label_height_mm'] }}mm;
            padding: 2mm;
            overflow: hidden;
        }
        .label table { width: 100%; height: 100%; border-collapse: collapse; table-layout: fixed; }
        .label td { vertical-align: middle; padding: 0; }
        .code { width: {{ $codeSize }}mm; }
        .code img { display: block; width: {{ $codeSize }}mm; height: {{ $codeSize }}mm; }
        .text { padding-left: 2mm !important; font-size: 7pt; line-height: 1.25; word-wrap: break-word; }
        .name { font-weight: bold; }
        .value { font-size: 6pt; letter-spacing: 0.3pt; }
    </style>
</head>
<body>
@foreach ($pages as $labels)
    <div class="page">
        @foreach ($labels as $index => $label)
            @php
                $column = $isSheet ? $index % $layout['columns'] : 0;
                $row = $isSheet ? intdiv($index, $layout['columns']) : 0;
                $left = $isSheet
                    ? $layout['page_margin_left_mm'] + $column * ($layout['label_width_mm'] + $layout['gap_x_mm'])
                    : 0;
                $top = $isSheet
                    ? $layout['page_margin_top_mm'] + $row * ($layout['label_height_mm'] + $layout['gap_y_mm'])
                    : 0;
            @endphp
            <div class="label" style="left: {{ $left }}mm; top: {{ $top }}mm;">
                <table>
                    <tr>
                        <td class="code"><img src="{{ $label['image'] }}" alt=""></td>
                        @if ($hasText)
                            <td class="text">
                                @if ($layout['show_name'])
                                    <div class="name">{{ $label['name'] }}</div>
                                @endif
                                @if ($layout['show_inventory_number'])
                                    <div>{{ $label['inventory_number'] }}</div>
                                @endif
                                <div class="value">{{ $label['value'] }}</div>
                            </td>
                        @endif
                    </tr>
                </table>
            </div>
        @endforeach
    </div>
@endforeach
</body>
</html>
