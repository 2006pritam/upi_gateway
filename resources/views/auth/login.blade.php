@extends('layouts.guest')
@section('title', 'Welcome back')
@section('subtitle', 'Log in to your merchant dashboard.')

@section('content')
@include('auth._clerk')
@endsection
