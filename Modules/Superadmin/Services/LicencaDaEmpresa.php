<?php

declare(strict_types=1);

namespace Modules\Superadmin\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Superadmin\Entities\Subscription;

/**
 * US-RB-075 — a licença que vale hoje: a aprovada ou, na falta dela, a do teste grátis até o último dia do teste. Depois disso, sem
 * pagamento, a empresa perde o acesso como qualquer outra sem assinatura. Vale para a licença criada depois da decisão (`regras_novas`);
 * a de antes só entra com a chave ligada.
 */
final class LicencaDaEmpresa
{
    /** @param int|string|null $businessId */
    public static function vigente($businessId): ?Subscription
    {
        // O docblock legado de active_subscription() devolve um tipo inexistente; o real é first().
        /** @var Subscription|null $aprovada */
        $aprovada = Subscription::active_subscription($businessId);
        if ($aprovada !== null) {
            return $aprovada;
        }
        $cancelada = self::canceladaAindaPaga((int) $businessId);
        if ($cancelada !== null) {
            return $cancelada;
        }
        $teste = Subscription::where('business_id', (int) $businessId)->where('status', 'waiting')->whereNull('start_date')
            ->whereDate('trial_end_date', '>=', Carbon::today()->toDateString())->orderByDesc('id')->first();

        return $teste !== null && self::segueAsRegrasNovas($teste, 'superadmin_licencas.teste_com_modulos') ? self::comOPeriodoDoTeste($teste) : null;
    }

    /** Cancelada para de renovar, e o que foi pago vale até o fim. Sem o dia do cancelamento, ou por falta de pagamento, não vale. */
    private static function canceladaAindaPaga(int $businessId): ?Subscription
    {
        $hoje = Carbon::today()->toDateString();

        return ! self::temColuna('cancelada_em') ? null : Subscription::where('business_id', $businessId)->where('status', 'cancelled')->whereNotNull('cancelada_em')
            ->whereDate('start_date', '<=', $hoje)->whereDate('end_date', '>=', $hoje)->orderByDesc('start_date')->orderByDesc('id')->first();
    }

    /**
     * A licença em teste não tem início nem fim gravados, e quem conta o limite do plano ou mostra o período usa os dois. Aqui o período
     * é o do teste, só em memória: fica como valor original, então um save() nesta licença não grava as datas.
     */
    private static function comOPeriodoDoTeste(Subscription $teste): Subscription
    {
        $teste->setAttribute('start_date', Carbon::parse($teste->getAttribute('created_at') ?? 'today')->startOfDay());
        $teste->setAttribute('end_date', Carbon::parse($teste->getAttribute('trial_end_date'))->startOfDay());

        return $teste->syncOriginalAttributes(['start_date', 'end_date']);
    }

    /** Licença criada depois da decisão, ou qualquer uma com a chave ligada. Sem a coluna, vale só a chave. */
    public static function segueAsRegrasNovas(Subscription $licenca, string $chave): bool
    {
        return (bool) $licenca->getAttribute('regras_novas') || (bool) config($chave, false);
    }

    /** Toda licença criada pelo sistema a partir daqui nasce nas regras novas. Repetir o registro não muda nada. */
    public static function marcarAsNovas(): void
    {
        Subscription::creating(function (Subscription $s): void {
            if (! array_key_exists('regras_novas', $s->getAttributes()) && self::temColuna('regras_novas')) {
                $s->setAttribute('regras_novas', true);
            }
        });
    }

    public static function temColuna(string $coluna): bool
    {
        static $tem = [];
        $base = DB::connection()->getDriverName().':'.DB::connection()->getDatabaseName().':'.$coluna;

        // Só guarda o "sim": o "não" muda assim que a migration roda.
        return ($tem[$base] ?? false) || ($tem[$base] = Schema::hasColumn('subscriptions', $coluna));
    }
}
