<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Icd10 extends Model
{
    protected $table = 'icd10s';

    public $timestamps = false;

    protected $guarded = [];

    /** Match code prefix or any part of the name. */
    public function scopeSearch(Builder $query, string $q): Builder
    {
        $q = trim($q);

        return $query->where(fn (Builder $w) => $w
            ->where('code', 'like', $q.'%')
            ->orWhere('name', 'like', '%'.$q.'%'));
    }
}
