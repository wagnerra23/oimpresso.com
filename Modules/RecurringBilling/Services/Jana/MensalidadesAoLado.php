<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Services\Acesso\ContasDaPessoa;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\RecurringBilling\Http\Middleware\RecurringBillingLiberado;
use Modules\RecurringBilling\Services\PainelDasMensalidades;

/**
 * As mensalidades da empresa ao lado da conversa da Jana (e na resposta dela, pela
 * MensalidadesNaConversaTool): assinaturas ativas, faturas do mês, pagas sem NFS-e e assinaturas
 * sem nota configurada. A conta é a do {@see PainelDasMensalidades}.
 *
 * Não é um registro: o número do endereço é o mês, `AAAAMM` (202612 = dezembro de 2026); outro
 * número = o mês de hoje. A permissão é a da tela da Cobrança Recorrente: pacote
 * `recurringbilling_module` da empresa + `recurringbilling.access` da pessoa.
 */
final class MensalidadesAoLado implements FichaAoLado
{
    private const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public function __construct(private readonly PainelDasMensalidades $painel) {}

    public function tipo(): string
    {
        return 'mensalidades';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if ($businessId <= 0 || ! ($usuario->can('recurringbilling.access') || $usuario->can('superadmin'))
            || ! RecurringBillingLiberado::pacoteAtivo($businessId)) {
            return null;
        }
        $hoje = CarbonImmutable::now();
        $mes = self::mes($id) ?? $hoje->startOfMonth();
        $r = $this->painel->retrato($businessId, $mes, $hoje);
        $f = $r['faturas'];
        $parte = ContasDaPessoa::limitada($businessId, $usuario); // a tela Faturas também é só de quem vê todas as contas (US-FIN-102)
        $grupo = fn (array $g): string => $g['quantidade'].' · '.Ficha::reais($g['valor']);

        return new Ficha(
            caminho: 'Finanças › Cobrança recorrente',
            titulo: 'Mensalidades de '.self::MESES[$mes->month].' de '.$mes->year,
            campos: Ficha::campos([
                ['ativas', 'Assinaturas ativas', (string) $r['assinaturas_ativas']],
                ...($parte ? [] : [
                ['pagas', 'Faturas pagas', $grupo($f['pagas'])],
                ['em_aberto', 'Faturas em aberto', $grupo($f['em_aberto'])],
                ['vencidas', 'Faturas vencidas', $grupo($f['vencidas'])],
                ['sem_nfse', 'Pagas sem NFS-e', self::lista(array_map(
                    fn (array $p) => 'fatura '.$p['numero'].' ('.$p['cliente'].')', $r['pagas_sem_nfse'],
                ))],
                ]),
                ['sem_nota', 'Assinaturas sem nota configurada', self::lista(array_column($r['sem_nota_configurada'], 'cliente'))],
            ]),
            href: '/recurring-billing',
            rotuloDoLink: 'Abrir em Cobrança recorrente',
        );
    }

    /** `AAAAMM` válido → primeiro dia do mês; senão null. */
    public static function mes(int $id): ?CarbonImmutable
    {
        $ano = intdiv($id, 100);
        $m = $id % 100;

        return $ano >= 2000 && $ano <= 2100 && $m >= 1 && $m <= 12 ? CarbonImmutable::create($ano, $m, 1)->startOfDay() : null;
    }

    /** "Nenhuma" ou "N: a, b, c (+k)". @param  list<string>  $itens */
    private static function lista(array $itens): string
    {
        if ($itens === []) {
            return 'Nenhuma';
        }
        $mostra = array_slice($itens, 0, 5);
        $resto = count($itens) - count($mostra);

        return count($itens).': '.implode(', ', $mostra).($resto > 0 ? " (+{$resto})" : '');
    }
}
