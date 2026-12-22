<?php

namespace App\Domain\Pipelines\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Estado de um pipeline inteiro (ex.: o onboarding de uma empresa). */
enum PipelineStatus: string implements HasColor, HasLabel
{
    case EmExecucao = 'em_execucao';
    case AguardaAprovacao = 'aguarda_aprovacao'; // parado num ponto de controlo (modo supervisionado)
    case Parado = 'parado';                      // um passo falhou ou foi rejeitado: repetir para continuar
    case Concluido = 'concluido';

    public function getLabel(): string
    {
        return match ($this) {
            self::EmExecucao => 'Em execução',
            self::AguardaAprovacao => 'Aguarda a sua aprovação',
            self::Parado => 'Parado',
            self::Concluido => 'Concluído',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::EmExecucao => 'info',
            self::AguardaAprovacao => 'warning',
            self::Parado => 'danger',
            self::Concluido => 'success',
        };
    }
}
