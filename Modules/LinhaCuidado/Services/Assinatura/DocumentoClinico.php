<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Assinatura;

/**
 * O documento que se assina: empresa dona, o texto canônico (JSON estável), a profissão de quem
 * responde por ele (chave de {@see \Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho::PROFISSOES})
 * e o registro do conselho impresso na assinatura.
 */
final class DocumentoClinico
{
    /**
     * @param  array{conselho: ?string, registro: ?string, uf: ?string}  $registro
     */
    public function __construct(
        public readonly int $businessId,
        public readonly string $texto,
        public readonly string $profissao,
        public readonly array $registro = ['conselho' => null, 'registro' => null, 'uf' => null],
    ) {}

    public function hash(): string
    {
        return hash('sha256', $this->texto);
    }

    /** JSON canônico: chaves na ordem dada, sem escapar acento nem barra. @param array<string, mixed> $dados */
    public static function json(array $dados): string
    {
        return (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}