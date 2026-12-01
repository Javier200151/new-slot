<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use App\Models\Concerns\Auditable;

class Page extends Model
{
    use SoftDeletes, Auditable;

    protected $fillable = [
        'title',
        'slug',
        'template',
        'content',
        'is_published',
        'visible_to',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'visible_to' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Page $page): void {
            if (Auth::check()) {
                $page->created_by = Auth::id();
                $page->updated_by = Auth::id();
            }
        });

        static::updating(function (Page $page): void {
            if (Auth::check()) {
                $page->updated_by = Auth::id();
            }
        });
    }

    public function canView(?User $user): bool
    {
        if (! $this->is_published) {
            return false;
        }

        // Null is the legacy/public default. An empty list denies everyone.
        if ($this->visible_to === null) {
            return true;
        }

        $audience = $user
            ? strtoupper(trim((string) $user->status?->name))
            : \App\Support\PublicNavigation::AUDIENCE_GUEST;

        return $audience !== '' && in_array($audience, $this->visible_to, true);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

}
