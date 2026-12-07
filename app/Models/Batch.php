<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Batch extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_READY = 'ready';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'batch_number',
        'sourcing_ghat',
        'collection_date',
        'packaging_date',
        'description',
        'purity_notes',
        'lab_certificate_path',
        'video_url',
        'image',
        'gallery',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'collection_date' => 'date',
            'packaging_date' => 'date',
            'gallery' => 'array',
        ];
    }

    /**
     * Get human-readable labels for all supported batch statuses.
     *
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_READY => 'Ready for Dispensing',
            self::STATUS_DISPATCHED => 'Dispatched',
            self::STATUS_ARCHIVED => 'Archived / Depleted',
        ];
    }

    /**
     * Get the ID of the current default batch auto-assigned at checkout.
     */
    public static function activeCheckoutBatchId(): ?int
    {
        return static::where('status', self::STATUS_READY)
            ->latest('collection_date')
            ->latest('id')
            ->value('id');
    }

    /**
     * Generate the next unused sequential batch code for the current year.
     */
    public static function generateNextBatchNumber(): string
    {
        $year = date('Y');
        $prefix = "HB-GANG-{$year}-";
        $existingNumbers = static::withTrashed()
            ->where('batch_number', 'like', "{$prefix}%")
            ->pluck('batch_number');

        $maxSequence = 0;
        foreach ($existingNumbers as $code) {
            $suffix = substr($code, strlen($prefix));
            if (ctype_digit($suffix)) {
                $maxSequence = max($maxSequence, (int) $suffix);
            }
        }

        $next = max($maxSequence + 1, static::withTrashed()->count() + 1);
        $candidate = $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);

        while (static::withTrashed()->where('batch_number', $candidate)->exists()) {
            $next++;
            $candidate = $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Resolve a stored path or external URL into a public URL.
     */
    protected function resolveAssetUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        if (! str_starts_with($trimmed, '/') && Storage::disk('public')->exists($trimmed)) {
            return Storage::disk('public')->url($trimmed);
        }

        return asset(ltrim($trimmed, '/'));
    }

    /**
     * Check whether a stored path lives on the public storage disk.
     */
    public static function isPublicDiskPath(?string $path): bool
    {
        if (! $path) {
            return false;
        }

        $trimmed = trim($path);

        if ($trimmed === '' || str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, '/')) {
            return false;
        }

        return Storage::disk('public')->exists($trimmed);
    }

    /**
     * Get the resolved URL for the batch ghat / collection photo.
     */
    public function getImageUrlAttribute(): ?string
    {
        return $this->resolveAssetUrl($this->image);
    }

    /**
     * Get resolved URLs for additional ghat / collection gallery photos.
     *
     * @return array<int, string>
     */
    public function getGalleryUrlsAttribute(): array
    {
        if (empty($this->gallery) || ! is_array($this->gallery)) {
            return [];
        }

        $urls = [];
        foreach ($this->gallery as $item) {
            if (! is_string($item)) {
                continue;
            }
            $resolved = $this->resolveAssetUrl($item);
            if ($resolved !== null) {
                $urls[] = $resolved;
            }
        }

        return $urls;
    }

    /**
     * Get all resolved photo URLs (primary cover + additional gallery photos), deduplicated.
     *
     * @return array<int, string>
     */
    public function getAllImageUrlsAttribute(): array
    {
        $urls = [];
        if ($this->image_url !== null) {
            $urls[] = $this->image_url;
        }

        foreach ($this->gallery_urls as $url) {
            if (! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    /**
     * Get the primary photo URL, falling back to the first gallery photo when cover is unset.
     */
    public function getPrimaryImageUrlAttribute(): ?string
    {
        return $this->image_url ?? ($this->gallery_urls[0] ?? null);
    }

    /**
     * Get the resolved URL for the batch lab certificate file or path.
     */
    public function getLabCertificateUrlAttribute(): ?string
    {
        return $this->resolveAssetUrl($this->lab_certificate_path);
    }

    /**
     * Determine whether the attached lab certificate is an image file.
     */
    public function getIsLabCertificateImageAttribute(): bool
    {
        if (! $this->lab_certificate_path) {
            return false;
        }

        $cleanPath = strtok($this->lab_certificate_path, '?');
        $extension = strtolower((string) pathinfo((string) $cleanPath, PATHINFO_EXTENSION));

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    /**
     * Get the public QR verification URL for this batch.
     */
    public function getVerificationUrlAttribute(): string
    {
        return route('verify.batch', $this->batch_number);
    }

    /**
     * Get human-readable status label.
     */
    public function getStatusLabelAttribute(): string
    {
        return self::statuses()[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Get embed URL if video_url is YouTube or Vimeo.
     */
    public function getVideoEmbedUrlAttribute(): ?string
    {
        if (! $this->video_url) {
            return null;
        }

        $url = trim($this->video_url);

        if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/ ]+)/i', $url, $matches)) {
            return 'https://www.youtube.com/embed/'.$matches[1].'?rel=0';
        }

        if (preg_match('/vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|)(\d+)/i', $url, $matches)) {
            return 'https://player.vimeo.com/video/'.$matches[3];
        }

        return null;
    }
}
