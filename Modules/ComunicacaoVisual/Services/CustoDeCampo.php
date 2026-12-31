<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Quanto a rua custou em cada OS, previsto e real, e quanto cada instalador ganhou (US-COMVIS-064). Só lê.
 *
 *   mão de obra = minutos no local × pessoas da equipe × custo da hora (regra "custo_hora_campo")
 *   material    = Σ custo do lote das baixas feitas no local
 *   danos       = Σ custo dos danos que foram da gráfica
 *   terceiros   = Σ combinado com o instalador terceirizado nos serviços concluídos (US-COMVIS-076)
 *   previsto    = o que o orçamento cobrou de instalação (é o teto do que a rua pode gastar)
 *
 * Contas em centavos inteiros, arredonda uma vez por parcela. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class CustoDeCampo
{
    /** @return array{previsto: string, mao_de_obra: string, material: string, danos: string, terceiros: string, total: string, horas: float, sem_custo_da_hora: bool} */
    public function daOs(int $businessId, int $osId): array
    {
        $hora = self::regra($businessId, 'custo_hora_campo');
        $minutos = 0; // minutos × pessoas
        foreach (DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $osId)->whereNull('deleted_at')->where('minutos_no_local', '>', 0)->get(['minutos_no_local', 'equipe_user_ids_json']) as $i) {
            $minutos += (int) $i->minutos_no_local * max(1, count(json_decode((string) $i->equipe_user_ids_json, true) ?: []));
        }
        $soma = fn (string $tipo) => self::centavos(DB::table('comvis_ocorrencias')->where('business_id', $businessId)->where('os_id', $osId)->where('tipo', $tipo)
            ->when($tipo === 'dano', fn ($q) => $q->where('responsavel', 'grafica'))->sum('custo'));
        $p = ['mao_de_obra' => intdiv($minutos * self::centavos($hora ?? 0) * 2 + 60, 120), 'material' => $soma('material'), 'danos' => $soma('dano'),
            'terceiros' => self::centavos(DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $osId)->whereNull('deleted_at')->whereNotNull('parceiro_id')->where('status', 'concluida')->sum('parceiro_valor'))];
        $previsto = self::centavos(DB::table('comvis_os as o')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('o.id', $osId)->value('q.custo_instalacao') ?? 0);

        return array_map([self::class, 'reais'], ['previsto' => $previsto] + $p + ['total' => array_sum($p)]) + ['horas' => round($minutos / 60, 2), 'sem_custo_da_hora' => $minutos > 0 && $hora === null];
    }

    /**
     * Desempenho e pagamento por pessoa no período: só instalação concluída paga, e a refação de garantia não conta.
     *
     * @return list<array{user_id: int, nome: string, instalacoes: int, refacoes: int, no_prazo: int, remarcadas: int, horas: float, a_pagar: string}>
     */
    public function porInstalador(int $businessId, Carbon $de, Carbon $ate): array
    {
        $valor = self::centavos(self::regra($businessId, 'pagamento_instalacao') ?? 0);
        $linhas = DB::table('cv_instalacoes as i')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'i.os_id', $businessId))->leftJoin('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->whereNull('i.deleted_at')->where('i.status', 'concluida')->where('i.data_realizada', '>=', $de->copy()->startOfDay())->where('i.data_realizada', '<', $ate->copy()->addDay()->startOfDay())
            ->get(['i.id', 'i.equipe_user_ids_json', 'i.ida', 'i.data_realizada', 'i.minutos_no_local', 'o.data_prazo']);
        $remarcadas = DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('tipo', 'instalacao_remarcada')->whereIn('instalacao_id', $linhas->pluck('id'))->distinct()->pluck('instalacao_id')->flip();
        $p = [];
        foreach ($linhas as $i) {
            foreach (array_map('intval', json_decode((string) $i->equipe_user_ids_json, true) ?: []) as $u) {
                $p[$u] ??= ['instalacoes' => 0, 'refacoes' => 0, 'no_prazo' => 0, 'remarcadas' => 0, 'minutos' => 0];
                $p[$u]['minutos'] += (int) $i->minutos_no_local;
                if ($i->ida === 'garantia') {
                    $p[$u]['refacoes']++;

                    continue;
                }
                $p[$u]['instalacoes']++;
                $p[$u]['no_prazo'] += $i->data_prazo === null || Carbon::parse($i->data_realizada)->toDateString() <= Carbon::parse($i->data_prazo)->toDateString() ? 1 : 0;
                $p[$u]['remarcadas'] += $remarcadas->has($i->id) ? 1 : 0;
            }
        }
        $saida = [];
        foreach (DB::table('users')->where('business_id', $businessId)->whereIn('id', array_keys($p))->orderBy('first_name')->orderBy('id')->get(['id', 'first_name', 'last_name']) as $u) {
            $x = $p[(int) $u->id];
            $saida[] = ['user_id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name), 'instalacoes' => $x['instalacoes'], 'refacoes' => $x['refacoes'], 'no_prazo' => $x['no_prazo'],
                'remarcadas' => $x['remarcadas'], 'horas' => round($x['minutos'] / 60, 2), 'a_pagar' => self::reais($x['instalacoes'] * $valor)];
        }

        return $saida;
    }

    private static function regra(int $businessId, string $tipo): ?string
    {
        $hoje = Carbon::today()->toDateString();
        $v = DB::table('comvis_regras_preco')->where('business_id', $businessId)->where('tipo', $tipo)->where('ativo', true)
            ->where(fn ($q) => $q->whereNull('vale_de')->orWhere('vale_de', '<=', $hoje))->where(fn ($q) => $q->whereNull('vale_ate')->orWhere('vale_ate', '>=', $hoje))->orderByDesc('id')->value('valor');

        return $v === null ? null : (string) $v;
    }

    private static function centavos(string|int|float $v): int
    {
        return (int) round((float) $v * 100);
    }

    private static function reais(int $c): string
    {
        return sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    }
}
