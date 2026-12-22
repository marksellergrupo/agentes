<?php

namespace App\Domain\Agents\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentArea;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Registo dos agentes activos e da versão em vigor de cada ficha.
 * Carrega tudo de uma vez por instância (uma execução), para não repetir consultas.
 */
class AgentRegistry
{
    /** @var Collection<string, Agent>|null */
    private ?Collection $agents = null;

    /** @var Collection<string, AgentArea>|null */
    private ?Collection $areas = null;

    /** @return Collection<string, Agent> */
    public function all(): Collection
    {
        return $this->agents ??= Agent::query()
            ->with('currentVersion')
            ->where('active', true)
            ->whereNotNull('current_version_id')
            ->orderBy('code')
            ->get()
            ->keyBy('code');
    }

    public function agent(string $code): Agent
    {
        return $this->all()->get($code)
            ?? throw new InvalidArgumentException("Agente desconhecido ou inactivo: {$code}");
    }

    public function exists(string $code): bool
    {
        return $this->all()->has($code);
    }

    /** @return array<string, mixed> */
    public function definition(string $code): array
    {
        return $this->agent($code)->currentVersion->definition;
    }

    public function area(string $code): AgentArea
    {
        $this->areas ??= AgentArea::all()->keyBy('code');

        return $this->areas->get($code) ?? throw new InvalidArgumentException("Área desconhecida: {$code}");
    }

    /**
     * Códigos dos agentes em que este agente pode delegar.
     * Regra da ficha: '*' = todos, 'area:NN' = a sua área, null = não delega.
     * Só conta se a ficha também lhe der a ferramenta delegate_task.
     *
     * @return list<string>
     */
    public function subordinates(string $code): array
    {
        $agent = $this->agent($code);
        $rule = $agent->currentVersion->definition['coordinates'] ?? null;

        if ($rule === null || ! $agent->currentVersion->allows('delegate_task')) {
            return [];
        }

        $candidates = $this->all();

        if (str_starts_with($rule, 'area:')) {
            $area = substr($rule, 5);
            $candidates = $candidates->filter(fn (Agent $a) => $a->area_code === $area);
        }

        return $candidates->keys()
            ->reject(fn (string $c) => $c === $code)
            ->values()
            ->all();
    }

    public function forget(): void
    {
        $this->agents = null;
        $this->areas = null;
    }
}
