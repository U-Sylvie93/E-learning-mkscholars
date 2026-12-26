<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EntranceExamInstitution extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_INACTIVE,
    ];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'logo_path',
        'country',
        'status',
    ];

    protected static function booted(): void
    {
        static::saving(function (EntranceExamInstitution $institution): void {
            if (blank($institution->slug)) {
                $institution->slug = static::uniqueSlug($institution->name, $institution->id);
            } else {
                $institution->slug = static::uniqueSlug($institution->slug, $institution->id);
            }

            $institution->status ??= self::STATUS_ACTIVE;
        });
    }

    public function programs(): HasMany
    {
        return $this->hasMany(EntranceExamProgram::class);
    }

    public function pastPapers(): HasMany
    {
        return $this->hasMany(EntranceExamPastPaper::class);
    }

    public function logoUrl(): ?string
    {
        return filled($this->logo_path) ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public static function statusOptions(): array
    {
        return [
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_INACTIVE => 'Inactive',
        ];
    }

    private static function uniqueSlug(?string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value) ?: 'institution';
        $slug = $base;
        $count = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$count++;
        }

        return $slug;
    }
}
