<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Modules\RecurringBilling\Services\PainelDasMensalidades;

/**
 * Mensalidade paga há mais de `horas` horas (padrão 24) sem NFS-e despachada, de assinatura com nota
 * configurada (chave `nota` no metadata). Sinal da fonte `emitir_nfse_mensalidade` da Forja.
 *
 * Paga há mais de 30 dias não entra: é passado que o motor não tem como cobrar de ninguém. Nota
 * despachada que voltou com erro também não: essa já é o cartão da NfeRejeitadaFonte.
 *
 * Só leitura, só a empresa pedida, tabela ausente = vazio.
 */
final class MensalidadePagaSemNotaSinal implements SinaisDoModulo
{
    public const SINAL = 'mensalidade_paga_sem_nota';

    public function __construct(private readonly PainelDasMensalidades $painel) {}

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        $horas = max(1, (int) ($parametros['horas'] ?? 24));
        $comNota = array_flip($this->painel->assinaturasComNota($businessId));
        if ($comNota === []) {
            return [];
        }
        $pagas = $this->painel->pagasSemNfse($businessId, $hoje->startOfDay()->subDays(30), $hoje->subHours($horas));

        $fatos = [];
        foreach ($pagas as $p) {
            if (! isset($comNota[$p['subscription_id']])) {
                continue;
            }
            $fatos[] = [
                'referencia' => 'fatura:'.$p['fatura_id'],
                'dados' => $p + ['horas_sem_nota' => (int) floor(max(0, $hoje->getTimestamp() - CarbonImmutable::parse((string) $p['pago_em'])->getTimestamp()) / 3600)],
            ];
        }

        return $fatos;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        if (! str_starts_with($referencia, 'fatura:')) {
            return null;
        }

        return $this->painel->situacaoDaFatura($businessId, (int) substr($referencia, 7));
    }
}
