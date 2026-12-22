<?php

namespace App\Domain\Workflows\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Tasks\Models\Task;
use App\Domain\Workflows\Enums\SocialPostStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Post preparado pelo fluxo "Post para redes sociais": arte + legenda, pronto a aprovar e publicar. */
class SocialPost extends Model
{
    protected $fillable = [
        'client_id', 'task_id', 'asset_id', 'caption', 'hashtags', 'platforms', 'suggested_time', 'status',
        'scheduled_for', 'published_accounts', 'zernio_post_id', 'result', 'error', 'published_by', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'platforms' => 'array',
            'published_accounts' => 'array',
            'result' => 'array',
            'status' => SocialPostStatus::class,
            'scheduled_for' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<TaskAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(TaskAsset::class);
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** Texto final do post: legenda + hashtags. */
    public function fullText(): string
    {
        $tags = collect($this->hashtags ?? [])->map(fn ($h) => '#'.ltrim(trim((string) $h), '#'))->filter(fn ($h) => $h !== '#')->implode(' ');

        return trim($this->caption.($tags !== '' ? "\n\n".$tags : ''));
    }
}
