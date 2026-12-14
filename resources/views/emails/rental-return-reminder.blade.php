@component('mail::message', ['url' => $shopUrl, 'page_title' => $pageTitle])
    <h1 style="margin: 5rem 0 1rem 0; font-size: 2rem;">{{ $subject }}</h1>

    <p style="font-weight: 300; margin-bottom: 1em;">{{ __('Hello,') }}</p>
    <p style="font-weight: 300; margin-bottom: 1em;">
        @if($overdue)
            {{ __('the following articles were due back on :date and have not been returned yet. Please bring them back or get in touch with us.', ['date' => $returnDate]) }}
        @else
            {{ __('this is a reminder that the following articles are due back on :date.', ['date' => $returnDate]) }}
        @endif
    </p>

    <ul style="font-weight: 300; margin: 0 0 1.5em 1.2em; padding: 0;">
        @foreach($items as $item)
            <li>{{ $item['quantity'] }} × {{ $item['name'] }}</li>
        @endforeach
    </ul>
@endcomponent
