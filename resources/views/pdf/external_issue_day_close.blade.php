@inject('formatter', 'Artwork\Modules\GeneralSettings\Services\InstanceFormatter')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Day close') }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 13px; color: #1f2937; padding: 1rem; }
        h1 { font-size: 20px; margin: 0 0 4px 0; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 11px; color: #6b7280; border-bottom: 1px solid #9ca3af; padding: 6px 8px; }
        td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .right { text-align: right; }
        .muted { color: #6b7280; font-size: 11px; }
        .sums { width: 50%; margin: 0 0 24px 0; }
        .sums td { border: 0; padding: 4px 8px 4px 0; }
        .total td { border-top: 2px solid #1f2937; font-weight: bold; font-size: 15px; }
    </style>
</head>
<body>
@php($methods = ['cash' => 'Cash', 'card' => 'Card', 'invoice' => 'Invoice', 'transfer' => 'Bank transfer'])

<h1>{{ __('Day close') }} {{ $formatter->date($dayClose['date']) }}</h1>
<p class="muted" style="margin: 0 0 20px 0;">
    {{ __('Created by') }}: {{ $createdBy }} · {{ $formatter->dateTime(now()) }}
</p>

<table class="sums">
    @foreach($dayClose['by_method'] as $group)
        <tr>
            <td>{{ __($methods[$group['payment_method']] ?? 'Without method') }} ({{ $group['count'] }})</td>
            <td class="right">{{ $formatter->currency($group['total']) }}</td>
        </tr>
    @endforeach
    <tr class="total">
        <td>{{ __('Total') }} ({{ count($dayClose['rows']) }})</td>
        <td class="right">{{ $formatter->currency($dayClose['total']) }}</td>
    </tr>
</table>

@if($dayClose['rows'] === [])
    <p>{{ __('No rental was marked as paid on this day.') }}</p>
@else
    <table>
        <thead>
        <tr>
            <th style="width: 12%;">{{ __('Borrowing slip no.') }}</th>
            <th style="width: 18%;">{{ __('Paid at') }}</th>
            <th>{{ __('Recipient') }}</th>
            <th style="width: 18%;">{{ __('Payment method') }}</th>
            <th class="right" style="width: 16%;">{{ __('Amount') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($dayClose['rows'] as $row)
            <tr>
                <td>{{ $row['id'] }}</td>
                <td>{{ $row['paid_at'] ? $formatter->dateTime($row['paid_at']) : '' }}</td>
                <td>
                    {{ $row['external_name'] }}
                    @if($row['name'])<br><span class="muted">{{ $row['name'] }}</span>@endif
                </td>
                <td>{{ __($methods[$row['payment_method']] ?? 'Without method') }}</td>
                <td class="right">{{ $formatter->currency($row['total']) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
</body>
</html>
