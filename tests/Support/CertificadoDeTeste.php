<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Services\CertificadoService;

/** O certificado da empresa nos testes da nota de serviço, que não assina nada: só diz até quando vale. */
final class CertificadoDeTeste
{
    /** @param string|null $quando até quando vale ('+1 year', '-2 days'); null = a empresa não tem certificado */
    public static function usar(?string $quando = '+1 year'): void
    {
        $c = \Mockery::mock(CertificadoService::class);
        $c->shouldReceive('certificadoAtivo')->andReturn($quando === null ? null : new NfeCertificado(['valido_ate' => now()->modify($quando)]));
        $c->shouldReceive('carregarCertificado')->andReturn(['pfx_binary' => 'x', 'senha' => 'x', 'valido_ate' => now()->addYear(), 'source' => 'teste']);
        app()->instance(CertificadoService::class, $c);
    }
}
