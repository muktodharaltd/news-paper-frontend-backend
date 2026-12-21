@php
    $dt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('Y-m-d\TH:i') : '';
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div>
        <label class="{{ $lbl }}">অ্যাডের নাম <span class="text-xs text-slate-500">(শুধু আপনার চেনার জন্য)</span></label>
        <input type="text" name="name" maxlength="150" required value="{{ old('name', $ad?->name) }}" class="{{ $inp }}" placeholder="যেমন: ঈদ অফার">
    </div>
    <div>
        <label class="{{ $lbl }}">ক্লিক করলে কোথায় যাবে <span class="text-xs text-slate-500">(ঐচ্ছিক)</span></label>
        <input type="url" name="link" maxlength="2048" value="{{ old('link', $ad?->link) }}" class="{{ $inp }}" placeholder="https://example.com/offer">
    </div>
    <div>
        <label class="{{ $lbl }}">অ্যাডের ছবি @if(! $ad)<span class="text-rose-600">*</span>@endif</label>
        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" @if(! $ad) required @endif class="{{ $inp }} file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:bg-indigo-50 file:text-indigo-700">
        <p class="{{ $hint }}">JPG/PNG/WebP, সর্বোচ্চ ৮ MB। যেমন ছবি দেবেন তেমনই দেখাবে, কাটা হবে না। সাজেস্ট: ৮০০×১০০০ px।</p>
        @if($ad)<img src="{{ asset($ad->image) }}" alt="" class="mt-2 h-28 w-auto rounded border border-slate-200 dark:border-slate-700">@endif
    </div>
    <div>
        <label class="{{ $lbl }}">মোবাইলের আলাদা ছবি <span class="text-xs text-slate-500">(ঐচ্ছিক)</span></label>
        <input type="file" name="image_mobile" accept="image/jpeg,image/png,image/webp" class="{{ $inp }} file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:bg-indigo-50 file:text-indigo-700">
        <p class="{{ $hint }}">না দিলে মোবাইলেও উপরের ছবিটাই ছোট হয়ে দেখাবে।</p>
        @if($ad?->image_mobile)
            <img src="{{ asset($ad->image_mobile) }}" alt="" class="mt-2 h-28 w-auto rounded border border-slate-200 dark:border-slate-700">
            <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400 mt-1"><input type="checkbox" name="remove_image_mobile" value="1" class="rounded border-slate-300"> মোবাইল ছবি সরিয়ে দিন</label>
        @endif
    </div>
    <div>
        <label class="{{ $lbl }}">কখন থেকে <span class="text-xs text-slate-500">(ঐচ্ছিক)</span></label>
        <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $dt($ad?->starts_at)) }}" class="{{ $inp }}">
    </div>
    <div>
        <label class="{{ $lbl }}">কখন পর্যন্ত <span class="text-xs text-slate-500">(ঐচ্ছিক)</span></label>
        <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $dt($ad?->ends_at)) }}" class="{{ $inp }}">
    </div>
</div>
<label class="inline-flex items-center gap-2 text-sm text-slate-900 dark:text-slate-100">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox" name="is_active" value="1" class="w-4 h-4 rounded border-slate-300 text-indigo-600" @checked(old('is_active', $ad ? $ad->is_active : true))> চালু
</label>
