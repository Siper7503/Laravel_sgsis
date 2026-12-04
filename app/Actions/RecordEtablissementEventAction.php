<?php

namespace App\Actions;

use App\Models\Etablissement;
use App\Models\EtablissementEvent;
use App\Models\User;

class RecordEtablissementEventAction
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public function handle(
        Etablissement $etablissement,
        User $actor,
        string $action,
        array $changes = [],
    ): EtablissementEvent {
        return $etablissement->events()->create([
            'actor_id' => $actor->getKey(),
            'action' => $action,
            'etablissement_snapshot' => [
                'id' => $etablissement->getKey(),
                'code' => $etablissement->code,
                'nom' => $etablissement->nom,
                'type' => $etablissement->type->value,
            ],
            'changes' => $changes,
        ]);
    }
}
