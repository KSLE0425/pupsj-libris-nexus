@extends('layouts.admin')

{{-- Edit Book: the primary book form (resources/views/books/_form.blade.php), also used by Add Book. --}}
@section('content')
    @include('books._form', ['book' => $book])
@endsection
