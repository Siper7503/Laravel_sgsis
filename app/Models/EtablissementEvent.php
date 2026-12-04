<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EtablissementEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'etablissement_id',
        'actor_id',
        'action',
        'etablissement_snapshot',
        'changes',
    ];

    /**
     * @return BelongsTo<Etablissement, $this>
     */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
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
            'etablissement_snapshot' => 'array',
            'changes' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
