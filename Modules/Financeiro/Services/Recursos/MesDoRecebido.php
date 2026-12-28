<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * UC-FUNI-44: mudar o vencimento de uma conta recebida (ou paga) em parte muda o prazo do que falta, e não o mês do que já
 * entrou. O título guarda, para cada baixa que já tinha, o vencimento que valia. A baixa não muda: ela é append-only.
 */
final class MesDoRecebido
{
    /** `metadata` do título: [id da baixa => vencimento que valia quando ela entrou]. */
    private const CHAVE = 'recebido_vencia';

    public static function vigiar(): void
    {
        Titulo::updating(function (Titulo $t): void {
            $guardado = (array) (json_decode((string) $t->getRawOriginal('metadata'), true)[self::CHAVE] ?? []);
            $vencia = $guardado;
            // Conta que está e continua encerrada não tem o que falta: segue inteira o vencimento, como sempre.
            $encerrada = in_array($t->getRawOriginal('status'), ['quitado', 'cancelado'], true) && in_array($t->status, ['quitado', 'cancelado'], true);
            if ($t->isDirty('vencimento') && ! $encerrada && $t->getRawOriginal('vencimento') !== null) {
                $data = substr((string) $t->getRawOriginal('vencimento'), 0, 10);
                TituloBaixa::semEstornadas(TituloBaixa::withoutGlobalScope(BusinessScopeImpl::class))
                    ->where('business_id', $t->business_id)->where('titulo_id', $t->id)->pluck('id')
                    ->each(function ($id) use (&$vencia, $data): void {
                        $vencia[(int) $id] ??= $data;
                    });
            }
            // Quem regrava a conta a partir da origem monta o metadata do zero: o que estava guardado volta.
            if ($vencia !== [] && (array) (($t->metadata ?? [])[self::CHAVE] ?? []) !== $vencia) {
                $t->setAttribute('metadata', array_replace((array) ($t->metadata ?? []), [self::CHAVE => $vencia]));
            }
        });
    }

    /** @return array<int, string> baixa => vencimento em que ela conta; quase sempre vazio */
    public static function mudaram(int $businessId): array
    {
        return Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->whereNotNull('metadata->'.self::CHAVE)->pluck('metadata')
            ->reduce(fn (array $tudo, $meta) => $tudo + (array) ($meta[self::CHAVE] ?? []), []);
    }

    /**
     * Baixas do período pelo vencimento: o do título, menos nas que guardaram o seu.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<TituloBaixa>  $baixas
     * @param  array<int, string>  $mudaram
     * @param  \Closure  $doTitulo  recebe a consulta do título e põe o filtro de vencimento
     */
    public static function filtrar($baixas, array $mudaram, string $de, string $ate, \Closure $doTitulo): void
    {
        if ($mudaram === []) {
            $baixas->whereHas('titulo', $doTitulo);

            return;
        }
        $dentro = array_keys(array_filter($mudaram, fn (string $dia) => $dia >= $de && $dia <= $ate));
        $baixas->where(fn ($q) => $q
            ->where(fn ($a) => $a->whereNotIn('fin_titulo_baixas.id', array_keys($mudaram))->whereHas('titulo', $doTitulo))
            ->orWhereIn('fin_titulo_baixas.id', $dentro));
    }
}
