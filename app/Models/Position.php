<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Position extends Model
{
    protected $fillable = [
        'code',
        'name',
        'contest_type_id',
        'type',
        'degree',
        'specialty',
    ];

    public function contestType(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ContestType::class);
    }

    public function contests(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Contest::class);
    }

    protected static function booted(): void
    {
        static::saving(function (Position $pos) {
            if ($pos->contest_type_id) {
                $contestType = ContestType::find($pos->contest_type_id);
                if ($contestType) {
                    $pos->type = $contestType->code;
                }
            }
        });
    }
}
