@extends('layouts.base')
@section('title', 'Contact us')

@section('body')
<div class="bg-slate-50">
    @include('layouts.public-nav')

    <main class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:py-16">
        <div class="max-w-xl">
            <p class="text-sm font-semibold uppercase tracking-wider text-brand-600">Helpdesk</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">Contact us</h1>
            <p class="mt-3 text-slate-600">Tell us what kind of problem you have and how to reach you.</p>
        </div>

        @if (session('status'))
            <div class="mt-8 flex items-start gap-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">
                <x-icon name="check-circle" class="w-5 h-5 text-emerald-600" /><div>{{ session('status') }}</div>
            </div>
        @endif
        @if ($errors->any())
            <div class="mt-8 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <div class="mt-8 grid items-start gap-6 lg:grid-cols-3">
            <div class="card p-5 sm:p-6 lg:col-span-2">
                @include('helpdesk._form', ['action' => route('contact.store')])
            </div>
            <div class="card p-5 sm:p-6">
                <h2 class="mb-4 font-semibold text-slate-900">Reach us directly</h2>
                @include('helpdesk._details')
                @auth
                    <a href="{{ route('helpdesk.index') }}" class="btn btn-secondary mt-5 w-full justify-center">See my requests</a>
                @endauth
            </div>
        </div>
    </main>

    @include('layouts.public-footer')
</div>
@endsection
