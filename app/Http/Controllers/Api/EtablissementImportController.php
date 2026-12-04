<?php

namespace App\Http\Controllers\Api;

use App\Actions\ImportEtablissementsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportEtablissementsRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use LogicException;

class EtablissementImportController extends Controller
{
    public function __invoke(
        ImportEtablissementsRequest $request,
        ImportEtablissementsAction $importEtablissements,
    ): JsonResponse {
        $dryRun = $request->boolean('dry_run', true);
        $file = $request->file('file');
        $actor = $request->user();

        if (! $file instanceof UploadedFile || ! $actor instanceof User) {
            throw new LogicException('The validated import request is missing its file or actor.');
        }

        $result = $importEtablissements->handle(
            $file,
            $actor,
            $dryRun,
        );

        $status = $dryRun ? 200 : ($result['valid'] ? 201 : 422);

        return response()->json([
            'message' => $dryRun
                ? 'Aperçu de validation du fichier.'
                : ($result['valid'] ? 'Import des établissements terminé.' : 'Le fichier contient des erreurs; aucun établissement n’a été importé.'),
            'data' => $result,
        ], $status);
    }
}
