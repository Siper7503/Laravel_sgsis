<?php

namespace App\Models;

use App\AccountRecoveryStatus;
use Database\Factories\AccountRecoveryRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $requester_name
 * @property string $account_email
 * @property string $contact_email
 * @property string $reason
 * @property AccountRecoveryStatus $status
 * @property Carbon $expires_at
 * @property Carbon|null $contact_verified_at
 * @property Carbon|null $contact_verification_expires_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_comment
 * @property int|null $cancelled_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_comment
 * @property Carbon|null $completed_at
 */
class AccountRecoveryRequest extends Model
{
    /** @use HasFactory<AccountRecoveryRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'requester_name',
        'account_email',
        'contact_email',
        'reason',
        'status',
        'expires_at',
        'contact_verified_at',
        'contact_verification_expires_at',
        'reviewed_by',
        'reviewed_at',
        'review_comment',
        'cancelled_by',
        'cancelled_at',
        'cancellation_comment',
        'completed_at',
    ];

    /**
     * Account requesting recovery.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Superadmin who reviewed the request.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Superadmin who cancelled the approved recovery.
     *
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    protected function casts(): array
    {
        return [
            'status' => AccountRecoveryStatus::class,
            'expires_at' => 'immutable_datetime',
            'contact_verified_at' => 'immutable_datetime',
            'contact_verification_expires_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
