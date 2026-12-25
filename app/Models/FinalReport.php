<?php

namespace App\Models;

use App\FinalReportStatus;
use Database\Factories\FinalReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property FinalReportStatus $status
 * @property array<string, mixed> $data
 * @property Carbon|null $submitted_at
 */
class FinalReport extends Model
{
    /** @use HasFactory<FinalReportFactory> */
    use HasFactory;

    protected $fillable = [
        'created_by',
        'school_year',
        'status',
        'form_version',
        'data',
        'submitted_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<FinalReportEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(FinalReportEvent::class)->orderBy('created_at')->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'status' => FinalReportStatus::class,
            'form_version' => 'integer',
            'data' => 'array',
            'submitted_at' => 'datetime',
        ];
    }
}
