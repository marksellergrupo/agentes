<?php

namespace App\Domain\Pipelines\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Estado de um passo de pipeline. */
enum StepStatus: string implements HasColor, HasLabel
{
    case Aguarda = 'aguarda';                    // à espera dos passos de que depende
    case EmExecucao = 'em_execucao';
    case AguardaAprovacao = 'aguarda_aprovacao'; // ponto de controlo no modo supervisionado
    case Concluido = 'concluido';
    case Falhou = 'falhou';
    case Rejeitado = 'rejeitado';

    /** O passo já entregou e os seguintes podem usar a entrega. */
    public function isDone(): bool
    {
        return $this === self::Concluido;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Aguarda => 'Na fila',
            self::EmExecucao => 'Em execução',
            self::AguardaAprovacao => 'Aguarda aprovação',
            self::Concluido => 'Concluído',
            self::Falhou => 'Falhou',
            self::Rejeitado => 'Rejeitado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aguarda => 'gray',
            self::EmExecucao => 'info',
            self::AguardaAprovacao => 'warning',
            self::Concluido => 'success',
            self::Falhou, self::Rejeitado => 'danger',
        };
    }
}
