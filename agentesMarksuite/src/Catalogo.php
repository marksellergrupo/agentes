<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

use InvalidArgumentException;

/**
 * Catálogo das áreas e fichas dos agentes (config/agentes.php).
 */
final class Catalogo
{
    /** @var array<string, array{nome: string, proposito: string}> */
    private array $areas;

    /** @var array<string, array<string, mixed>> */
    private array $agentes;

    public function __construct(array $dados)
    {
        $this->areas = $dados['areas'];
        $this->agentes = $dados['agentes'];
    }

    public static function carregar(string $ficheiro): self
    {
        return new self(require $ficheiro);
    }

    /** @return array<string, mixed> */
    public function agente(string $id): array
    {
        if (!isset($this->agentes[$id])) {
            throw new InvalidArgumentException("Agente desconhecido: {$id}");
        }

        return $this->agentes[$id] + ['id' => $id];
    }

    public function existe(string $id): bool
    {
        return isset($this->agentes[$id]);
    }

    /** @return array<string, array<string, mixed>> */
    public function todos(): array
    {
        $lista = [];
        foreach ($this->agentes as $id => $ficha) {
            $lista[$id] = $ficha + ['id' => $id];
        }

        return $lista;
    }

    /** @return array<string, array{nome: string, proposito: string}> */
    public function areas(): array
    {
        return $this->areas;
    }

    /** @return array{nome: string, proposito: string} */
    public function area(string $codigo): array
    {
        return $this->areas[$codigo];
    }

    /**
     * Ids dos agentes que este agente pode delegar ('*' = todos, 'area:NN' = a sua área).
     *
     * @return list<string>
     */
    public function subordinados(string $id): array
    {
        $regra = $this->agente($id)['coordena'] ?? null;

        if ($regra === null) {
            return [];
        }

        $ids = array_keys($this->agentes);

        if (str_starts_with($regra, 'area:')) {
            $area = substr($regra, 5);
            $ids = array_filter($ids, fn (string $outro) => $this->agentes[$outro]['area'] === $area);
        }

        return array_values(array_filter($ids, fn (string $outro) => $outro !== $id));
    }
}
