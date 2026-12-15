@inject('formatter', 'Artwork\Modules\GeneralSettings\Services\InstanceFormatter')
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Borrowing slip') }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 13px; color: #1f2937; }
        .font-bold { font-weight: bold; }
        .text-sm { font-size: 0.875rem; }
        .mb-2 { margin-bottom: 0.5rem; }
        .mb-4 { margin-bottom: 1rem; }
        .mb-6 { margin-bottom: 1.5rem; }
        .w-full { width: 100%; }
        .border { border: 1px solid #d1d5db; }
        .border-b { border-bottom: 1px solid #d1d5db; }
        .border-t { border-top: 1px solid #d1d5db; }
        .border-collapse { border-collapse: collapse; }
        .p-2 { padding: 0.5rem; }
        .p-4 { padding: 1rem; }
        .mt-4 { margin-top: 1rem; }
        .text-left { text-align: left; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .w-1-3 { width: 33.333333%; }
        .bg-gray-100 { background-color: #f3f4f6; }
        .line { border-bottom: 1px solid #9ca3af; margin-top: 1.5rem; height: 2px; }
        .label { font-size: 0.75rem; color: #6b7280; margin-top: 0.25rem; text-align: center; }
    </style>
</head>
@php
    $pricing = $issue->pricing;
    $pricingPositions = collect($pricing['positions'] ?? [])->keyBy('article_id');
@endphp
<body class="p-4">

<div style="font-size: 11px; color: #6b7280;">
    {{ __('Created on :date by :name', ['date' => $createdAt, 'name' => $createdBy]) }}
</div>

<div class="text-center mb-6">
    <h2 class="font-bold text-xl">{{ __('Borrowing slip no.') }} {{ $issue->id }}</h2>
    <p class="text-sm">{{ __('Issued on') }}: {{ $issue->issue_date->format('d.m.Y') }} | {{ __('Return') }}: {{ $issue->return_date->format('d.m.Y') }}</p>
</div>

<div class="mb-4">
    <p class="font-bold">{{ $issue->is_rental ? __('Borrower') : __('External person/company') }}:</p>
    <p>{{ $issue->external_name }}<br>
        {{ $issue->external_address }}<br>
        {{ $issue->external_email }} | {{ $issue->external_phone }}</p>
</div>

<div class="mb-4">
    @if($issue->issuedBy)
        <p><span class="font-bold">{{ __('Handed out by') }}:</span> {{ $issue->issuedBy->full_name }}</p>
    @endif
    @if($issue->receivedBy)
        <p><span class="font-bold">{{ __('Taken back by') }}:</span> {{ $issue->receivedBy->full_name }}</p>
    @endif
</div>

@unless($issue->is_rental)
    <div class="mb-6">
        <p><span class="font-bold">{{ __('Material value') }}:</span> {{ $formatter->currency($issue->material_value) }}</p>
    </div>
@endunless

<div class="mb-6">
    <p class="font-bold mb-2">{{ __('Articles') }}:</p>
    <table class="w-full border border-collapse text-sm">
        <thead class="bg-gray-100">
        <tr>
            <th class="p-2 border-b text-left">{{ __('Article Name') }}</th>
            <th class="p-2 border-b text-left">{{ __('Category') }}</th>
            <th class="p-2 border-b text-left">{{ __('Sub-Category') }}</th>
            <th class="p-2 border-b text-left">{{ __('Quantity') }}</th>
            @if($pricing)
                <th class="p-2 border-b text-right">
                    {{ $pricing['price_mode'] === 'per_day' ? __('Price per day') : __('Unit price') }}
                </th>
                <th class="p-2 border-b text-right">{{ __('Discount') }}</th>
                <th class="p-2 border-b text-right">{{ __('Total') }}</th>
            @endif
        </tr>
        </thead>
        <tbody>
        @foreach($issue->articles as $article)
            @php($position = $pricingPositions[$article->id] ?? null)
            <tr>
                <td class="p-2 border-b">{{ $article->name }}</td>
                <td class="p-2 border-b">{{ $article->category?->name }}</td>
                <td class="p-2 border-b">{{ $article->subCategory?->name }}</td>
                <td class="p-2 border-b">{{ $article->pivot->quantity }}</td>
                @if($pricing)
                    <td class="p-2 border-b text-right">
                        {{ $position ? $formatter->currency($position['unit_price']) : '' }}
                    </td>
                    <td class="p-2 border-b text-right">
                        @if($position && $position['discount'] > 0)
                            {{ $position['discount_name'] ? $position['discount_name'] . ': ' : '' }}−{{ $formatter->currency($position['discount']) }}
                        @endif
                    </td>
                    <td class="p-2 border-b text-right">
                        {{ $position ? $formatter->currency($position['total']) : '' }}
                    </td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>

    @if($pricing)
        <table class="w-full text-sm mt-4">
            @if($pricing['price_mode'] === 'per_day')
                <tr>
                    <td class="text-right p-2">{{ __('Rental days') }}</td>
                    <td class="text-right p-2" style="width: 25%;">{{ $pricing['days'] }}</td>
                </tr>
            @endif
            @if($pricing['discount'] > 0)
                <tr>
                    <td class="text-right p-2">{{ __('Subtotal') }}</td>
                    <td class="text-right p-2" style="width: 25%;">{{ $formatter->currency($pricing['subtotal']) }}</td>
                </tr>
                <tr>
                    <td class="text-right p-2">
                        {{ __('Discount') }}{{ $pricing['discount_name'] ? ' (' . $pricing['discount_name'] . ')' : '' }}
                    </td>
                    <td class="text-right p-2" style="width: 25%;">−{{ $formatter->currency($pricing['discount']) }}</td>
                </tr>
            @endif
            @foreach($pricing['charges'] ?? [] as $charge)
                <tr>
                    <td class="text-right p-2">{{ $charge['name'] }}</td>
                    <td class="text-right p-2" style="width: 25%;">{{ $formatter->currency($charge['amount']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td class="text-right p-2 font-bold">{{ __('Rental price') }}</td>
                <td class="text-right p-2 font-bold border-t" style="width: 25%;">
                    {{ $formatter->currency($pricing['total']) }}
                </td>
            </tr>
        </table>
    @endif
</div>

@if($issue->specialItems->count())
    <div class="mb-6">
        <p class="font-bold mb-2">{{ __('Special article') }}:</p>
        <table class="w-full border border-collapse text-sm">
            <thead class="bg-gray-100">
            <tr>
                <th class="p-2 border-b text-left">Name</th>
                <th class="p-2 border-b text-left">{{ __('Category') }}</th>
                <th class="p-2 border-b text-left">{{ __('Sub-Category') }}</th>
                <th class="p-2 border-b text-left">{{ __('Quantity') }}</th>
                <th class="p-2 border-b text-left">{{ __('Description') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($issue->specialItems as $item)
                <tr>
                    <td class="p-2 border-b">{{ $item->name }}</td>
                    <td class="p-2 border-b">{{ $item->category?->name }}</td>
                    <td class="p-2 border-b">{{ $item->subCategory?->name }}</td>
                    <td class="p-2 border-b">{{ $item->quantity }}</td>
                    <td class="p-2 border-b">{{ $item->description }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

<div class="mb-6">
    <p class="font-bold mb-2">{{ __('Defects after return') }}:</p>
    <p class="text-sm">{!! nl2br(e($issue->return_remarks)) !!}</p>
</div>

<div class="mt-4 text-sm">
    <table class="w-full text-center">
        <tr>
            <td class="w-1-3">
                <div class="line"></div>
                <div class="label">{{ __('Place / date') }}</div>
            </td>
            <td class="w-1-3">
                {{-- am Bildschirm erfasste Unterschrift (einfache elektronische Unterschrift) --}}
                @if(!empty($signatureImage))
                    <img src="{{ $signatureImage }}" alt="" style="max-height: 60px; max-width: 90%;">
                    <div class="line" style="margin-top: 0;"></div>
                    <div class="label">
                        {{ __('Signature recipient') }}: {{ $issue->signed_name }},
                        {{ $issue->signed_at?->format('d.m.Y H:i') }}
                    </div>
                @else
                    <div class="line"></div>
                    <div class="label">{{ __('Signature recipient') }}</div>
                @endif
            </td>
            <td class="w-1-3">
                <div class="line"></div>
                <div class="label">{{ __('Signature of the person taking it back') }}</div>
            </td>
        </tr>
    </table>
</div>

</body>
</html>
