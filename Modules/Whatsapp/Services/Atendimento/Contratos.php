<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * Contrato de suporte do cliente: prazo próprio e horas por mês. Diz se ele tem suporte antes de
 * atender e quanto já usou. Não cobra nada: o que passou é mostrado, cobrar é da mensalidade.
 */
final class Contratos
{
    public function __construct(private readonly RecursosDoAtendimento $recursos) {}

    public function vigente(int $biz, int $contactId, ?Carbon $dia = null): ?object
    {
        if (! $this->recursos->ligado($biz, 'contratos')) {
            return null;
        }
        $dia = ($dia ?? now())->toDateString();

        return DB::table('whatsapp_contratos_de_suporte')->where('business_id', $biz)->where('contact_id', $contactId)->where('ativo', true)
            ->where('inicio', '<=', $dia)->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', $dia))->orderByDesc('id')->first();
    }

    public function prazoDoCliente(int $biz, int $contactId): ?int
    {
        $prazo = $this->vigente($biz, $contactId)?->prazo_minutos;

        return $prazo === null ? null : (int) $prazo;
    }

    /** @return array{tem: bool, nome: ?string, fim: ?string, minutos_por_mes: ?int, usados: int, a_parte: int, saldo: ?int, prazo_minutos: ?int} */
    public function situacao(int $biz, int $contactId, ?Carbon $mes = null): array
    {
        $mes ??= now();
        $c = $this->vigente($biz, $contactId, $mes);
        $usos = DB::table('whatsapp_apontamentos')->where('business_id', $biz)->where('contact_id', $contactId)
            ->whereBetween('dia', [$mes->copy()->startOfMonth()->toDateString(), $mes->copy()->endOfMonth()->toDateString()])
            ->selectRaw('COALESCE(SUM(CASE WHEN a_parte = 0 THEN minutos END), 0) as usados, COALESCE(SUM(CASE WHEN a_parte = 1 THEN minutos END), 0) as a_parte')->first();
        $franquia = $c?->minutos_por_mes === null ? null : (int) $c->minutos_por_mes;

        return [
            'tem' => $c !== null, 'nome' => $c?->nome, 'fim' => $c?->fim, 'minutos_por_mes' => $franquia,
            'usados' => (int) $usos->usados, 'a_parte' => (int) $usos->a_parte,
            'saldo' => $franquia === null ? null : $franquia - (int) $usos->usados,
            'prazo_minutos' => $c?->prazo_minutos === null ? null : (int) $c->prazo_minutos,
        ];
    }
}
