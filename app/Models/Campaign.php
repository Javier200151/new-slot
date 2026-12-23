<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\Auditable;

class Campaign extends Model
{
    use Auditable;
    protected $table = 'campaign';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'persistent',
        'description',
        'editor_id',
        'pbo', 'pbo_path', 'pbo_size_bytes', 'pbo_uploaded_by',
        'pbo_uploaded_at', 'pbo_migrated_from_activity_id',
    ];

    protected function casts(): array
    {
        return [
            'persistent' => 'boolean',
            'pbo_uploaded_at' => 'datetime',
            'pbo_size_bytes' => 'integer',
        ];
    }

    /** Relación canónica. La FK física sigue siendo `campaign_id`. */
    public function editor()
    {
        return $this->belongsTo(User::class, 'editor_id')->withTrashed();
    }

    public function aars()
    {
        return $this->hasMany(CampaignAar::class, 'campaign_id');
    }

    public function activities()
    {
        return $this->hasMany(Activity::class, 'campaign_id');
    }


    public function events()
    {
        return $this->hasManyThrough(
            Event::class,
            Activity::class,
            'campaign_id',
            'activity_id',
        );
    }
}
