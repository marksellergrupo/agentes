<?php

namespace App\Http\Controllers\Api;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentArea;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\PlanGuard;
use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\Models\Client;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Catálogo de agentes e clientes visíveis para o utilizador. */
class CatalogController extends Controller
{
    /**
     * ?cliente_id=N: marca com "disponivel" os agentes que o pacote dessa empresa inclui.
     * A equipa Mark Seller não tem limites de pacote.
     */
    public function agentes(Request $request, PlanGuard $guard): JsonResponse
    {
        $user = $request->user();
        $clienteId = $request->integer('cliente_id') ?: null;
        $permitidos = null; // null = todos
        if ($clienteId !== null && $user->isCompanyMember($clienteId)) {
            $cliente = Client::with('subscription.plan')->find($clienteId);
            $permitidos = $cliente ? $guard->allowedAgentIds($cliente) : [];
        }

        $areas = AgentArea::orderBy('code')->get()
            ->mapWithKeys(fn (AgentArea $a) => [$a->code => ['nome' => $a->name, 'proposito' => $a->purpose]]);

        $agentes = Agent::with('currentVersion')
            ->where('active', true)
            ->whereNotNull('current_version_id')
            ->orderBy('code')
            ->get()
            ->map(function (Agent $a) use ($permitidos) {
                $d = $a->currentVersion->definition;
                $nivel = Plan::tierOf($a);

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
                    'nivel' => $nivel->value,
                    'nivel_nome' => $nivel->getLabel(),
                    'disponivel' => $permitidos === null || in_array($a->id, $permitidos, true),
                ];
            });

        return response()->json([
            'modelo' => config('agents.model'),
            'motor' => config('agents.engine'),
            'areas' => $areas,
            'fluxos' => collect(config('workflows', []))->map(fn (array $f, string $k) => [
                'id' => $k,
                'nome' => $f['nome'],
                'descricao' => $f['descricao'],
                'publica' => (bool) ($f['publica'] ?? false),
                'passos' => array_map(fn (array $p) => ['agente' => $p['agente'], 'titulo' => $p['titulo']], $f['passos']),
            ])->values(),
            'agentes' => $agentes,
        ]);
    }

    public function clientes(Request $request, PlanGuard $guard): JsonResponse
    {
        $user = $request->user();

        // O scope global já limita aos clientes do utilizador.
        $clientes = Client::query()
            ->with('subscription.plan')
            ->where('status', '!=', ClientStatus::Inactivo)
            ->orderBy('name')
            ->get()
            ->map(function (Client $c) use ($user, $guard) {
                $r = $guard->summary($c);

                return [
                    'id' => $c->id,
                    'nome' => $c->name,
                    'sector' => $c->sector,
                    'localizacao' => $c->location,
                    'minha_empresa' => $user->isCompanyMember($c->id),
                    'pacote' => $r['pacote'],
                    'estado_pacote' => $r['estado']?->getLabel(),
                    'pode_pedir' => $r['pode_pedir'],
                    'pedidos_mes' => $r['pedidos'],
                    'limite_pedidos' => $r['limite_pedidos'],
                ];
            });

        return response()->json(['clientes' => $clientes]);
    }
}
