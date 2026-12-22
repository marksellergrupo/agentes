<?php

namespace App\Domain\Pipelines\Models;

use App\Domain\Pipelines\Enums\StepStatus;
use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um passo de um pipeline: um agente, as dependências e a tarefa que o executou. */
class PipelineStep extends Model
{
    protected $fillable = [
        'pipeline_run_id', 'key', 'agent_code', 'depends_on', 'position', 'checkpoint',
        'status', 'task_id', 'output', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => StepStatus::class,
            'depends_on' => 'array',
            'checkpoint' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> Definição do passo em config/pipelines.php. */
    public function definition(): array
    {
        $passos = config("pipelines.{$this->run->pipeline}.passos", []);

        return collect($passos)->firstWhere('chave', $this->key) ?? [];
    }

    public function title(): string
    {
        return $this->definition()['titulo'] ?? $this->key;
    }

    /** @return BelongsTo<PipelineRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PipelineRun::class, 'pipeline_run_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withoutGlobalScopes();
    }
}
