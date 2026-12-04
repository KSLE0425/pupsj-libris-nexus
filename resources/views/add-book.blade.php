@extends('layouts.admin')

{{-- Add Book uses the same form as Edit Book (resources/views/books/_form.blade.php). --}}
@section('content')
    @include('books._form', ['book' => null])
@endsection
