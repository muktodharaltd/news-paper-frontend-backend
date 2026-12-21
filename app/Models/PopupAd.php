<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PopupAd extends Model
{
    protected $fillable = [
        'name',
        'image',
        'image_mobile',
        'link',
        'is_active',
        'starts_at',
        'ends_at',
        'sort_order',
        'views_count',
        'clicks_count',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'sort_order' => 'integer',
            'views_count' => 'integer',
            'clicks_count' => 'integer',
        ];
    }

    /** চালু + সময়সীমার মধ্যে থাকা অ্যাড, সাজানো ক্রমে। */
    public function scopeLive(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function isLive(): bool
    {
        $now = now();

        return $this->is_active
            && (! $this->starts_at || $this->starts_at <= $now)
            && (! $this->ends_at || $this->ends_at >= $now);
    }
}
