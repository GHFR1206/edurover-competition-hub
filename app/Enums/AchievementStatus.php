<?php

namespace App\Enums;

/**
 * Lifecycle of a single achievement event reported by a robot.
 *
 * Points only count when the event reaches `accepted` (or the Chief Judge
 * decides `overridden`). `rejected` stays in the log with zero points.
 */
enum AchievementStatus: string
{
    case RedAvoided = 'red_avoided';
    case RedCheck = 'red_check';
    case Unmapped = 'unmapped';
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Tied = 'tied';
    case Overridden = 'overridden';

    public function label(): string
    {
        return match ($this) {
            self::RedAvoided => 'Berhasil menghindar (0 poin)',
            self::RedCheck => 'Cek merah (0 poin)',
            self::Unmapped => 'Belum dipetakan',
            self::Pending => 'Menunggu voting',
            self::Accepted => 'Diterima',
            self::Rejected => 'Ditolak',
            self::Tied => 'Seri (perlu Chief)',
            self::Overridden => 'Diputuskan Chief',
        };
    }

    public function isRedObservation(): bool
    {
        return $this === self::RedCheck || $this === self::RedAvoided;
    }

    /** Still waiting for a judge or the Chief Judge to decide. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Unmapped, self::Pending, self::Tied], true);
    }

    /** The event contributes points (penalties subtract). */
    public function isAccepted(): bool
    {
        return in_array($this, [self::Accepted, self::Overridden], true);
    }

    /** CSS suffix used by the Blade views. */
    public function tone(): string
    {
        return match ($this) {
            self::RedCheck, self::RedAvoided => 'khusus',
            self::Unmapped => 'perhatian',
            self::Pending => 'menunggu',
            self::Accepted => 'diterima',
            self::Rejected => 'ditolak',
            self::Tied => 'seri',
            self::Overridden => 'khusus',
        };
    }
}
