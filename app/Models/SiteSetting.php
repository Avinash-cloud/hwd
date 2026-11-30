<?php

namespace App\Models;

use App\Services\Meta\MetaConfigService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'description',
    ];

    protected static function booted(): void
    {
        $invalidateMetaCache = static function (self $setting): void {
            if (str_starts_with((string) $setting->key, 'meta_')) {
                app(MetaConfigService::class)->forgetCache();
            }
        };

        static::saved($invalidateMetaCache);
        static::deleted($invalidateMetaCache);
    }

    /**
     * Get a setting value by key with optional default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $setting = static::where('key', $key)->first();

            return $setting ? $setting->value : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * Set a setting value.
     */
    public static function set(string $key, mixed $value, ?string $description = null): static
    {
        return static::updateOrCreate(
            ['key' => $key],
            [
                'value' => (string) $value,
                'description' => $description,
            ]
        );
    }
}
