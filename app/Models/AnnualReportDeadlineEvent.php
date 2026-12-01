<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnualReportDeadlineEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'annual_report_deadline_id',
        'actor_id',
        'action',
        'changes',
    ];

    /**
     * @return BelongsTo<AnnualReportDeadline, $this>
     */
    public function annualReportDeadline(): BelongsTo
    {
        return $this->belongsTo(AnnualReportDeadline::class);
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
            'changes' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
