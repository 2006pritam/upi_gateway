@extends('layouts.guest')
@section('title', 'Confirm it is you')
@section('subtitle', 'Please sign in again to open this admin page.')
@section('content')
@include('auth._clerk', ['intent' => 'confirm'])
<p class="text-sm text-center text-slate-500 mt-8">
    <a href="{{ route('dashboard') }}" class="font-semibold text-brand-600 hover:text-brand-700">Back to dashboard</a>
</p>
@endsection
