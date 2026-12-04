<?php

namespace App\Models;

use App\TwoFactorRecoveryStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TwoFactorRecoveryRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $account_email
 * @property string $reason
 * @property TwoFactorRecoveryStatus $status
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $confirmation_expires_at
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_comment
 * @property CarbonImmutable|null $completed_at
 */
class TwoFactorRecoveryRequest extends Model
{
    /** @use HasFactory<TwoFactorRecoveryRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'account_email',
        'reason',
        'status',
        'expires_at',
        'confirmation_expires_at',
        'reviewed_by',
        'reviewed_at',
        'review_comment',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TwoFactorRecoveryStatus::class,
            'expires_at' => 'immutable_datetime',
            'confirmation_expires_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
