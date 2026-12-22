<?php

namespace App\Domain\Clients\Models;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Scopes\ClientScope;
use App\Domain\Pipelines\Models\ClientBrief;
use App\Domain\Pipelines\Models\PipelineRun;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'sector', 'location', 'nif', 'email', 'phone', 'zernio_profile_id', 'tone_of_voice', 'brand_assets', 'notes', 'status',
        'website', 'social_links', 'offer', 'target_audience', 'average_ticket', 'main_goal', 'monthly_ad_budget', 'competitors', 'autonomy',
    ];

    /** Objectivo principal da empresa (briefing). */
    public const OBJECTIVOS = [
        'vendas' => 'Vender mais (online ou na loja)',
        'leads' => 'Gerar contactos de potenciais clientes',
        'visitas' => 'Trazer clientes à loja física',
        'reconhecimento' => 'Tornar a marca conhecida',
        'comunidade' => 'Crescer e envolver a comunidade nas redes',
    ];

    /** Quanto os agentes avançam sozinhos. Nada tem efeito externo nesta fase em nenhum dos modos. */
    public const AUTONOMIA = [
        'automatico' => 'Automático: os agentes avançam sozinhos e eu acompanho',
        'supervisionado' => 'Supervisionado: aprovo o dossiê e o plano de mídia antes de seguir',
    ];

    /** Tamanho máximo do dossiê que acompanha cada tarefa (caracteres). */
    private const MAX_DOSSIE = 8000;

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('id'));

        // Endereço do portal da empresa: /app/{slug}
        static::creating(function (Client $client) {
            $client->slug ??= static::uniqueSlug($client->name);
        });
    }

    public static function uniqueSlug(string $nome): string
    {
        $base = Str::slug($nome) ?: 'empresa';
        $slug = $base;
        for ($i = 2; static::withoutGlobalScopes()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    protected static function newFactory(): ClientFactory
    {
        return ClientFactory::new();
    }

    protected function casts(): array
    {
        return ['status' => ClientStatus::class, 'monthly_ad_budget' => 'decimal:2'];
    }

    /** @return HasMany<ClientBrief, $this> */
    public function briefs(): HasMany
    {
        return $this->hasMany(ClientBrief::class)->orderByDesc('version');
    }

    /** Dossiê em vigor (versão mais recente). */
    /** @return HasOne<ClientBrief, $this> */
    public function latestBrief(): HasOne
    {
        return $this->hasOne(ClientBrief::class)->latestOfMany('version');
    }

    /** @return HasMany<PipelineRun, $this> */
    public function pipelineRuns(): HasMany
    {
        return $this->hasMany(PipelineRun::class)->latest('id');
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<ClientContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    /** Todas as pessoas ligadas à empresa (da empresa e gestores Mark Seller), com o papel. */
    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** Pessoas da própria empresa (administradores e membros). */
    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->users()->wherePivotIn('role', CompanyRole::daEmpresa());
    }

    /** Gestores da equipa Mark Seller atribuídos à empresa. */
    /** @return BelongsToMany<User, $this> */
    public function managers(): BelongsToMany
    {
        return $this->users()->wherePivot('role', CompanyRole::Gestor->value)->withPivotValue('role', CompanyRole::Gestor->value);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Perfil do cliente que acompanha cada tarefa enviada aos agentes. */
    public function perfilParaAgentes(): string
    {
        $linhas = ["# Cliente: {$this->name}"];
        foreach ([
            'Sector' => $this->sector,
            'Localização' => $this->location,
            'Contacto' => collect([$this->phone, $this->email])->filter()->implode(' · '),
            'Site' => $this->website,
            'Redes sociais' => $this->social_links,
            'Produtos/serviços' => $this->offer,
            'Público-alvo (segundo a empresa)' => $this->target_audience,
            'Ticket médio' => $this->average_ticket,
            'Objectivo principal' => self::OBJECTIVOS[$this->main_goal] ?? $this->main_goal,
            'Verba mensal para anúncios' => $this->monthly_ad_budget !== null
                ? number_format((float) $this->monthly_ad_budget, 0, ',', '.').' Kz' : null,
            'Concorrentes indicados' => $this->competitors,
            'Tom de voz' => $this->tone_of_voice,
            'Activos de marca' => $this->brand_assets,
            'Notas da equipa' => $this->notes,
        ] as $rotulo => $valor) {
            if (filled($valor)) {
                $linhas[] = "- {$rotulo}: {$valor}";
            }
        }

        // O que a agência já apurou sobre a empresa (diagnóstico): base comum de todos os agentes.
        $dossie = ClientBrief::withoutGlobalScopes()->where('client_id', $this->id)->orderByDesc('version')->first();
        if ($dossie !== null) {
            $linhas[] = '';
            $linhas[] = "# Dossiê do cliente (v{$dossie->version}, preparado pela agência)";
            $linhas[] = Str::limit($dossie->content, self::MAX_DOSSIE);
        }

        return implode("\n", $linhas);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
