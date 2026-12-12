<?php

namespace App\Models;

use Database\Factories\UserAccessEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $actor_id
 * @property string $actor_type
 * @property string $action
 * @property string $reason
 * @property array<string, mixed> $changes
 * @property Carbon $created_at
 */
class UserAccessEvent extends Model
{
    /** @use HasFactory<UserAccessEventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'actor_id',
        'actor_type',
        'action',
        'reason',
        'changes',
        'created_at',
    ];

    /**
     * Account whose access changed.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Authenticated account that changed access, if the action came from a user.
     *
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
