<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $school_year
 * @property string $report_type
 * @property string $agent_function_scope
 * @property Carbon $due_at
 * @property bool $is_active
 * @property bool $is_submission_reopened
 * @property Carbon|null $submission_reopened_at
 */
class AnnualReportDeadline extends Model
{
    protected $hidden = [
        'created_by',
        'updated_by',
        'submission_reopened_by',
        'is_submission_reopened',
        'submission_reopened_at',
        'submission_reopened_by',
    ];

    protected $fillable = [
        'school_year',
        'report_type',
        'agent_function_scope',
        'due_at',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'is_submission_reopened' => 'boolean',
            'submission_reopened_at' => 'immutable_datetime',
        ];
    }
}
