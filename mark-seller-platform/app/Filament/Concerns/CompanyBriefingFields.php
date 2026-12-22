<?php

namespace App\Filament\Concerns;

use App\Domain\Clients\Models\Client;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Briefing da empresa: o ponto de partida dos agentes (nicho, mercado, público, estratégia).
 * Usado no registo, no perfil da empresa (portal) e na ficha do cliente (admin).
 */
final class CompanyBriefingFields
{
    public static function section(bool $exigirOferta = true): Section
    {
        return Section::make('Briefing para a agência')
            ->description('É daqui que os agentes partem para estudar o seu nicho, o mercado, os concorrentes e o público. Quanto mais concreto, melhor o diagnóstico.')
            ->columns(2)
            ->schema([
                Textarea::make('offer')->label('O que vende?')->rows(3)->maxLength(2000)->columnSpanFull()
                    ->required($exigirOferta)
                    ->placeholder('Produtos ou serviços principais, gamas de preço, o que o diferencia.'),
                TextInput::make('website')->label('Site')->url()->maxLength(255)->placeholder('https://'),
                TextInput::make('average_ticket')->label('Ticket médio')->maxLength(120)->placeholder('Ex.: 25.000 Kz por compra'),
                Textarea::make('social_links')->label('Redes sociais')->rows(2)->maxLength(1000)->columnSpanFull()
                    ->placeholder('Ex.: instagram.com/minhaloja · facebook.com/minhaloja'),
                Textarea::make('target_audience')->label('Quem são os seus clientes?')->rows(2)->maxLength(2000)->columnSpanFull()
                    ->placeholder('Ex.: mulheres 25-45 anos em Luanda, classe média, compram para a família.'),
                Select::make('main_goal')->label('Objectivo principal')->options(Client::OBJECTIVOS)->required($exigirOferta),
                TextInput::make('monthly_ad_budget')->label('Verba mensal para anúncios')->numeric()->minValue(0)->suffix('Kz')
                    ->helperText('Só para planear. Nenhuma campanha é activada sem a sua confirmação.'),
                Textarea::make('competitors')->label('Concorrentes que conhece')->rows(2)->maxLength(1000)->columnSpanFull(),
                Radio::make('autonomy')->label('Como quer que a agência trabalhe?')->options(Client::AUTONOMIA)
                    ->default('automatico')->required()->columnSpanFull(),
            ]);
    }
}
