<?php

namespace App\Domain\Workflows\Models;

use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** Ficheiro produzido pelos agentes (por agora: as artes geradas). Guardado em disco privado. */
class TaskAsset extends Model
{
    protected $fillable = ['task_id', 'source_task_id', 'kind', 'disk', 'path', 'mime', 'prompt', 'version'];

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** Endereço assinado (válido 7 dias) para mostrar a imagem no portal, no admin e na página dos agentes. */
    public function url(bool $download = false): string
    {
        return URL::temporarySignedRoute('artes.ver', now()->addDays(7), ['asset' => $this->id] + ($download ? ['download' => 1] : []));
    }

    public function bytes(): string
    {
        return Storage::disk($this->disk)->get($this->path);
    }

    public function filename(): string
    {
        return 'arte-pedido-'.$this->task_id.'-v'.$this->version.'.'.(str_contains($this->mime, 'jpeg') ? 'jpg' : 'png');
    }
}
