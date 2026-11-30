<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\Auditable;

class Addon extends Model
{
    use Auditable;
    protected $fillable = [
        'name',
        'download_url',
        'description',
        'mandatory',
        'active',
        'external_dependencies',
    ];

    protected function casts(): array
    {
        return [
            'mandatory' => 'boolean',
            'active' => 'boolean',
            'external_dependencies' => 'array',
        ];
    }

    public function dependencies()
    {
        return $this->belongsToMany(self::class, 'addon_dependencies', 'addon_id', 'dependency_id');
    }

    public function dependents()
    {
        return $this->belongsToMany(self::class, 'addon_dependencies', 'dependency_id', 'addon_id');
    }

    public function presets()
    {
        return $this->belongsToMany(
            AddonPreset::class,
            'addon_preset_addon',
            'addon_id',
            'addon_preset_id'
        );
    }
}
