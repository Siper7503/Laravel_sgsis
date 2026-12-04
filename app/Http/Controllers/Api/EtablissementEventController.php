<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EtablissementEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EtablissementEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'etablissement_id' => ['required', 'integer', 'min:1'],
            'action' => ['sometimes', 'string', 'max:40'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $events = EtablissementEvent::query()
            ->with('actor:id,name')
            ->where('etablissement_id', $validated['etablissement_id'])
            ->when(isset($validated['action']), fn ($query) => $query->where('action', $validated['action']))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json($events);
    }
}
