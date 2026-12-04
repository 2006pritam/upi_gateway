@extends('layouts.guest')
@section('title', 'Request an account')
@section('subtitle', 'Create your account. Access begins after admin approval and plan payment.')

@section('content')
@include('auth._clerk', ['mode' => 'signup'])
<p class="text-sm text-center text-slate-500 mt-8">Already have an account? <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-700">Log in</a></p>
@endsection
