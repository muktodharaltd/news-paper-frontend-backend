<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\PopupAd;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PopupAdController extends Controller
{
    public function index(): View
    {
        $ads = PopupAd::query()->orderBy('sort_order')->orderBy('id')->get();
        $settings = popup_ad_settings();
        $categories = Category::query()
            ->whereNull('parent_id')
            ->where('type', 'post')
            ->with(['children' => fn ($q) => $q->where('type', 'post')->orderBy('name')])
            ->orderBy('name')
            ->get();

        return view('admin.popup-ads.index', compact('ads', 'settings', 'categories'));
    }

    public function edit(int $id): View
    {
        $ad = PopupAd::query()->findOrFail($id);

        return view('admin.popup-ads.edit', compact('ad'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $request->validate([
            'delay_seconds' => 'required|integer|min:0|max:300',
            'gap_seconds' => 'required|integer|min:0|max:60',
            'max_ads' => 'required|integer|min:1|max:10',
            'repeat_mode' => 'required|in:always,session,hours',
            'repeat_hours' => 'nullable|integer|min:1|max:720',
            'show_on' => 'required|in:home,all,custom',
            'category_slugs' => 'nullable|array',
            'category_slugs.*' => 'string|max:191',
        ], $this->messages());

        $settings = popup_ad_normalize_settings([
            'enabled' => $request->boolean('enabled'),
            'delay_seconds' => $request->input('delay_seconds'),
            'gap_seconds' => $request->input('gap_seconds'),
            'max_ads' => $request->input('max_ads'),
            'repeat_mode' => $request->input('repeat_mode'),
            'repeat_hours' => $request->input('repeat_hours', 24),
            'show_on' => $request->input('show_on'),
            'on_home' => $request->boolean('on_home'),
            'on_posts' => $request->boolean('on_posts'),
            // শুধু আসলেই থাকা ক্যাটাগরির slug রাখা হয়
            'category_slugs' => Category::query()
                ->where('type', 'post')
                ->whereIn('slug', (array) $request->input('category_slugs', []))
                ->pluck('slug')
                ->all(),
        ]);

        Setting::setJson('popup_ads_settings', $settings);
        popup_ad_forget_cache();

        return redirect()->route('admin.popup-ads.index')->with('success', 'পপআপ সেটিং সেভ হয়েছে।');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);

        try {
            $data['image'] = store_popup_ad_image($request->file('image'));
            if ($request->hasFile('image_mobile')) {
                $data['image_mobile'] = store_popup_ad_image($request->file('image_mobile'));
            }
        } catch (\RuntimeException $e) {
            if (! empty($data['image'])) {
                delete_popup_ad_image($data['image']);
            }

            return back()->withInput()->withErrors(['image' => $e->getMessage()]);
        }

        $data['sort_order'] = ((int) PopupAd::query()->max('sort_order')) + 1;
        PopupAd::create($data);
        popup_ad_forget_cache();

        return redirect()->route('admin.popup-ads.index')->with('success', 'পপআপ অ্যাড যোগ হয়েছে।');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $ad = PopupAd::query()->findOrFail($id);
        $data = $this->validated($request, false);

        $oldImage = $ad->image;
        $oldMobile = $ad->image_mobile;
        $newFiles = [];

        try {
            if ($request->hasFile('image')) {
                $data['image'] = $newFiles[] = store_popup_ad_image($request->file('image'));
            }
            if ($request->hasFile('image_mobile')) {
                $data['image_mobile'] = $newFiles[] = store_popup_ad_image($request->file('image_mobile'));
            }
        } catch (\RuntimeException $e) {
            foreach ($newFiles as $f) {
                delete_popup_ad_image($f);
            }

            return back()->withInput()->withErrors(['image' => $e->getMessage()]);
        }

        if ($request->boolean('remove_image_mobile') && ! $request->hasFile('image_mobile')) {
            $data['image_mobile'] = null;
        }

        $ad->update($data);

        if (isset($data['image']) && $data['image'] !== $oldImage) {
            delete_popup_ad_image($oldImage);
        }
        if (array_key_exists('image_mobile', $data) && $data['image_mobile'] !== $oldMobile) {
            delete_popup_ad_image($oldMobile);
        }
        popup_ad_forget_cache();

        return redirect()->route('admin.popup-ads.index')->with('success', 'পপআপ অ্যাড আপডেট হয়েছে।');
    }

    public function toggle(int $id): RedirectResponse
    {
        $ad = PopupAd::query()->findOrFail($id);
        $ad->update(['is_active' => ! $ad->is_active]);
        popup_ad_forget_cache();

        return back()->with('success', $ad->is_active ? 'অ্যাড চালু করা হয়েছে।' : 'অ্যাড বন্ধ করা হয়েছে।');
    }

    public function move(Request $request, int $id): RedirectResponse
    {
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';
        $ads = PopupAd::query()->orderBy('sort_order')->orderBy('id')->get()->values();
        $i = $ads->search(fn (PopupAd $a) => $a->id === $id);

        if ($i !== false) {
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if (isset($ads[$j])) {
                $order = $ads->all();
                [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
                foreach ($order as $pos => $ad) {
                    if ((int) $ad->sort_order !== $pos + 1) {
                        $ad->update(['sort_order' => $pos + 1]);
                    }
                }
                popup_ad_forget_cache();
            }
        }

        return back();
    }

    public function destroy(int $id): RedirectResponse
    {
        $ad = PopupAd::query()->findOrFail($id);
        delete_popup_ad_image($ad->image);
        delete_popup_ad_image($ad->image_mobile);
        $ad->delete();
        popup_ad_forget_cache();

        return redirect()->route('admin.popup-ads.index')->with('success', 'পপআপ অ্যাড মুছে ফেলা হয়েছে।');
    }

    private function validated(Request $request, bool $imageRequired): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'image' => ($imageRequired ? 'required' : 'nullable') . '|file|mimes:jpeg,jpg,png,webp|max:8192',
            'image_mobile' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:8192',
            'link' => 'nullable|string|max:2048',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after:starts_at',
        ], $this->messages());

        $link = trim((string) ($validated['link'] ?? ''));
        if ($link !== '' && popup_ad_clean_link($link) === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'link' => 'লিংক অবশ্যই http:// বা https:// দিয়ে শুরু হতে হবে।',
            ]);
        }

        return [
            'name' => $validated['name'],
            'link' => $link !== '' ? $link : null,
            'is_active' => $request->boolean('is_active', true),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'অ্যাডের একটা নাম দিন।',
            'image.required' => 'অ্যাডের ছবি দিন।',
            'image.mimes' => 'শুধু JPG, PNG বা WebP ছবি দেওয়া যাবে।',
            'image.max' => 'ছবি ৮ MB এর বেশি হওয়া যাবে না।',
            'image_mobile.mimes' => 'শুধু JPG, PNG বা WebP ছবি দেওয়া যাবে।',
            'image_mobile.max' => 'ছবি ৮ MB এর বেশি হওয়া যাবে না।',
            'ends_at.after' => 'শেষের সময় শুরুর সময়ের পরে হতে হবে।',
            '*.integer' => 'সংখ্যা দিন।',
            '*.min' => 'মান খুব ছোট।',
            '*.max' => 'মান খুব বড়।',
        ];
    }
}
