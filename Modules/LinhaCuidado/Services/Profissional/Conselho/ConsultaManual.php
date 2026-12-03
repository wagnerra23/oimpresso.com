<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Profissional\Conselho;

use Modules\LinhaCuidado\Contracts\ConsultaDoConselho;

/**
 * Driver padrão (US-LC-017 · ADR 0472): nenhum conselho oferece API pública estável de consulta,
 * então o sistema não confere sozinho e não raspa site. Uma pessoa com a permissão
 * `linhacuidado.profissionais` abre a consulta pública do conselho, confere e registra a situação
 * com a fonte ({@see \Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho::atestar()}).
 * Um driver automático por conselho entra atrás do mesmo contrato quando houver API contratada.
 */
final class ConsultaManual implements ConsultaDoConselho
{
    public function nome(): string
    {
        return 'manual';
    }

    public function consultar(string $conselho, string $numero, string $uf): ?array
    {
        return null;
    }
}