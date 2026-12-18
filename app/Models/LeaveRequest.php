<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Verlof van een medewerker.
 *
 * status: pending (aangevraagd) | approved | rejected | cancelled (ingetrokken).
 * source: staff (aangevraagd in de staff-app) | backoffice (zelf ingevoerd, meteen goedgekeurd).
 * type  : afwezigheidscode, zie StaffAbsenceDay::CODES.
 * start_time/end_time: optioneel deel van de dag (geldt voor elke dag in de periode);
 *         leeg = hele dag.
 */
class LeaveRequest extends Model
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_STAFF      = 'staff';
    public const SOURCE_BACKOFFICE = 'backoffice';

    public const DEFAULT_TYPE = 'V';

    protected $fillable = [
        'tenant_id', 'user_id', 'start_date', 'end_date', 'type', 'start_time', 'end_time', 'reason',
        'status', 'source', 'created_by', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected $casts = [
        'start_date'  => 'date',
        'end_date'    => 'date',
        'reviewed_at' => 'datetime',
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isFullDay(): bool
    {
        return ! $this->start_time || ! $this->end_time;
    }

    /**
     * Valt een shift (datum + tijden, 'H:i' of 'H:i:s') binnen dit verlof?
     * Hele-dag-verlof dekt elke shift op een dag in de periode; deeldag-verlof
     * enkel shiften die in tijd overlappen.
     */
    public function coversShift(string $date, ?string $startsAt, ?string $endsAt): bool
    {
        $from  = $this->start_date?->toDateString();
        $until = $this->end_date?->toDateString();
        if (! $from || ! $until || $date < $from || $date > $until) {
            return false;
        }

        if ($this->isFullDay() || ! $startsAt || ! $endsAt) {
            return true;
        }

        $s = self::minutes($startsAt);
        $e = self::minutes($endsAt);
        if ($e <= $s) {
            $e += 1440; // shift over middernacht
        }
        $ls = self::minutes($this->start_time);
        $le = self::minutes($this->end_time);
        if ($le <= $ls) {
            $le += 1440;
        }

        return $s < $le && $ls < $e;
    }

    /** Leesbare type-naam ("Vakantie"). */
    public function typeLabel(): string
    {
        return StaffAbsenceDay::CODES[$this->type]['label'] ?? (string) $this->type;
    }

    /** "13:00–17:00" of null bij hele dag. */
    public function timeLabel(): ?string
    {
        if ($this->isFullDay()) {
            return null;
        }

        return substr((string) $this->start_time, 0, 5) . '–' . substr((string) $this->end_time, 0, 5);
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_pad(explode(':', $time), 2, 0);

        return ((int) $h) * 60 + (int) $m;
    }
}
