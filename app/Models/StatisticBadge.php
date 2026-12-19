<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class StatisticBadge extends Model
{
    use Auditable;

    protected $fillable = ['name','description','image_path','symbol','metric','direction','min_events','min_samples','filter_period','filter_platform','filter_activity_type','filter_map','filter_campaign','filter_status','is_active','show_public','display_order'];

    protected function casts(): array
    {
        return ['is_active'=>'boolean','show_public'=>'boolean','min_events'=>'integer','min_samples'=>'integer','holder_value'=>'float','holder_id'=>'integer','filter_platform'=>'integer','filter_activity_type'=>'integer','filter_map'=>'integer','filter_campaign'=>'integer','filter_status'=>'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $badge): void {
            $badge->slug = (string) Str::uuid();
        });
    }

    public function holder()
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    public function imageUrl(): ?string
    {
        return is_string($this->image_path) && preg_match('~^statistic-badges/[A-Za-z0-9_-]+\.(?:png|webp|jpe?g)$~iD', $this->image_path)
            ? asset('storage/'.$this->image_path) : null;
    }
}
