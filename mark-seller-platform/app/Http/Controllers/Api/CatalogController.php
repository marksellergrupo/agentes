<?php

namespace App\Http\Controllers\Api;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentArea;
use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\Models\Client;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Catálogo de agentes e clientes visíveis para o utilizador. */
class CatalogController extends Controller
{
    public function agentes(): JsonResponse
    {
        $areas = AgentArea::orderBy('code')->get()
            ->mapWithKeys(fn (AgentArea $a) => [$a->code => ['nome' => $a->name, 'proposito' => $a->purpose]]);

        $agentes = Agent::with('currentVersion')
            ->where('active', true)
            ->whereNotNull('current_version_id')
            ->orderBy('code')
            ->get()
            ->map(function (Agent $a) {
                $d = $a->currentVersion->definition;

                return [
                    'id' => $a->code,
                    'db_id' => $a->id,
                    'nome' => $a->name,
                    'area' => $a->area_code,
                    'missao' => $d['mission'] ?? '',
                    'entregas' => $d['deliverables'] ?? [],
                    'prioritario' => $a->priority,
                    'fase' => $a->phase,
                    'coordena' => $d['coordinates'] ?? null,
                    'pesquisa_web' => $a->currentVersion->allows('web_search'),
                    'versao' => $a->currentVersion->version,
                ];
            });

        return response()->json([
            'modelo' => config('agents.model'),
            'motor' => config('agents.engine'),
            'areas' => $areas,
            'agentes' => $agentes,
        ]);
    }

    public function clientes(): JsonResponse
    {
        // O scope global já limita aos clientes do utilizador.
        $clientes = Client::query()
            ->where('status', '!=', ClientStatus::Inactivo)
            ->orderBy('name')
            ->get(['id', 'name', 'sector', 'location'])
            ->map(fn (Client $c) => ['id' => $c->id, 'nome' => $c->name, 'sector' => $c->sector, 'localizacao' => $c->location]);

        return response()->json(['clientes' => $clientes]);
    }
}
