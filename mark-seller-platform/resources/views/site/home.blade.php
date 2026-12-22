<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mark Seller · A sua agência de marketing com inteligência artificial</title>
    <meta name="description" content="Uma agência de marketing e publicidade completa, com agentes de inteligência artificial, controlada pela sua empresa. Escolha o pacote e comece hoje.">
    <link rel="icon" href="{{ asset('img/mark-seller.webp') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@1,500;1,600&family=Inter:wght@400;500;600&family=Poppins:wght@400;500;600&display=swap">
    <style>
        :root {
            --o1: #ff4502; --o2: #fe5a03; --o3: #fe7803;
            --cream: #f2f1ec; --ink: #1b120c; --ink2: #241912; --muted: #6f6259;
            --grad: linear-gradient(135deg, #ff4502 0%, #fe5a03 52%, #fe7803 100%);
            --head: "Poppins", system-ui, sans-serif;
            --r: 28px;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; font-family: "Inter", system-ui, sans-serif; color: var(--ink); background: var(--cream); line-height: 1.6; }
        a { color: inherit; text-decoration: none; }
        h1, h2, h3 { font-family: var(--head); font-weight: 500; letter-spacing: -.03em; line-height: 1.1; margin: 0; }
        em.acc { font-family: "Cormorant Garamond", serif; font-style: italic; font-weight: 600; color: var(--o2); }
        .wrap { width: min(1180px, 92vw); margin: 0 auto; }

        /* topo */
        .top { position: sticky; top: 0; z-index: 10; background: rgba(242, 241, 236, .85); backdrop-filter: blur(12px); border-bottom: 1px solid rgba(27, 18, 12, .06); }
        .top .wrap { display: flex; align-items: center; justify-content: space-between; height: 72px; }
        .top img { height: 40px; }
        .top nav { display: flex; gap: 1.5rem; align-items: center; font-size: .95rem; }
        .top nav a:not(.btn) { opacity: .75; }
        .top nav a:not(.btn):hover { opacity: 1; color: var(--o2); }

        .btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; padding: .8rem 1.4rem; border-radius: 999px; font-weight: 600; font-size: .95rem; transition: transform .2s, box-shadow .2s; border: 0; cursor: pointer; }
        .btn-p { background: var(--grad); color: #fff; box-shadow: 0 10px 30px -10px rgba(254, 90, 3, .7); }
        .btn-p:hover { transform: translateY(-2px); box-shadow: 0 14px 34px -10px rgba(254, 90, 3, .85); }
        .btn-g { background: transparent; border: 1.5px solid rgba(27, 18, 12, .2); }
        .btn-g:hover { border-color: var(--o2); color: var(--o2); }

        /* hero */
        .hero { padding: 90px 0 70px; }
        .hero .wrap { display: grid; grid-template-columns: 1.15fr .85fr; gap: 3rem; align-items: center; }
        .tag { display: inline-block; padding: .35rem .9rem; border-radius: 999px; background: rgba(254, 90, 3, .1); color: var(--o2); font-weight: 600; font-size: .8rem; letter-spacing: .04em; text-transform: uppercase; }
        .hero h1 { font-size: clamp(40px, 5.6vw, 72px); margin: 1.2rem 0; }
        .hero p.lead { font-size: 1.15rem; color: var(--muted); max-width: 36rem; }
        .hero .ctas { display: flex; gap: .8rem; margin-top: 2rem; flex-wrap: wrap; }
        .card-ink { background: var(--ink); color: #f6efe9; border-radius: var(--r); padding: 2rem; position: relative; overflow: hidden; }
        .card-ink::before { content: ""; position: absolute; inset: 0; background-image: linear-gradient(rgba(255,255,255,.04) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.04) 1px, transparent 1px); background-size: 28px 28px; }
        .card-ink > * { position: relative; }
        .flow { list-style: none; padding: 0; margin: 0; display: grid; gap: .9rem; }
        .flow li { display: flex; gap: .9rem; align-items: flex-start; background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.08); border-radius: 18px; padding: .9rem 1rem; }
        .flow b { display: grid; place-items: center; flex: none; width: 34px; height: 34px; border-radius: 50%; background: var(--grad); color: #fff; font-family: var(--head); }
        .flow small { display: block; opacity: .65; }

        section { padding: 80px 0; }
        .sec-h { max-width: 44rem; margin-bottom: 2.6rem; }
        .sec-h h2 { font-size: clamp(30px, 3.6vw, 46px); margin: .8rem 0; }
        .sec-h p { color: var(--muted); font-size: 1.05rem; margin: 0; }

        .steps { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.2rem; }
        .step { background: #fff; border-radius: 22px; padding: 1.6rem; border: 1px solid rgba(27, 18, 12, .06); }
        .step .n { font-family: var(--head); font-size: 2.2rem; background: var(--grad); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .step h3 { font-size: 1.15rem; margin: .4rem 0; }
        .step p { color: var(--muted); margin: 0; font-size: .95rem; }

        .dark { background: var(--ink); color: #f6efe9; }
        .dark .sec-h p { color: rgba(246, 239, 233, .65); }
        .areas { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; }
        .area { border: 1px solid rgba(255,255,255,.1); border-radius: 20px; padding: 1.2rem; background: rgba(255,255,255,.03); transition: border-color .2s, transform .2s; }
        .area:hover { border-color: var(--o2); transform: translateY(-3px); }
        .area span { font-family: var(--head); color: var(--o3); font-size: .85rem; }
        .area h3 { font-size: 1rem; margin: .3rem 0; }
        .area p { margin: 0; font-size: .85rem; opacity: .65; }

        .plans { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.2rem; align-items: stretch; }
        .plan { background: #fff; border-radius: var(--r); padding: 2rem 1.6rem; border: 1px solid rgba(27, 18, 12, .07); display: flex; flex-direction: column; position: relative; }
        .plan.hl { background: var(--ink); color: #f6efe9; border: 0; box-shadow: 0 30px 60px -30px rgba(254, 90, 3, .6); transform: translateY(-8px); }
        .plan .badge { position: absolute; top: -12px; left: 1.6rem; background: var(--grad); color: #fff; font-size: .75rem; font-weight: 600; padding: .3rem .8rem; border-radius: 999px; }
        .plan h3 { font-size: 1.4rem; }
        .plan .tl { color: var(--muted); font-size: .92rem; min-height: 2.8em; margin: .4rem 0 1rem; }
        .plan.hl .tl { color: rgba(246, 239, 233, .65); }
        .price { font-family: var(--head); font-size: 2.2rem; letter-spacing: -.03em; }
        .price { font-size: 2rem; }
        .price small { font-family: "Inter"; font-size: .85rem; opacity: .6; letter-spacing: 0; display: inline-block; white-space: nowrap; }
        .plan ul { list-style: none; padding: 0; margin: 1.4rem 0 1.8rem; display: grid; gap: .55rem; font-size: .93rem; flex: 1; }
        .plan li::before { content: "✓"; color: var(--o2); font-weight: 700; margin-right: .55rem; }
        .plan .btn { width: 100%; }
        .plan.hl .btn-g { border-color: rgba(255,255,255,.3); color: #fff; }

        .note { margin-top: 1.6rem; color: var(--muted); font-size: .9rem; text-align: center; }

        .cta { background: var(--grad); color: #fff; border-radius: var(--r); padding: 3.5rem; display: flex; align-items: center; justify-content: space-between; gap: 2rem; flex-wrap: wrap; }
        .cta h2 { font-size: clamp(28px, 3.2vw, 42px); }
        .cta .btn { background: var(--ink); color: #fff; }

        footer { padding: 40px 0; color: var(--muted); font-size: .9rem; }
        footer .wrap { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }

        @media (max-width: 900px) {
            .hero .wrap { grid-template-columns: 1fr; }
            .steps, .areas { grid-template-columns: 1fr 1fr; }
            .top nav a:not(.btn) { display: none; }
            .plan.hl { transform: none; }
        }
        @media (max-width: 560px) { .steps, .areas { grid-template-columns: 1fr; } .cta { padding: 2rem; } }
    </style>
</head>
<body>
<header class="top">
    <div class="wrap">
        <a href="{{ url('/') }}"><img src="{{ asset('img/mark-seller.webp') }}" alt="Mark Seller"></a>
        <nav>
            <a href="#como-funciona">Como funciona</a>
            <a href="#areas">Áreas</a>
            <a href="#pacotes">Pacotes</a>
            <a href="{{ url('/app/login') }}">Entrar</a>
            <a class="btn btn-p" href="#pacotes">Começar</a>
        </nav>
    </div>
</header>

<main>
    <section class="hero">
        <div class="wrap">
            <div>
                <span class="tag">Agência de marketing com IA</span>
                <h1>Uma agência inteira, <em class="acc">controlada</em> pela sua empresa.</h1>
                <p class="lead">Estratégia, campanhas, conteúdos, anúncios, redes sociais e vendas. Faz o pedido e uma equipa de agentes de inteligência artificial, organizada como uma agência a sério, prepara a entrega para aprovar.</p>
                <div class="ctas">
                    <a class="btn btn-p" href="#pacotes">Ver pacotes</a>
                    <a class="btn btn-g" href="#como-funciona">Como funciona</a>
                </div>
            </div>
            <div class="card-ink">
                <ul class="flow">
                    <li><b>1</b><div>Pedido da empresa<small>"Preciso de uma campanha de Natal para o Instagram."</small></div></li>
                    <li><b>2</b><div>Director-Geral distribui<small>Marketing, Design, Tráfego pago, Redes sociais…</small></div></li>
                    <li><b>3</b><div>Especialistas trabalham<small>Cada área entrega a sua parte, em minutos.</small></div></li>
                    <li><b>4</b><div>A empresa aprova<small>Aprova, pede alterações ou rejeita. Nada sai sem o seu ok.</small></div></li>
                </ul>
            </div>
        </div>
    </section>

    <section id="como-funciona">
        <div class="wrap">
            <div class="sec-h">
                <span class="tag">Como funciona</span>
                <h2>Em 4 passos tem a sua <em class="acc">agência</em> a trabalhar.</h2>
                <p>Sem contratos longos nem reuniões intermináveis. Tudo num portal só da sua empresa.</p>
            </div>
            <div class="steps">
                <div class="step"><div class="n">01</div><h3>Escolha o pacote</h3><p>Comece pelo período experimental grátis ou escolha o pacote à medida do seu negócio.</p></div>
                <div class="step"><div class="n">02</div><h3>Crie a conta da empresa</h3><p>Indique o sector, o público e o tom de voz. Os agentes usam isto em todos os pedidos.</p></div>
                <div class="step"><div class="n">03</div><h3>Faça os pedidos</h3><p>Descreva o que precisa. A equipa de agentes organiza-se e prepara a entrega.</p></div>
                <div class="step"><div class="n">04</div><h3>Aprove e use</h3><p>Reveja, peça alterações e aprove. Acompanhe tudo, com a sua equipa, no portal.</p></div>
            </div>
        </div>
    </section>

    <section id="areas" class="dark">
        <div class="wrap">
            <div class="sec-h">
                <span class="tag">{{ $areas->count() }} áreas · {{ $totalAgentes }} agentes</span>
                <h2>Todas as áreas de uma agência, <em class="acc">numa só</em> equipa.</h2>
                <p>Cada área tem um director e especialistas com funções, limites e formatos de entrega definidos.</p>
            </div>
            <div class="areas">
                @foreach ($areas as $a)
                    <div class="area">
                        <span>{{ $a->code }}</span>
                        <h3>{{ $a->name }}</h3>
                        <p>{{ $a->purpose }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section id="pacotes">
        <div class="wrap">
            <div class="sec-h">
                <span class="tag">Pacotes</span>
                <h2>Escolha o pacote e <em class="acc">comece hoje</em>.</h2>
                <p>Preços em Kwanzas. Pode mudar de pacote quando quiser.</p>
            </div>
            <div class="plans">
                @foreach ($planos as $p)
                    <div @class(['plan', 'hl' => $p->highlighted])>
                        @if ($p->highlighted)<span class="badge">Mais escolhido</span>@endif
                        <h3>{{ $p->name }}</h3>
                        <div class="tl">{{ $p->tagline }}</div>
                        <div class="price">
                            {{ $p->formattedPrice() }}
                            @unless ($p->isFree())<small>/ {{ $p->period_days }} dias</small>@endunless
                        </div>
                        @if ($p->isFree())
                            <small style="opacity:.6">{{ $p->period_days }} dias para experimentar</small>
                        @elseif ($p->trial_days > 0)
                            <small style="opacity:.6">{{ $p->trial_days }} dias grátis para começar</small>
                        @endif
                        <ul>
                            @foreach ($p->features ?? [] as $f)
                                <li>{{ $f }}</li>
                            @endforeach
                        </ul>
                        <a @class(['btn', 'btn-p' => $p->highlighted, 'btn-g' => ! $p->highlighted]) href="{{ route('comecar', $p) }}">
                            {{ $p->isFree() ? 'Experimentar grátis' : 'Escolher '.$p->name }}
                        </a>
                    </div>
                @endforeach
            </div>
            <p class="note">Pagamento por transferência, depósito ou Multicaixa Express. O pacote fica activo assim que confirmarmos o comprovativo.</p>
        </div>
    </section>

    <section>
        <div class="wrap">
            <div class="cta">
                <h2>Pronto para ter a sua agência a trabalhar?</h2>
                <a class="btn" href="{{ url('/app/register') }}">Criar conta grátis</a>
            </div>
        </div>
    </section>
</main>

<footer>
    <div class="wrap">
        <span>© {{ date('Y') }} Mark Seller Angola · Luanda</span>
        <span><a href="{{ url('/app/login') }}">Portal das empresas</a> · <a href="{{ url('/admin') }}">Equipa Mark Seller</a></span>
    </div>
</footer>
</body>
</html>
