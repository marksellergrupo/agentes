@php
    $r = $this->getResumo();
    $sub = $this->getEmpresa()->subscription;
    $pendente = $this->getPagamentoPendente();
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">O seu pacote</x-slot>

        @if ($sub)
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
                <div>
                    <div class="ms-k">Pacote</div>
                    <div class="ms-v">{{ $r['pacote'] }}</div>
                </div>
                <div>
                    <div class="ms-k">Estado</div>
                    <div class="ms-v"><x-filament::badge :color="$r['estado']->getColor()" style="display:inline-flex">{{ $r['estado']->getLabel() }}</x-filament::badge></div>
                </div>
                <div>
                    <div class="ms-k">Válido até</div>
                    <div class="ms-v">
                        {{ $r['termina']?->format('d/m/Y') ?? '-' }}
                        @if ($r['dias'] !== null && $sub->isUsable())
                            <small style="opacity:.7">({{ $r['dias'] }} {{ $r['dias'] === 1 ? 'dia' : 'dias' }})</small>
                        @endif
                    </div>
                </div>
                <div>
                    <div class="ms-k">Pedidos este mês</div>
                    <div class="ms-v">{{ $r['pedidos'] }} / {{ $r['limite_pedidos'] ?? 'ilimitados' }}</div>
                </div>
                <div>
                    <div class="ms-k">Pessoas</div>
                    <div class="ms-v">{{ $r['utilizadores'] }} / {{ $r['limite_utilizadores'] }}</div>
                </div>
            </div>
        @else
            <p>A empresa ainda não tem pacote. Escolha um abaixo.</p>
        @endif

        @if ($pendente)
            <div style="margin-top:1rem;padding:.75rem 1rem;border-radius:.75rem;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.35)">
                Comprovativo <strong>{{ $pendente->reference }}</strong> ({{ $pendente->plan?->name }}, {{ $pendente->formattedAmount() }})
                enviado {{ $pendente->created_at->diffForHumans() }}: a aguardar confirmação da Mark Seller.
            </div>
        @endif
    </x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:1rem">
        @foreach ($this->getPlanos() as $plan)
            <x-filament::section @class(['ms-plano', 'ms-destaque' => $plan->highlighted])>
                <x-slot name="heading">
                    {{ $plan->name }}
                    @if ($sub?->plan_id === $plan->id)
                        <x-filament::badge color="success" style="display:inline-flex;margin-left:.35rem">Actual</x-filament::badge>
                    @elseif ($plan->highlighted)
                        <x-filament::badge style="display:inline-flex;margin-left:.35rem">Recomendado</x-filament::badge>
                    @endif
                </x-slot>
                <x-slot name="description">{{ $plan->tagline }}</x-slot>

                <div style="font-size:1.6rem;font-weight:700;color:#fe5a03">
                    {{ $plan->formattedPrice() }}
                    @unless ($plan->isFree())
                        <small style="font-size:.8rem;font-weight:500;opacity:.7">/ {{ $plan->period_days }} dias</small>
                    @endunless
                </div>
                <ul style="margin:.75rem 0;padding-left:1.1rem;list-style:disc;font-size:.875rem;line-height:1.6">
                    @foreach ($plan->features ?? [] as $f)
                        <li>{{ $f }}</li>
                    @endforeach
                </ul>

                @unless ($plan->isFree())
                    {{ ($this->pagarAction)(['plan' => $plan->id]) }}
                @endunless
            </x-filament::section>
        @endforeach
    </div>

    {{ $this->table }}

    <style>
        .ms-k { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; opacity: .65 }
        .ms-v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem }
        .ms-destaque { outline: 2px solid #fe5a03; }
    </style>
</x-filament-panels::page>
