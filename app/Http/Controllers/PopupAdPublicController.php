<?php

namespace App\Http\Controllers;

use App\Models\PopupAd;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PopupAdPublicController extends Controller
{
    /** ক্লিক গুনে অ্যাডের লিংকে পাঠায় (সই করা লিংক ছাড়া চলবে না)। */
    public function click(Request $request, PopupAd $popupAd): RedirectResponse
    {
        $sig = (string) $request->query('s', '');
        if ($sig === '' || ! hash_equals(popup_ad_click_sig($popupAd->id), $sig)) {
            abort(404);
        }

        $url = popup_ad_clean_link($popupAd->link);
        if ($url === null) {
            return redirect()->to('/');
        }

        PopupAd::query()->whereKey($popupAd->id)->toBase()->increment('clicks_count');

        return redirect()->away($url);
    }

    /** পপআপ দেখানো হলে ব্রাউজার থেকে একবার ডাকা হয়। */
    public function view(PopupAd $popupAd): JsonResponse
    {
        if ($popupAd->isLive()) {
            PopupAd::query()->whereKey($popupAd->id)->toBase()->increment('views_count');
        }

        return response()->json(['ok' => true]);
    }
}
