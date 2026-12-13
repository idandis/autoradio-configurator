<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AutogenesiProduct extends Model
{
    public function scopePendingApproval(Builder $query): Builder
    {
        return $query->where('status', 'draft')->whereNull('metadata->configurator_import');
    }

    public function category(): string
    {
        return $this->metadata['category'] ?? 'screen';
    }

    public function hasExportPrices(): bool
    {
        return $this->category() === 'screen' || collect($this->variants)->every(fn ($variant) => ($variant['selling_price'] ?? 0) > 0);
    }

    public function locked(): self
    {
        return self::lockForUpdate()->findOrFail($this->id);
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['variants' => 'array', 'images' => 'array', 'metadata' => 'array'];
    }
}
