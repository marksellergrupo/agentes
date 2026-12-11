<?php

namespace App\Domain\Agents\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentArea;
use App\Domain\Agents\Models\AgentVersion;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Importa as fichas YAML (agents/*.yaml) para as tabelas agents / agent_versions.
 * Cada ficha alterada gera uma nova versão; as execuções antigas guardam a versão que usaram.
 */
class AgentSynchronizer
{
    public const TOOLS = ['delegate_task', 'web_search'];

    /**
     * @return array{areas: int, created: list<string>, updated: list<string>, unchanged: int, deactivated: list<string>}
     */
    public function sync(string $path, bool $dryRun = false): array
    {
        [$areas, $fichas] = $this->load($path);
        $this->validate($areas, $fichas);

        $report = ['areas' => count($areas), 'created' => [], 'updated' => [], 'unchanged' => 0, 'deactivated' => []];

        $apply = function () use ($areas, $fichas, &$report) {
            foreach ($areas as $a) {
                AgentArea::updateOrCreate(['code' => $a['code']], ['name' => $a['name'], 'purpose' => $a['purpose']]);
            }

            foreach ($fichas as $code => $f) {
                $hash = hash('sha256', json_encode($f, JSON_UNESCAPED_UNICODE));

                $agent = Agent::firstOrNew(['code' => $code]);
                $novo = ! $agent->exists;
                $agent->fill([
                    'slug' => $f['slug'],
                    'name' => $f['name'],
                    'area_code' => $f['area'],
                    'phase' => $f['phase'] ?? 4,
                    'priority' => (bool) ($f['priority'] ?? false),
                    'active' => (bool) ($f['active'] ?? true),
                ])->save();

                $actual = $agent->currentVersion;
                if ($actual !== null && $actual->hash === $hash) {
                    $report['unchanged']++;

                    continue;
                }

                $version = AgentVersion::create([
                    'agent_id' => $agent->id,
                    'version' => ($agent->versions()->max('version') ?? 0) + 1,
                    'model' => $f['model'] ?? null,
                    'allowed_tools' => array_values($f['tools'] ?? []),
                    'output_schema' => $f['output_schema'] ?? null,
                    'definition' => $f,
                    'hash' => $hash,
                    'source' => 'yaml',
                ]);
                $agent->update(['current_version_id' => $version->id]);

                $report[$novo ? 'created' : 'updated'][] = $code;
            }

            // Agentes que deixaram de ter ficha ficam inactivos (nunca se apagam: há histórico).
            Agent::whereNotIn('code', array_keys($fichas))->where('active', true)->get()
                ->each(function (Agent $a) use (&$report) {
                    $a->update(['active' => false]);
                    $report['deactivated'][] = $a->code;
                });
        };

        if ($dryRun) {
            DB::beginTransaction();
            try {
                $apply();
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction($apply);
        }

        return $report;
    }

    /** @return array{0: list<array<string, string>>, 1: array<string, array<string, mixed>>} */
    private function load(string $path): array
    {
        $ficheiroAreas = $path.'/_areas.yaml';
        if (! is_file($ficheiroAreas)) {
            throw new RuntimeException("Ficheiro de áreas não encontrado: {$ficheiroAreas}");
        }
        $areas = Yaml::parseFile($ficheiroAreas)['areas'] ?? [];

        $fichas = [];
        foreach (glob($path.'/*.yaml') ?: [] as $ficheiro) {
            if (str_starts_with(basename($ficheiro), '_')) {
                continue;
            }
            $f = Yaml::parseFile($ficheiro);
            $code = (string) ($f['code'] ?? '');
            if ($code === '') {
                throw new RuntimeException(basename($ficheiro).': falta o campo code.');
            }
            if (isset($fichas[$code])) {
                throw new RuntimeException(basename($ficheiro).": código {$code} repetido.");
            }
            $fichas[$code] = $f;
        }
        ksort($fichas, SORT_NATURAL);

        return [$areas, $fichas];
    }

    /**
     * @param  list<array<string, string>>  $areas
     * @param  array<string, array<string, mixed>>  $fichas
     */
    private function validate(array $areas, array $fichas): void
    {
        $codigosArea = array_column($areas, 'code');
        $erros = [];

        foreach ($fichas as $code => $f) {
            foreach (['slug', 'name', 'area', 'mission', 'responsibilities', 'deliverables'] as $campo) {
                if (empty($f[$campo])) {
                    $erros[] = "{$code}: falta o campo {$campo}.";
                }
            }

            if (! in_array((string) ($f['area'] ?? ''), $codigosArea, true)) {
                $erros[] = "{$code}: área desconhecida '".($f['area'] ?? '')."'.";
            }

            $tools = $f['tools'] ?? [];
            if ($extra = array_diff($tools, self::TOOLS)) {
                $erros[] = "{$code}: ferramentas desconhecidas: ".implode(', ', $extra).'. Permitidas: '.implode(', ', self::TOOLS).'.';
            }

            $coord = $f['coordinates'] ?? null;
            if ($coord !== null) {
                if ($coord !== '*' && ! preg_match('/^area:\d{2}$/', $coord)) {
                    $erros[] = "{$code}: coordinates deve ser '*' ou 'area:NN'.";
                }
                if (! in_array('delegate_task', $tools, true)) {
                    $erros[] = "{$code}: coordena uma equipa mas não tem a ferramenta delegate_task.";
                }
            } elseif (in_array('delegate_task', $tools, true)) {
                $erros[] = "{$code}: tem delegate_task mas não indica coordinates.";
            }

            foreach ($f['collaborators'] ?? [] as $c) {
                if (! isset($fichas[(string) $c])) {
                    $erros[] = "{$code}: colaborador desconhecido {$c}.";
                }
            }
        }

        if ($erros !== []) {
            throw new RuntimeException("Fichas inválidas:\n- ".implode("\n- ", $erros));
        }
    }
}
