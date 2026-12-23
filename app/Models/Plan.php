<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'name_en', 'slug', 'price_per_branch', 'features', 'is_active', 'sort_order'])]
class Plan extends Model
{
    use HasFactory;

    /**
     * The slug is only an internal name, so it is made from the plan's name when missing.
     */
    protected static function booted(): void
    {
        static::creating(function (Plan $plan): void {
            if (blank($plan->slug)) {
                $plan->slug = (Str::slug($plan->name) ?: 'plan').'-'.Str::lower(Str::random(5));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_per_branch' => 'decimal:3',
            'features' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<Merchant, $this>
     */
    public function merchants(): HasMany
    {
        return $this->hasMany(Merchant::class);
    }

    /**
     * The plans a new shop can choose from, in the order the admin gave them.
     *
     * @param  Builder<Plan>  $query
     * @return Builder<Plan>
     */
    public function scopeOffered(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('price_per_branch')->orderBy('id');
    }

    /**
     * The name in the reader's language. The English name is optional.
     */
    public function label(): string
    {
        return app()->getLocale() === 'en' && filled($this->name_en) ? $this->name_en : $this->name;
    }

    public function includes(string $feature): bool
    {
        return in_array($feature, $this->features ?? [], true);
    }
}
