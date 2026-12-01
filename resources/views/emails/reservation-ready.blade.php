@component('mail::message')
# Your Reserved Book is Now Available

Dear {{ $reservation->reserver_name }},

The book **"{{ $book->title }}"** that you reserved is now available for borrowing.
Please visit the library to pick it up.
@if($reservation->expires_at)

It is held for you until **{{ $reservation->expires_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}**. After that, the reservation expires and the book is released to other patrons.
@endif

@component('mail::button', ['url' => url('/login')])
Log in to your account
@endcomponent

Thank you,<br>
PUPSJ Libris
@endcomponent