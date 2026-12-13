<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConfiguratorProduct extends Model
{
    use HasFactory;

    public const CATALOG_TYPES = [
        'screen' => 'Radio AM/FM',
        'camera' => 'Cámara',
        'speaker' => 'Altavoces',
        'accessory' => 'Accesorios',
        'amplifier' => 'AMPLIFICADORES',
    ];

    protected $fillable = [
        'handle',
        'category',
        'subtype',
        'title',
        'title_it',
        'title_en',
        'body_html',
        'body_html_it',
        'body_html_en',
        'brand',
        'model',
        'year_from',
        'year_to',
        'option_name',
        'price_min',
        'image_url',
        'tags',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
        'price_min' => 'decimal:2',
    ];

    public function supportsVehicleYear(string $brand, string $model, int $year): bool
    {
        $ranges = $this->meta['vehicle_compatibilities'] ?? [];
        if (! $ranges) return $this->year_from !== null && $this->year_to !== null && $this->year_from <= $year && $this->year_to >= $year;
        return collect($ranges)->contains(fn ($entry) => \Illuminate\Support\Str::slug($entry['brand']) === \Illuminate\Support\Str::slug($brand)
            && \Illuminate\Support\Str::slug($entry['model']) === \Illuminate\Support\Str::slug($model)
            && $entry['year_from'] <= $year && $entry['year_to'] >= $year);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ConfiguratorVariant::class);
    }

    public function scopeUniversalScreens(Builder $query): Builder
    {
        return $query->where('category', 'screen')
            ->where(fn ($q) => $q->whereNull('meta->type')->orWhere('meta->type', '!=', 'DASHCAM'))
            ->whereNot(fn ($q) => $q->where('title', 'like', 'DVR %')->orWhere('title', 'like', 'Dashcam %')
                ->orWhere('title', 'like', 'Marco %')->orWhere('title', 'Donation'))
            ->whereRaw('LOWER(TRIM(model)) = ?', ['universal']);
    }

    public function stock(): HasMany
    {
        return $this->hasMany(StockProduct::class, 'product_handle', 'handle');
    }

    public function localizedTitle(?string $locale = null): string
    {
        if ($this->title === 'Autoradio Android 14 9” 8-Core 4GB+32GB 4G LTE para VW MQB 2018-2021 – 15% DTO. STOCK') {
            return match ($locale ?? app()->getLocale()) {
                'en' => 'Volkswagen Polo Plus 2018–2021 (MQB) · 9″ Android 14 car stereo · 8-core · 4 GB RAM · 32 GB · 4G LTE',
                'it' => 'Autoradio per Volkswagen Polo Plus 2018–2021 (MQB) · Android 14 · 9″ · 8-Core · 4 GB RAM · 32 GB · 4G LTE',
                default => 'Autoradio para Volkswagen Polo Plus 2018–2021 (MQB) · Android 14 · 9″ · 8 núcleos · 4 GB RAM · 32 GB · 4G LTE',
            };
        }
        $translated = match ($locale ?? app()->getLocale()) {
            'it' => $this->title_it,
            'en' => $this->title_en,
            default => null,
        };

        return filled($translated) ? (string) $translated : (string) $this->title;
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        $translated = match ($locale ?? app()->getLocale()) {
            'it' => $this->body_html_it,
            'en' => $this->body_html_en,
            default => null,
        };

        return filled($translated) ? (string) $translated : $this->body_html;
    }
}
