<?php

namespace App\Console\Commands;

use App\Domain\Agents\Services\AgentSynchronizer;
use Illuminate\Console\Command;
use RuntimeException;

class SyncAgents extends Command
{
    protected $signature = 'agents:sync {--dry-run : Valida e mostra o que mudaria, sem gravar}';

    protected $description = 'Importa as fichas dos agentes (agents/*.yaml) e cria uma nova versão para cada ficha alterada';

    public function handle(AgentSynchronizer $sync): int
    {
        try {
            $r = $sync->sync(config('agents.path'), (bool) $this->option('dry-run'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($this->option('dry-run') ? '[simulação] ' : '')."Áreas: {$r['areas']}");
        $this->line('Novos: '.(count($r['created']) ?: 0).($r['created'] ? ' ('.implode(', ', $r['created']).')' : ''));
        $this->line('Nova versão: '.(count($r['updated']) ?: 0).($r['updated'] ? ' ('.implode(', ', $r['updated']).')' : ''));
        $this->line("Sem alterações: {$r['unchanged']}");
        if ($r['deactivated']) {
            $this->warn('Desactivados (sem ficha): '.implode(', ', $r['deactivated']));
        }

        return self::SUCCESS;
    }
}
