@extends('admin.layout')

@section('title', 'Edit Popup Ad')
@section('header_title', 'Popup Ad Edit')

@php
    $inp = 'w-full px-4 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 focus:ring-1 focus:ring-indigo-500 transition-all outline-none font-normal text-slate-900 dark:text-slate-100 text-sm';
    $lbl = 'block text-sm font-normal text-slate-900 dark:text-slate-100 mb-1.5 ml-0.5';
    $hint = 'text-xs text-slate-500 dark:text-slate-400 mt-1 ml-0.5';
@endphp

@section('content')
<div class="py-1 w-full mx-auto space-y-4">
    <a href="{{ route('admin.popup-ads.index') }}" class="text-sm text-indigo-600 hover:underline">← সব পপআপ অ্যাড</a>
    @if($errors->any())
    <div class="px-4 py-2 rounded-lg bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-sm">
        @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
    </div>
    @endif
    <form method="POST" action="{{ route('admin.popup-ads.update', $ad->id) }}" enctype="multipart/form-data" class="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 shadow-sm p-5 space-y-4">
        @csrf
        @method('PUT')
        @include('admin.popup-ads.partials.ad-fields', ['ad' => $ad, 'inp' => $inp, 'lbl' => $lbl, 'hint' => $hint])
        <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition-colors">সেভ করুন</button>
    </form>
</div>
@endsection
