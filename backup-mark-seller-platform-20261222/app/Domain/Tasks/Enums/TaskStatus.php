<?php

namespace App\Domain\Tasks\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use LogicException;

enum TaskStatus: string implements HasColor, HasLabel
{
    case Pendente = 'pendente';
    case EmExecucao = 'em_execucao';
    case Concluida = 'concluida';             // subtarefa entregue ao coordenador
    case AguardaAprovacao = 'aguarda_aprovacao';
    case Aprovada = 'aprovada';
    case Rejeitada = 'rejeitada';
    case Falhou = 'falhou';

    /** @return list<self> */
    public function transicoesPermitidas(): array
    {
        return match ($this) {
            self::Pendente => [self::EmExecucao, self::Falhou],
            self::EmExecucao => [self::AguardaAprovacao, self::Concluida, self::Falhou],
            // Pendente = a pessoa pediu alterações e a tarefa volta a correr.
            self::AguardaAprovacao => [self::Aprovada, self::Rejeitada, self::Pendente],
            self::Falhou => [self::Pendente],
            self::Rejeitada => [self::Pendente],
            self::Concluida, self::Aprovada => [],
        };
    }

    public function podeIrPara(self $novo): bool
    {
        return in_array($novo, $this->transicoesPermitidas(), true);
    }

    public function garantirTransicao(self $novo): void
    {
        if (! $this->podeIrPara($novo)) {
            throw new LogicException("Transição de estado inválida: {$this->value} → {$novo->value}");
        }
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendente => 'Na fila',
            self::EmExecucao => 'Em execução',
            self::Concluida => 'Concluída',
            self::AguardaAprovacao => 'Aguarda aprovação',
            self::Aprovada => 'Aprovada',
            self::Rejeitada => 'Rejeitada',
            self::Falhou => 'Falhou',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendente => 'gray',
            self::EmExecucao => 'info',
            self::Concluida => 'success',
            self::AguardaAprovacao => 'warning',
            self::Aprovada => 'success',
            self::Rejeitada => 'danger',
            self::Falhou => 'danger',
        };
    }
}
