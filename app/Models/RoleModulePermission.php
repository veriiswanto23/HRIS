<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoleModulePermission extends Model
{
    protected $fillable = ['role', 'module', 'is_allowed'];

    protected function casts(): array
    {
        return [
            'is_allowed' => 'boolean',
        ];
    }
}
