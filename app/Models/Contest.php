<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contest extends Model
{
    protected $fillable = [
        'name',
        'contest_type_id',
        'type',
        'min_score',
        'bac_factor',
        'grad_factor',
        'starts_at',
        'ends_at',
        'degrees',
        'show_score',
        'uniqueness_mode',
        'header_text',
        'footer_text',
        'logo_path',
        'is_test_mode',
        'test_code',
    ];

    protected $hidden = [
        'test_code',
    ];

    protected function casts(): array
    {
        return [
            'ends_at' => 'datetime',
            'starts_at' => 'datetime',
            'degrees' => 'array',
            'show_score' => 'boolean',
            'is_test_mode' => 'boolean',
        ];
    }

    /**
     * Scope / query for currently active contests (started or null starts_at, and not ended).
     */
    public static function activeQuery(): Builder
    {
        return static::query()
            ->where('ends_at', '>', now())
            ->where(function (Builder $q) {
                $q->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', now());
            });
    }

    protected static function booted(): void
    {
        static::updating(function (Contest $contest) {
            if (auth()->check() && ! auth()->user()->isSuperAdmin()) {
                $superAdminOnlyFields = [
                    'header_text',
                    'footer_text',
                    'logo_path',
                    'uniqueness_mode',
                    'is_test_mode',
                    'test_code',
                ];

                foreach ($superAdminOnlyFields as $field) {
                    if ($contest->isDirty($field)) {
                        $contest->{$field} = $contest->getOriginal($field);
                    }
                }
            }
        });
    }

    public function contestType(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ContestType::class);
    }

    public function positions(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Position::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
