@php
    $run = $this->getRun();
    $dossie = $this->getDossie();
    $bloqueio = $run ? null : $this->getBloqueio();
    $md = fn (?string $t) => \Illuminate\Support\Str::markdown((string) $t, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
@endphp

<x-filament-panels::page>
    {{-- Actualiza sozinho enquanto os agentes trabalham --}}
    <div @if ($run && $run->status === \App\Domain\Pipelines\Enums\PipelineStatus::EmExecucao) wire:poll.5s @endif>
        <x-filament::section>
            <x-slot name="heading">Diagnóstico e estratégia inicial</x-slot>
            <x-slot name="description">
                Os agentes estudam o seu nicho, o mercado, os concorrentes e o público, definem o posicionamento,
                montam o dossiê da sua empresa e propõem o plano de marketing e de mídia. Nada é publicado nem gasto sem a sua confirmação.
            </x-slot>

            @if (! $run)
                <p>{{ $bloqueio ?? 'O diagnóstico ainda não começou. Use o botão "Começar diagnóstico".' }}</p>
            @else
                <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;margin-bottom:1rem">
                    <x-filament::badge :color="$run->status->getColor()" style="display:inline-flex">{{ $run->status->getLabel() }}</x-filament::badge>
                    <small style="opacity:.7">Começou {{ $run->started_at?->diffForHumans() }}</small>
                </div>

                @if ($run->error)
                    <div class="ms-aviso">{{ $run->error }}</div>
                @endif

                <ol class="ms-passos">
                    @foreach ($run->steps as $passo)
                        <li>
                            <div style="display:flex;justify-content:space-between;gap:1rem;align-items:center;flex-wrap:wrap">
                                <div>
                                    <strong>{{ $loop->iteration }}. {{ $passo->title() }}</strong>
                                    <small style="opacity:.7">· {{ $passo->task?->agent?->name ?? $passo->agent_code }}</small>
                                </div>
                                <div style="display:flex;gap:.5rem;align-items:center">
                                    <x-filament::badge :color="$passo->status->getColor()" style="display:inline-flex">{{ $passo->status->getLabel() }}</x-filament::badge>
                                    @if ($url = $this->taskUrl($passo->task_id))
                                        <x-filament::link :href="$url" size="sm">
                                            {{ $passo->status === \App\Domain\Pipelines\Enums\StepStatus::AguardaAprovacao ? 'Rever e aprovar' : 'Ver' }}
                                        </x-filament::link>
                                    @endif
                                </div>
                            </div>
                            @if ($passo->output && $passo->status->isDone())
                                <details style="margin-top:.5rem">
                                    <summary style="cursor:pointer;font-size:.875rem;opacity:.8">Ver entrega</summary>
                                    <div class="prose dark:prose-invert max-w-none" style="margin-top:.5rem">{!! $md($passo->output) !!}</div>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">Dossiê da sua empresa</x-slot>
        <x-slot name="description">A referência que todos os agentes usam em cada pedido. Para corrigir alguma coisa, actualize o perfil da empresa e refaça o diagnóstico.</x-slot>

        @if ($dossie)
            <small style="opacity:.7">Versão {{ $dossie->version }} · {{ $dossie->created_at->format('d/m/Y H:i') }}</small>
            <div class="prose dark:prose-invert max-w-none" style="margin-top:.75rem">{!! $md($dossie->content) !!}</div>
        @else
            <p>O dossiê fica pronto no fim do diagnóstico.</p>
        @endif
    </x-filament::section>

    <style>
        .ms-passos { list-style: none; padding: 0; margin: 0; display: grid; gap: .75rem }
        .ms-passos > li { padding: .75rem 1rem; border: 1px solid rgba(120,113,108,.25); border-radius: .75rem }
        .ms-aviso { margin-bottom: 1rem; padding: .75rem 1rem; border-radius: .75rem; background: rgba(239,68,68,.1); border: 1px solid rgba(239,68,68,.35) }
    </style>
</x-filament-panels::page>
