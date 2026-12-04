<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;

/**
 * Resolves the maximum size allowed for a single uploaded file.
 *
 * Precedence: per-user override (users.max_upload_size) beats the global
 * system setting (system_settings key "max_upload_size"). Both are stored in
 * megabytes. The global default keeps the previous hardcoded 200 MB behaviour.
 */
class UploadLimitService
{
    public const DEFAULT_MAX_UPLOAD_MB = 200;

    public const KB_PER_MB = 1024;

    public const BYTES_PER_MB = 1048576;

    public static function globalMaxMb(): int
    {
        return max(1, (int) SystemSetting::get('max_upload_size', self::DEFAULT_MAX_UPLOAD_MB));
    }

    public static function maxMbFor(?User $user): int
    {
        if ($user !== null && $user->max_upload_size !== null) {
            return max(1, (int) $user->max_upload_size);
        }

        return self::globalMaxMb();
    }

    /**
     * Kilobyte value for Laravel's "max:" validation rule (1 MB = 1024 KB).
     */
    public static function maxKbFor(?User $user): int
    {
        return self::maxMbFor($user) * self::KB_PER_MB;
    }

    public static function maxBytesFor(?User $user): int
    {
        return self::maxMbFor($user) * self::BYTES_PER_MB;
    }

    public static function label(?User $user): string
    {
        return self::maxMbFor($user).' MB';
    }
}
