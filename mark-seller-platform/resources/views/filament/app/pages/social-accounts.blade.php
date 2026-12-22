@php
    $contas = $this->getContas();
    $porRede = collect($contas)->groupBy('platform');
    $noAdmin = $this instanceof \App\Filament\Resources\Clients\Pages\ClientSocialAccounts;
@endphp

<x-filament-panels::page>
    @unless ($this->configured())
        <x-filament::section>
            <p>A publicação automática ainda não está activa nesta plataforma. Enquanto isso, pode descarregar a arte e copiar a legenda de cada post aprovado.</p>
        </x-filament::section>
    @endunless

    @if ($erroLista)
        <x-filament::section>
            <p style="color:#dc2626">{{ $erroLista }}</p>
        </x-filament::section>
    @endif

    <x-filament::section>
        @if ($noAdmin)
            <x-slot name="heading">Redes desta empresa</x-slot>
            <x-slot name="description">Clique em "Ligar" e entre na conta da empresa (Instagram, Facebook…) para autorizar. Precisa dos acessos da empresa, ou faça a ligação ao lado do responsável. Só é preciso uma vez por rede.</x-slot>
        @else
            <x-slot name="heading">Ligue as redes da sua empresa</x-slot>
            <x-slot name="description">Só precisa de fazer isto uma vez. Depois de aprovar um post, escolhe as contas e publica ou agenda com um clique. A Mark Seller nunca publica nada sem a sua aprovação.</x-slot>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:1rem">
            @foreach ($this->getPlataformas() as $rede => $nome)
                <div style="border:1px solid rgba(120,113,108,.25);border-radius:18px;padding:1rem 1.1rem;display:flex;flex-direction:column;gap:.6rem">
                    <div style="display:flex;justify-content:space-between;align-items:center">
                        <strong style="font-size:1.05rem">{{ $nome }}</strong>
                        @if ($porRede->has($rede))
                            <x-filament::badge color="success">Ligado</x-filament::badge>
                        @else
                            <x-filament::badge color="gray">Por ligar</x-filament::badge>
                        @endif
                    </div>
                    @foreach ($porRede->get($rede, []) as $c)
                        <div style="font-size:.9rem;opacity:.8">{{ $c['username'] ? '@'.ltrim($c['username'], '@') : $c['nome'] }}</div>
                    @endforeach
                    <div>{{ ($this->ligarAction)(['rede' => $rede]) }}</div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
