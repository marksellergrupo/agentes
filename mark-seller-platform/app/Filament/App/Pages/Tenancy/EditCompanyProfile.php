<?php

namespace App\Filament\App\Pages\Tenancy;

use App\Domain\Clients\Models\Client;
use App\Filament\Concerns\CompanyBriefingFields;
use App\Models\User;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Perfil da empresa: os agentes usam estes dados (sector, tom de voz…) em todos os pedidos. */
class EditCompanyProfile extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return 'Perfil da empresa';
    }

    public static function canView(Model $tenant): bool
    {
        $user = Auth::user();

        return $user instanceof User && $tenant instanceof Client && $user->canManageCompany($tenant->id);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados da empresa')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome da empresa')->required()->maxLength(120)->columnSpanFull(),
                    TextInput::make('sector')->label('Sector de actividade')->maxLength(120),
                    TextInput::make('location')->label('Localização')->maxLength(120),
                    TextInput::make('nif')->label('NIF')->maxLength(30),
                    TextInput::make('phone')->label('Telefone / WhatsApp')->tel()->maxLength(30),
                    TextInput::make('email')->label('Email da empresa')->email()->maxLength(120)->columnSpanFull(),
                ]),
            CompanyBriefingFields::section(),
            Section::make('Para os agentes')
                ->description('Quanto mais completo, melhor o trabalho dos agentes.')
                ->schema([
                    Textarea::make('tone_of_voice')->label('Tom de voz da marca')->rows(3)
                        ->placeholder('Ex.: próximo e confiante, sem gírias, trata o cliente por "você".'),
                    Textarea::make('notes')->label('Sobre a empresa')->rows(5)
                        ->placeholder('Produtos/serviços, público-alvo, concorrentes, diferenciais, preços de referência…'),
                ]),
        ]);
    }
}
