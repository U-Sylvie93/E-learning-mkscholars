<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Course extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED = 'archived';
    public const ACCESS_FREE = 'free';
    public const ACCESS_PAID = 'paid';

    public const TIER_BASIC = 'basic';
    public const TIER_PREMIUM = 'premium';
    public const TIERS = [self::TIER_BASIC, self::TIER_PREMIUM];

    protected static array $courseTierCache = [];

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PUBLISHED,
        self::STATUS_ARCHIVED,
    ];

    protected $fillable = [
        'academy_id',
        'instructor_id',
        'title',
        'slug',
        'short_description',
        'full_description',
        'level',
        'duration',
        'start_date',
        'registration_deadline',
        'available_seats',
        'price',
        'is_free',
        'price_amount',
        'price_basic',
        'price_premium',
        'price_tiers',
        'currency',
        'access_type',
        'offers_certificate',
        'status',
        'featured_image_path',
        'learning_outcomes',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_free' => 'boolean',
            'offers_certificate' => 'boolean',
            'price_amount' => 'decimal:2',
            'price_basic' => 'decimal:2',
            'price_premium' => 'decimal:2',
            'price_tiers' => 'array',
            'start_date' => 'date',
            'registration_deadline' => 'date',
            'available_seats' => 'integer',
            'learning_outcomes' => 'array',
        ];
    }

    public function academy(): BelongsTo
    {
        return $this->belongsTo(Academy::class);
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function ownedBy(?User $user): bool
    {
        return $user !== null && (int) $this->instructor_id === (int) $user->id;
    }
    public function modules(): HasMany
    {
        return $this->hasMany(Module::class);
    }

    public function finalTest(): HasOne
    {
        return $this->hasOne(Quiz::class)->where('quiz_type', Quiz::TYPE_FINAL_TEST);
    }

    public function publishedEntranceQuiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'entrance_quiz_id')
            ->where('quiz_type', Quiz::TYPE_LESSON_QUIZ)
            ->where('status', Quiz::STATUS_PUBLISHED)
            ->whereHas('lesson', fn ($query) => $query->where('status', self::STATUS_PUBLISHED)
                ->whereHas('module', fn ($moduleQuery) => $moduleQuery->where('status', self::STATUS_PUBLISHED)))
            ->whereHas('questions', fn ($query) => $query->where('status', QuizQuestion::STATUS_PUBLISHED));
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function liveClasses(): HasMany
    {
        return $this->hasMany(LiveClass::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function subscriptionPlans(): BelongsToMany
    {
        return $this->belongsToMany(SubscriptionPlan::class, 'plan_courses')->withTimestamps();
    }

    public function completionRule(): HasOne
    {
        return $this->hasOne(CourseCompletionRule::class);
    }

    public function courseCompletions(): HasMany
    {
        return $this->hasMany(CourseCompletion::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CourseReview::class);
    }

    public function room(): HasOne
    {
        return $this->hasOne(CourseRoom::class);
    }

    public function isFree(): bool
    {
        if (filled($this->access_type)) {
            return $this->access_type === self::ACCESS_FREE;
        }

        return (bool) $this->is_free;
    }

    public function requiresPayment(): bool
    {
        return ! $this->isFree();
    }

    /**
     * Normalized list of tier options: [{name, slug, amount}, ...]. Combines the
     * new price_tiers JSON with the legacy price_basic / price_premium columns.
     */
    public function tierOptions(): array
    {
        $tiers = [];

        foreach ((array) ($this->price_tiers ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $name = trim((string) ($entry['name'] ?? ''));
            $amount = (float) ($entry['amount'] ?? 0);
            if ($name === '' || $amount <= 0) {
                continue;
            }
            $tiers[] = [
                'name' => $name,
                'slug' => \Illuminate\Support\Str::slug($name) ?: $name,
                'amount' => $amount,
                'description' => trim((string) ($entry['description'] ?? '')),
            ];
        }

        if (empty($tiers)) {
            if ($this->price_basic !== null && (float) $this->price_basic > 0) {
                $tiers[] = ['name' => 'Basic', 'slug' => self::TIER_BASIC, 'amount' => (float) $this->price_basic, 'description' => ''];
            }
            if ($this->price_premium !== null && (float) $this->price_premium > 0) {
                $tiers[] = ['name' => 'Premium', 'slug' => self::TIER_PREMIUM, 'amount' => (float) $this->price_premium, 'description' => ''];
            }
        }

        return $tiers;
    }

    public function findTier(?string $slugOrName): ?array
    {
        if (! filled($slugOrName)) {
            return null;
        }

        $needle = strtolower($slugOrName);
        foreach ($this->tierOptions() as $tier) {
            if (strtolower($tier['slug']) === $needle || strtolower($tier['name']) === $needle) {
                return $tier;
            }
        }

        return null;
    }

    public function payableAmount(?string $tier = null): float
    {
        $match = $this->findTier($tier);
        if ($match) {
            return $match['amount'];
        }

        $tiers = $this->tierOptions();
        if (! empty($tiers)) {
            return $tiers[0]['amount'];
        }

        return (float) ($this->price_amount ?? $this->price ?? 0);
    }

    public function hasTierPricing(): bool
    {
        return ! empty($this->tierOptions());
    }

    public function priceLabel(): string
    {
        if ($this->isFree()) {
            return 'Free';
        }

        $currency = $this->currency ?: 'RWF';
        $tiers = $this->tierOptions();

        if (! empty($tiers)) {
            $parts = array_map(
                fn (array $tier): string => $tier['name'].' '.number_format($tier['amount'], 0).' '.$currency,
                $tiers
            );

            return implode(' / ', $parts);
        }

        $amount = $this->payableAmount();

        return $amount > 0
            ? number_format($amount, 0).' '.$currency
            : 'Paid course';
    }

    public function offersCertificate(): bool
    {
        return (bool) $this->offers_certificate;
    }

    public function toPublicCard(): array
    {
        $lessonsCount = $this->relationLoaded('modules')
            ? $this->modules->sum(fn (Module $module): int => $module->relationLoaded('lessons') ? $module->lessons->count() : 0)
            : 0;

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'academy' => $this->academy?->name ?? 'MK Scholars',
            'academy_slug' => $this->academy?->slug,
            'academy_icon' => $this->academy?->safeIcon() ?? Academy::ICON_BOOK_OPEN,
            'academy_icon_label' => $this->academy?->iconLabel() ?? 'Academy',
            'level' => $this->level,
            'duration' => $this->duration,
            'price' => $this->priceLabel(),
            'is_free' => $this->isFree(),
            'access_type' => $this->isFree() ? self::ACCESS_FREE : self::ACCESS_PAID,
            'offers_certificate' => $this->offersCertificate(),
            'price_amount' => $this->payableAmount(),
            'price_basic' => $this->price_basic !== null ? (float) $this->price_basic : null,
            'price_premium' => $this->price_premium !== null ? (float) $this->price_premium : null,
            'price_tiers' => $this->tierOptions(),
            'has_tier_pricing' => $this->hasTierPricing(),
            'currency' => $this->currency ?: 'RWF',
            'summary' => $this->short_description,
            'outcomes' => $this->learning_outcomes ?: [],
            'image' => $this->coverImageUrl(),
            'lessons_count' => $lessonsCount,
            'start_date' => $this->start_date,
            'registration_deadline' => $this->registration_deadline,
            'available_seats' => $this->available_seats,
            'seats_remaining' => $this->seatsRemaining(),
            'registration_open' => $this->registrationOpen(),
        ];
    }

    public function seatsRemaining(): ?int
    {
        if ($this->available_seats === null) {
            return null;
        }

        try {
            $taken = $this->enrollments()->where('status', Enrollment::STATUS_ACTIVE)->count();
        } catch (\Throwable) {
            $taken = 0;
        }

        return max(0, (int) $this->available_seats - (int) $taken);
    }

    public function registrationOpen(): ?bool
    {
        if (! $this->registration_deadline) {
            return null;
        }

        return ! $this->registration_deadline->isPast();
    }

    public function coverImageUrl(): ?string
    {
        if (filled($this->featured_image_path)) {
            $path = (string) $this->featured_image_path;

            if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '//')) {
                return null;
            }

            return asset('storage/'.$path);
        }

        return self::fallbackImageForAcademy($this->academy?->name);
    }

    public static function fallbackImageForAcademy(?string $academyName): ?string
    {
        $normalized = Str::of($academyName ?? '')->lower()->toString();

        $fallbacks = [
            'language' => 'images/demo/academy-language.webp',
            'english' => 'images/demo/academy-language.webp',
            'ielts' => 'images/demo/academy-language.webp',
            'duolingo' => 'images/demo/academy-language.webp',
            'coding' => 'images/demo/academy-technology.webp',
            'tech' => 'images/demo/academy-technology.webp',
            'technology' => 'images/demo/academy-technology.webp',
            'interview' => 'images/demo/academy-career.webp',
            'career' => 'images/demo/academy-career.webp',
            'exam' => 'images/demo/academy-exams.webp',
            'test' => 'images/demo/academy-exams.webp',
        ];

        foreach ($fallbacks as $needle => $path) {
            if (str_contains($normalized, $needle) && file_exists(public_path($path))) {
                return asset($path);
            }
        }

        return asset('images/marketing/practical-courses.webp');
    }
}


