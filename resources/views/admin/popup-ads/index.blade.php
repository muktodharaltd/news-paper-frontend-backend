@extends('admin.layout')

@section('title', 'Popup Ads')
@section('header_title', 'Popup Ads')

@php
    $inp = 'w-full px-4 py-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 focus:ring-1 focus:ring-indigo-500 transition-all outline-none font-normal text-slate-900 dark:text-slate-100 text-sm';
    $lbl = 'block text-sm font-normal text-slate-900 dark:text-slate-100 mb-1.5 ml-0.5';
    $hint = 'text-xs text-slate-500 dark:text-slate-400 mt-1 ml-0.5';
    $s = $settings;
    $showOn = old('show_on', $s['show_on']);
    $repeat = old('repeat_mode', $s['repeat_mode']);
    $selectedSlugs = old('category_slugs', $s['category_slugs']);
@endphp

@section('content')
<div class="py-1 w-full mx-auto space-y-6">
    <p class="text-sm text-slate-600 dark:text-slate-400">
        সাইটে ঢুকলে পেজের মাঝখানে যে বিজ্ঞাপন ভেসে ওঠে সেটা এখান থেকে ঠিক করুন। ইউজার ✕ চাপলে পরের অ্যাড আসবে।
    </p>

    @if(session('success'))
    <div class="px-4 py-2 rounded-lg bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-sm">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="px-4 py-2 rounded-lg bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-sm">
        @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
    </div>
    @endif

    {{-- ১. সেটিং --}}
    <form method="POST" action="{{ route('admin.popup-ads.settings') }}" class="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 shadow-sm p-5 space-y-5">
        @csrf
        @method('PUT')
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">সেটিং</h2>
            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" name="enabled" value="1" class="w-5 h-5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" @checked(old('enabled', $s['enabled']))>
                <span class="text-sm font-medium text-slate-900 dark:text-slate-100">পপআপ চালু</span>
            </label>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="{{ $lbl }}">কত সেকেন্ড পর দেখাবে</label>
                <input type="number" name="delay_seconds" min="0" max="300" value="{{ old('delay_seconds', $s['delay_seconds']) }}" class="{{ $inp }}">
                <p class="{{ $hint }}">০ = সাইট খোলার সাথে সাথে</p>
            </div>
            <div>
                <label class="{{ $lbl }}">এক ভিজিটে সর্বোচ্চ কয়টা অ্যাড</label>
                <input type="number" name="max_ads" min="1" max="10" value="{{ old('max_ads', $s['max_ads']) }}" class="{{ $inp }}">
                <p class="{{ $hint }}">নিচের তালিকার ক্রম অনুযায়ী প্রথম এতগুলো</p>
            </div>
            <div>
                <label class="{{ $lbl }}">✕ চাপার কত সেকেন্ড পর পরেরটা</label>
                <input type="number" name="gap_seconds" min="0" max="60" value="{{ old('gap_seconds', $s['gap_seconds']) }}" class="{{ $inp }}">
                <p class="{{ $hint }}">০ = সাথে সাথে</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="{{ $lbl }}">আবার কখন দেখাবে</label>
                <select name="repeat_mode" id="popup_repeat_mode" class="{{ $inp }}">
                    <option value="always" @selected($repeat === 'always')>প্রতিবার পেজ খুললে</option>
                    <option value="session" @selected($repeat === 'session')>ব্রাউজার খোলা থাকা পর্যন্ত একবার</option>
                    <option value="hours" @selected($repeat === 'hours')>প্রতি কয়েক ঘণ্টায় একবার</option>
                </select>
            </div>
            <div id="popup_repeat_hours_box" class="{{ $repeat === 'hours' ? '' : 'hidden' }}">
                <label class="{{ $lbl }}">কত ঘণ্টা পর আবার</label>
                <input type="number" name="repeat_hours" min="1" max="720" value="{{ old('repeat_hours', $s['repeat_hours']) }}" class="{{ $inp }}">
                <p class="{{ $hint }}">ইউজার সব অ্যাড দেখা/বন্ধ করার পর থেকে গোনা শুরু</p>
            </div>
        </div>

        <div>
            <label class="{{ $lbl }}">কোন পেজে দেখাবে</label>
            <select name="show_on" id="popup_show_on" class="{{ $inp }} sm:max-w-sm">
                <option value="home" @selected($showOn === 'home')>শুধু হোম পেজ</option>
                <option value="all" @selected($showOn === 'all')>সব পেজ</option>
                <option value="custom" @selected($showOn === 'custom')>বেছে নেওয়া পেজ</option>
            </select>
            <div id="popup_custom_box" class="mt-3 rounded-lg border border-slate-200 dark:border-slate-800 p-4 space-y-3 {{ $showOn === 'custom' ? '' : 'hidden' }}">
                <label class="flex items-center gap-2 text-sm text-slate-900 dark:text-slate-100">
                    <input type="checkbox" name="on_home" value="1" class="w-4 h-4 rounded border-slate-300 text-indigo-600" @checked(old('on_home', $s['on_home']))> হোম পেজ
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-900 dark:text-slate-100">
                    <input type="checkbox" name="on_posts" value="1" class="w-4 h-4 rounded border-slate-300 text-indigo-600" @checked(old('on_posts', $s['on_posts']))> সব পোস্টের বিস্তারিত পেজ
                </label>
                <div>
                    <p class="text-sm text-slate-900 dark:text-slate-100 mb-2">ক্যাটাগরি পেজ <span class="text-xs text-slate-500">(প্যারেন্ট বাছলে তার সাব-ক্যাটাগরি পেজেও দেখাবে)</span></p>
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-x-4 gap-y-1.5 max-h-64 overflow-y-auto pr-1">
                        @foreach($categories as $cat)
                            <label class="flex items-center gap-2 text-sm text-slate-800 dark:text-slate-200 font-medium">
                                <input type="checkbox" name="category_slugs[]" value="{{ $cat->slug }}" class="w-4 h-4 rounded border-slate-300 text-indigo-600" @checked(in_array($cat->slug, (array) $selectedSlugs, true))> {{ $cat->name }}
                            </label>
                            @foreach($cat->children as $child)
                                <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400 pl-4">
                                    <input type="checkbox" name="category_slugs[]" value="{{ $child->slug }}" class="w-4 h-4 rounded border-slate-300 text-indigo-600" @checked(in_array($child->slug, (array) $selectedSlugs, true))> {{ $child->name }}
                                </label>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div>
            <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition-colors">সেটিং সেভ করুন</button>
        </div>
    </form>

    {{-- ২. অ্যাড তালিকা --}}
    <div class="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-200 dark:border-slate-800">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">অ্যাড তালিকা</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">উপর থেকে নিচের ক্রমে দেখানো হবে। ক্রম বদলাতে ↑ ↓ চাপুন।</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-slate-50 dark:bg-slate-900/50">
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-900 dark:text-slate-100">
                        <th class="py-3 px-4 w-20 text-center">ক্রম</th>
                        <th class="py-3 px-4">ছবি</th>
                        <th class="py-3 px-4">নাম / লিংক</th>
                        <th class="py-3 px-4">সময়</th>
                        <th class="py-3 px-4 text-center">View / Click</th>
                        <th class="py-3 px-4 text-center">অবস্থা</th>
                        <th class="py-3 px-4 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                    @forelse($ads as $ad)
                    <tr>
                        <td class="py-3 px-4 text-center whitespace-nowrap">
                            <form method="POST" action="{{ route('admin.popup-ads.move', $ad->id) }}" class="inline">@csrf<input type="hidden" name="direction" value="up"><button type="submit" @disabled($loop->first) class="px-1.5 text-slate-500 hover:text-indigo-600 disabled:opacity-30" title="উপরে">↑</button></form>
                            <span class="font-medium text-slate-900 dark:text-slate-100">{{ $loop->iteration }}</span>
                            <form method="POST" action="{{ route('admin.popup-ads.move', $ad->id) }}" class="inline">@csrf<input type="hidden" name="direction" value="down"><button type="submit" @disabled($loop->last) class="px-1.5 text-slate-500 hover:text-indigo-600 disabled:opacity-30" title="নিচে">↓</button></form>
                        </td>
                        <td class="py-3 px-4">
                            <img src="{{ asset($ad->image) }}" alt="" class="h-16 w-auto max-w-[110px] rounded border border-slate-200 dark:border-slate-700 object-contain bg-slate-50" loading="lazy">
                        </td>
                        <td class="py-3 px-4 max-w-[260px]">
                            <div class="font-medium text-slate-900 dark:text-slate-100 truncate">{{ $ad->name }}</div>
                            <div class="text-xs text-slate-500 truncate">{{ $ad->link ?: 'লিংক নেই' }}</div>
                            @if($ad->image_mobile)<div class="text-xs text-slate-500">মোবাইল ছবি আছে</div>@endif
                        </td>
                        <td class="py-3 px-4 text-xs text-slate-600 dark:text-slate-400 whitespace-nowrap">
                            {{ $ad->starts_at ? $ad->starts_at->format('d M Y, H:i') : 'এখনই' }}<br>
                            → {{ $ad->ends_at ? $ad->ends_at->format('d M Y, H:i') : 'শেষ নেই' }}
                        </td>
                        <td class="py-3 px-4 text-center text-xs text-slate-700 dark:text-slate-300">{{ number_format($ad->views_count) }} / {{ number_format($ad->clicks_count) }}</td>
                        <td class="py-3 px-4 text-center">
                            <form method="POST" action="{{ route('admin.popup-ads.toggle', $ad->id) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1 rounded-full text-xs font-medium {{ $ad->isLive() ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400' }}" title="চালু/বন্ধ করুন">
                                    {{ ! $ad->is_active ? 'বন্ধ' : ($ad->isLive() ? 'চালু' : 'সময়ের বাইরে') }}
                                </button>
                            </form>
                        </td>
                        <td class="py-3 px-4 text-right whitespace-nowrap">
                            <a href="{{ route('admin.popup-ads.edit', $ad->id) }}" class="text-indigo-600 hover:underline text-sm mr-3">Edit</a>
                            <form method="POST" action="{{ route('admin.popup-ads.destroy', $ad->id) }}" class="inline" onsubmit="return confirm('এই অ্যাড মুছে ফেলবেন?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-rose-600 hover:underline text-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-400 text-sm">এখনো কোনো পপআপ অ্যাড নেই। নিচে থেকে যোগ করুন।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ৩. নতুন অ্যাড --}}
    <form method="POST" action="{{ route('admin.popup-ads.store') }}" enctype="multipart/form-data" class="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 shadow-sm p-5 space-y-4">
        @csrf
        <h2 class="text-base font-semibold text-slate-900 dark:text-white">নতুন অ্যাড যোগ করুন</h2>
        @include('admin.popup-ads.partials.ad-fields', ['ad' => null, 'inp' => $inp, 'lbl' => $lbl, 'hint' => $hint])
        <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition-colors">অ্যাড যোগ করুন</button>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var repeat = document.getElementById('popup_repeat_mode');
    var hours = document.getElementById('popup_repeat_hours_box');
    var showOn = document.getElementById('popup_show_on');
    var custom = document.getElementById('popup_custom_box');
    if (repeat && hours) repeat.addEventListener('change', function () { hours.classList.toggle('hidden', repeat.value !== 'hours'); });
    if (showOn && custom) showOn.addEventListener('change', function () { custom.classList.toggle('hidden', showOn.value !== 'custom'); });
})();
</script>
@endpush
