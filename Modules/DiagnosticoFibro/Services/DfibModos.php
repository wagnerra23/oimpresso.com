<?php

namespace Modules\DiagnosticoFibro\Services;

use App\Utils\ModuleUtil;
use DomainException;
use Modules\DiagnosticoFibro\Entities\ModoTroca;

/**
 * Três modos por empresa com recusa automática (ADR 0458 D4 · US-DFIB-004). Regra única usada
 * pelo middleware e pela troca, para que acesso e gravação nunca discordem.
 */
class DfibModos
{
    public const PACOTE = 'diagnosticofibro_module';

    public const PERMISSAO = 'dfib.access';

    public const DESLIGADO = 'desligado';

    public const PESQUISA = 'pesquisa';

    public const PRODUCAO = 'producao';

    public function ultimaTroca(int $biz): ?ModoTroca
    {
        // SUPERADMIN: o filtro é o business_id explícito do argumento (middleware, CLI e fila).
        return ModoTroca::withoutGlobalScopes()->where('business_id', $biz)->orderByDesc('id')->first();
    }

    /** Modo que vale agora. Condição que deixou de valer derruba para desligado. */
    public function modoEfetivo(int $biz): string
    {
        $troca = $biz > 0 && $this->pacoteAtivo($biz) ? $this->ultimaTroca($biz) : null;
        if ($troca === null) {
            return self::DESLIGADO;
        }
        $condicao = $troca->only(['cep_parecer', 'protocolo', 'notificacao_anvisa']);

        return $this->motivoRecusa($biz, $troca->modo, $condicao, $troca->versao_algoritmo) === null ? $troca->modo : self::DESLIGADO;
    }

    /** @throws DomainException com a mensagem da recusa */
    public function trocar(int $biz, string $modo, array $condicao, ?int $userId): ModoTroca
    {
        $versao = (string) config('diagnosticofibro.versao_algoritmo');
        if (($motivo = $this->motivoRecusa($biz, $modo, $condicao, $versao)) !== null) {
            throw new DomainException($motivo);
        }

        return ModoTroca::withoutGlobalScopes()->create([ // SUPERADMIN: business_id explícito.
            'business_id' => $biz, 'modo' => $modo, 'versao_algoritmo' => $versao, 'user_id' => $userId,
        ] + array_intersect_key($condicao, array_flip(['cep_parecer', 'protocolo', 'notificacao_anvisa'])));
    }

    public function motivoRecusa(int $biz, string $modo, array $condicao, string $versao): ?string
    {
        $tem = static fn (string $k) => trim((string) ($condicao[$k] ?? '')) !== '';

        return match (true) {
            $modo === self::DESLIGADO => null,
            ! in_array($modo, [self::PESQUISA, self::PRODUCAO], true) => "Modo desconhecido: {$modo}.",
            ! $this->pacoteAtivo($biz) => 'A empresa não tem o pacote do módulo.',
            $modo === self::PESQUISA && (! $tem('cep_parecer') || ! $tem('protocolo')) => 'Modo pesquisa exige o número do parecer do CEP e o protocolo do estudo.',
            $modo === self::PESQUISA && $this->planoCobrado($biz) => 'Modo pesquisa não pode estar em plano cobrado: o uso é por contrato de centro de pesquisa.',
            $modo === self::PRODUCAO && ! $tem('notificacao_anvisa') => 'Modo produção exige o número da notificação na Anvisa.',
            $modo === self::PRODUCAO && ! in_array($versao, (array) config('diagnosticofibro.versoes_liberadas'), true) => "A versão {$versao} do algoritmo não está liberada no sistema de qualidade.",
            default => null,
        };
    }

    public function pacoteAtivo(int $biz): bool
    {
        return (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($biz, self::PACOTE, 'superadmin_package');
    }

    /** Assinatura vigente com preço > 0. */
    public function planoCobrado(int $biz): bool
    {
        // O docblock legado de active_subscription() devolve um tipo inexistente; o real é first().
        /** @var \Modules\Superadmin\Entities\Subscription|null $assinatura */
        $assinatura = \Modules\Superadmin\Entities\Subscription::active_subscription($biz);

        return $assinatura !== null && (float) $assinatura->package_price > 0;
    }
}
