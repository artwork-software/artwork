@inject('formatter', 'Artwork\Modules\GeneralSettings\Services\InstanceFormatter')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Statement') }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 13px; color: #1f2937; padding: 1rem; }
        h1 { font-size: 20px; margin: 0 0 4px 0; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 11px; color: #6b7280; border-bottom: 1px solid #9ca3af; padding: 6px 8px; }
        td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .right { text-align: right; }
        .muted { color: #6b7280; font-size: 11px; }
        .sender { font-size: 11px; color: #6b7280; margin-bottom: 28px; }
        .recipient { margin-bottom: 28px; line-height: 1.5; }
        .meta td { border: 0; padding: 2px 8px 2px 0; }
        .sums td { border: 0; padding: 4px 8px; }
        .total td { border-top: 2px solid #1f2937; font-weight: bold; font-size: 15px; }
        .note { margin-top: 24px; white-space: pre-line; }
    </style>
</head>
<body>
@php($pricing = $issue->pricing)
@php($positions = collect($pricing['positions'] ?? [])->keyBy('article_id'))
@php($perDay = ($pricing['price_mode'] ?? 'flat') === 'per_day')

<div class="sender">
    {{ implode(' · ', array_filter([$sender['name'], $sender['street'], trim($sender['zip_code'] . ' ' . $sender['city']), $sender['email']])) }}
</div>

<div class="recipient">
    <strong>{{ $issue->external_name }}</strong><br>
    @if($issue->external_address){!! nl2br(e($issue->external_address)) !!}<br>@endif
    @if($issue->external_email){{ $issue->external_email }}@endif
</div>

<h1>{{ __('Statement') }}</h1>
<table class="meta" style="width: auto; margin-bottom: 20px;">
    <tr><td class="muted">{{ __('Borrowing slip no.') }}</td><td>{{ $issue->id }}</td></tr>
    <tr><td class="muted">{{ __('Date') }}</td><td>{{ $formatter->date(now()) }}</td></tr>
    <tr>
        <td class="muted">{{ __('Rental period') }}</td>
        <td>
            {{ $formatter->date($issue->issue_date) }} – {{ $formatter->date($issue->return_date) }}
            @if($perDay) ({{ __('Rental days') }}: {{ $pricing['days'] }}) @endif
        </td>
    </tr>
    @if($issue->name)<tr><td class="muted">{{ __('Name') }}</td><td>{{ $issue->name }}</td></tr>@endif
</table>

<table>
    <thead>
    <tr>
        <th style="width: 6%;">{{ __('Pos.') }}</th>
        <th>{{ __('Article Name') }}</th>
        <th class="right" style="width: 10%;">{{ __('Quantity') }}</th>
        <th class="right" style="width: 18%;">{{ $perDay ? __('Price per day') : __('Unit price') }}</th>
        <th class="right" style="width: 18%;">{{ __('Discount') }}</th>
        <th class="right" style="width: 18%;">{{ __('Total') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($issue->articles as $index => $article)
        @php($position = $positions->get($article->id))
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>
                {{ $article->name }}
                @if($article->inventory_number)<br><span class="muted">{{ $article->inventory_number }}</span>@endif
            </td>
            <td class="right">{{ $position['quantity'] ?? $article->pivot->quantity }}</td>
            <td class="right">{{ $position ? $formatter->currency($position['unit_price']) : '' }}</td>
            <td class="right">
                @if($position && $position['discount'] > 0)
                    {{ $position['discount_name'] ? $position['discount_name'] . ': ' : '' }}−{{ $formatter->currency($position['discount']) }}
                @endif
            </td>
            <td class="right">{{ $position ? $formatter->currency($position['total']) : '' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="sums" style="margin-top: 12px;">
    @if(($pricing['discount'] ?? 0) > 0 || !empty($pricing['charges']))
        <tr>
            <td class="right">{{ __('Subtotal') }}</td>
            <td class="right" style="width: 22%;">{{ $formatter->currency($pricing['subtotal']) }}</td>
        </tr>
    @endif
    @if(($pricing['discount'] ?? 0) > 0)
        <tr>
            <td class="right">{{ __('Discount') }}{{ $pricing['discount_name'] ? ' (' . $pricing['discount_name'] . ')' : '' }}</td>
            <td class="right" style="width: 22%;">−{{ $formatter->currency($pricing['discount']) }}</td>
        </tr>
    @endif
    @foreach($pricing['charges'] ?? [] as $charge)
        <tr>
            <td class="right">{{ $charge['name'] }}</td>
            <td class="right" style="width: 22%;">{{ $formatter->currency($charge['amount']) }}</td>
        </tr>
    @endforeach
    <tr class="total">
        <td class="right">{{ __('Amount due') }}</td>
        <td class="right" style="width: 22%;">{{ $formatter->currency($pricing['total'] ?? 0) }}</td>
    </tr>
</table>

@if(($showPayment ?? false) && $issue->paid_at)
    <p style="margin-top: 16px; font-weight: bold;">
        {{ __('Paid on :date', ['date' => $formatter->date($issue->paid_at)]) }}@if($issue->payment_method) ({{ __(['cash' => 'Cash', 'card' => 'Card', 'invoice' => 'Invoice', 'transfer' => 'Bank transfer'][$issue->payment_method] ?? $issue->payment_method) }})@endif
    </p>
    {{-- seit dem Vermerk hat sich die Summe geändert: Gebühr nach der Zahlung oder frühere Rückgabe --}}
    @if($issue->payment_open !== null)
        <p style="margin-top: 4px;">
            {{ __('Paid amount') }}: {{ $formatter->currency((float) $issue->paid_amount) }}.
            <strong>{{ __($issue->payment_open > 0 ? 'Still to pay' : 'Credit') }}: {{ $formatter->currency(abs($issue->payment_open)) }}</strong>
        </p>
    @endif
@endif

@if($note)
    <p class="note">{{ $note }}</p>
@endif
</body>
</html>
