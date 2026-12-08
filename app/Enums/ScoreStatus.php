<?php

namespace App\Enums;

/**
 * Scoring lifecycle.
 *
 * Under the voting model the server computes exactly one score per run, so the
 * only value it ever writes is `draft` (meaning "computed, not yet official").
 * The remaining cases are kept so rows written by the retired per-judge flow
 * still cast cleanly; nothing produces them any more.
 */
enum ScoreStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Reopened = 'reopened';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Diajukan (belum resmi)',
            self::Approved => 'Disetujui (resmi)',
            self::Reopened => 'Dibuka Ulang',
            self::Rejected => 'Ditolak',
        };
    }
}
