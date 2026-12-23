<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['code', 'name'])]
class Course extends Model
{
    public function classGroups(): HasMany
    {
        return $this->hasMany(ClassGroup::class);
    }

    public function classSessions(): HasManyThrough
    {
        return $this->hasManyThrough(ClassSession::class, ClassGroup::class);
    }
}
