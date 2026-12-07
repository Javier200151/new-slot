<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\Auditable;

class GameMap extends Model
{
    use Auditable;
    protected $table = 'maps';

    protected $fillable = [
        'name',
        'description',
        'image',
        'url',
        'platform_id',
        'odin_world_id',
        'odin_metadata_path',
        'odin_orography_path',
        'odin_satellite_path',
        'odin_relief_path',
    ];

    public function platform()
    {
        return $this->belongsTo(Platform::class);
    }

    /** Relación canónica con actividades. */
    public function activities()
    {
        return $this->hasMany(Activity::class, 'map_id');
    }

}
