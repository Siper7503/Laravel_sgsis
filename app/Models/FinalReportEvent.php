<?php

namespace App\Models;

use App\FinalReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property FinalReportStatus|null $from_status
 * @property FinalReportStatus|null $to_status
 * @property Carbon $created_at
 */
class FinalReportEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'final_report_id',
        'actor_id',
        'action',
        'from_status',
        'to_status',
        'comment',
    ];

    /**
     * @return BelongsTo<FinalReport, $this>
     */
    public function finalReport(): BelongsTo
    {
        return $this->belongsTo(FinalReport::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected function casts(): array
    {
        return [
            'from_status' => FinalReportStatus::class,
            'to_status' => FinalReportStatus::class,
            'created_at' => 'datetime',
        ];
    }
}
