<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Vestuario\Exceptions\RemarcacaoRecusada;
use Modules\Vestuario\Services\Remarcacao;

/**
 * Remarcação programada pelo giro (chave `remarcacao_programada`, G07). A loja define as faixas ("há 60 dias na loja e vendeu até
 * 40%: 20%"), a tela sugere, a pessoa escolhe as peças e o dia, e no dia o preço muda pelo mesmo serviço da Remarcação
 * (lote com o preço de antes, que dá para reverter). Nada muda de preço sem alguém aprovar a lista.
 *
 *   dias  = desde a última entrada da peça (compra ou estoque inicial);
 *   giro  = vendido desde essa entrada ÷ (vendido + saldo de agora), somando os tamanhos e as lojas;
 *   faixa = a de maior desconto entre as que a peça alcança;
 *   preço = cheio × (1 − desconto). O cheio é o de antes da primeira remarcação que ainda vale: 20% depois de 10% é 20% do
 *           cheio, e não desconto sobre desconto. Peça que já custa isso ou menos não é sugerida.
 *
 * Tier 0: empresa recebida em tudo.
 */
final class RemarcacaoProgramada
{
    public const REGRA = 'remarcacao_programada';

    private const LIMITE = 300;

    /** Quantos dias depois do combinado a remarcação ainda pode rodar (servidor parado no fim de semana, por exemplo). */
    private const ATRASO = 3;

    public function __construct(private readonly Remarcacao $remarcacao, private readonly RegrasDaLoja $regras) {}

    /** @return list<array{dias: int, giro_ate: float, desconto: float}> */
    public function faixas(int $biz): array
    {
        return DB::table('loja_remarcacao_faixas')->where('business_id', $biz)->orderBy('dias')->orderByDesc('giro_ate')->get()
            ->map(fn ($f) => ['dias' => (int) $f->dias, 'giro_ate' => (float) $f->giro_ate, 'desconto' => (float) $f->desconto])->all();
    }

    /** Troca as faixas inteiras. @param list<array{dias: int|string, giro_ate: float|string, desconto: float|string}> $faixas */
    public function salvarFaixas(int $biz, array $faixas): void
    {
        DB::transaction(function () use ($biz, $faixas) {
            DB::table('loja_remarcacao_faixas')->where('business_id', $biz)->delete();
            DB::table('loja_remarcacao_faixas')->insert(array_map(fn ($f) => ['business_id' => $biz, 'dias' => (int) $f['dias'], 'giro_ate' => round((float) $f['giro_ate'], 2),
                'desconto' => round((float) $f['desconto'], 2), 'created_at' => now(), 'updated_at' => now()], $faixas));
        });
    }

    /** @return list<array{product_id: int, peca: string, dias: int, vendido: float, saldo: float, giro: float, desconto: float, preco_agora: float, preco_novo: float, ja_agendada: bool}> */
    public function sugerir(int $biz): array
    {
        $faixas = $this->faixas($biz);
        if ($faixas === []) {
            return [];
        }
        $menor = min(array_column($faixas, 'dias'));
        $entradas = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->whereIn('t.type', ['purchase', 'opening_stock'])
            ->where('t.status', 'received')->groupBy('l.product_id')->selectRaw('l.product_id, MAX(DATE(t.transaction_date)) as dia')->havingRaw('dia <= ?', [today()->subDays($menor)->toDateString()]);
        $pecas = DB::table('products as p')->joinSub($entradas, 'e', 'e.product_id', '=', 'p.id')
            ->joinSub(DB::table('variation_location_details')->groupBy('product_id')->selectRaw('product_id, SUM(qty_available) as saldo')->havingRaw('saldo > 0'), 's', 's.product_id', '=', 'p.id')
            ->where('p.business_id', $biz)->whereNull('p.deleted_at')->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->whereIn('p.type', ['single', 'variable'])
            ->selectSub(DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->whereColumn('l.product_id', 'p.id')->where('t.business_id', $biz)
                ->where('t.type', 'sell')->where('t.status', 'final')->whereRaw('t.transaction_date >= e.dia')->selectRaw('COALESCE(SUM(l.quantity - l.quantity_returned), 0)'), 'vendido')
            ->addSelect(['p.id', 'p.name', 'e.dia', 's.saldo'])->get();
        $candidatas = [];
        foreach ($pecas as $p) {
            $dias = (int) Carbon::parse($p->dia)->diffInDays(today());
            $vendido = max(0.0, (float) $p->vendido);
            $giro = round($vendido / ($vendido + (float) $p->saldo) * 100, 1);
            $alcanca = array_filter($faixas, fn ($f) => $dias >= $f['dias'] && $giro <= $f['giro_ate']);
            if ($alcanca !== []) {
                $candidatas[(int) $p->id] = ['product_id' => (int) $p->id, 'peca' => (string) $p->name, 'dias' => $dias, 'vendido' => $vendido, 'saldo' => (float) $p->saldo, 'giro' => $giro, 'desconto' => max(array_column($alcanca, 'desconto'))];
            }
        }
        $precos = $this->precos($biz, array_map(fn ($c) => $c['desconto'], $candidatas));
        $agendadas = $this->agendadas($biz);
        $saida = [];
        foreach ($candidatas as $id => $c) {
            if (isset($precos[$id])) { // a tela mostra o menor preço da grade; cada tamanho guarda o seu
                $saida[] = $c + ['preco_agora' => min(array_column($precos[$id], 0)), 'preco_novo' => min(array_column($precos[$id], 1)), 'ja_agendada' => array_intersect_key($precos[$id], $agendadas) !== []];
            }
        }
        usort($saida, fn ($a, $b) => [$b['saldo'] * $b['preco_agora'], $a['peca']] <=> [$a['saldo'] * $a['preco_agora'], $b['peca']]);

        return array_slice($saida, 0, self::LIMITE);
    }

    /**
     * Aprova a lista para um dia. O preço de cada tamanho fica guardado na aprovação; dia de hoje já muda agora.
     *
     * @param  array<int, float>  $produtos  produto => desconto aprovado
     */
    public function aprovar(int $biz, int $userId, string $nome, CarbonInterface $dia, array $produtos): int
    {
        $itens = array_replace([], ...array_values($this->precos($biz, $produtos)));
        if ($itens === []) {
            throw new LojaException('Nenhuma das peças escolhidas muda de preço com este desconto.');
        }
        if (array_intersect_key($itens, $this->agendadas($biz)) !== []) {
            throw new LojaException('Uma das peças já está em outra remarcação agendada. Cancele a outra antes.');
        }
        try { // lista grande demais é recusada agora, e não de madrugada
            $this->remarcacao->previa($biz, ['produtos' => array_keys($produtos), 'precos' => array_map(fn ($i) => $i[1], $itens)], Remarcacao::LISTA, 0);
        } catch (RemarcacaoRecusada $e) {
            throw new LojaException($e->getMessage());
        }
        $id = (int) DB::table('loja_remarcacao_agenda')->insertGetId(['business_id' => $biz, 'nome' => $nome, 'dia' => $dia->toDateString(), 'itens' => json_encode($itens), 'aprovada_por' => $userId, 'created_at' => now(), 'updated_at' => now()]);
        if ($dia->isToday()) {
            $this->aplicar($id);
        }

        return $id;
    }

    public function cancelar(int $biz, int $id): void
    {
        $mudou = DB::table('loja_remarcacao_agenda')->where('business_id', $biz)->where('id', $id)->where('status', 'aprovada')->update(['status' => 'cancelada', 'updated_at' => now()]);
        if ($mudou === 0) {
            throw new LojaException('Só dá para cancelar uma remarcação que ainda não aconteceu.');
        }
    }

    /** As aprovadas cujo dia chegou. Empresa que desligou a chave fica parada. @return array{aplicadas: int, recusadas: int} */
    public function doDia(?int $biz = null): array
    {
        $conta = ['aplicadas' => 0, 'recusadas' => 0];
        foreach (DB::table('loja_remarcacao_agenda')->where('status', 'aprovada')->where('dia', '<=', today()->toDateString())->when($biz, fn ($q) => $q->where('business_id', $biz))->orderBy('id')->get(['id', 'business_id', 'dia']) as $a) {
            if ($a->dia < today()->subDays(self::ATRASO)->toDateString()) { // a chave ficou desligada no dia: preço velho não muda de surpresa
                $conta['recusadas'] += DB::table('loja_remarcacao_agenda')->where('id', $a->id)->where('status', 'aprovada')->update(['status' => 'recusada', 'motivo' => 'O dia passou sem a remarcação rodar. Aprove de novo.', 'updated_at' => now()]);
            } elseif ($this->regras->ligada((int) $a->business_id, self::REGRA)) {
                $conta[$this->aplicar((int) $a->id) ? 'aplicadas' : 'recusadas']++;
            }
        }

        return $conta;
    }

    /** @return list<array<string, mixed>> a agenda da empresa, a mais nova primeiro */
    public function agenda(int $biz): array
    {
        return DB::table('loja_remarcacao_agenda as a')->leftJoin('users as u', 'u.id', '=', 'a.aprovada_por')->where('a.business_id', $biz)->orderByDesc('a.id')->limit(30)
            ->get(['a.id', 'a.nome', 'a.dia', 'a.status', 'a.itens', 'a.puladas', 'a.motivo', 'u.first_name'])
            ->map(fn ($a) => ['id' => (int) $a->id, 'nome' => (string) $a->nome, 'dia' => (string) $a->dia, 'status' => (string) $a->status, 'pecas' => count((array) json_decode((string) $a->itens, true)),
                'puladas' => (int) $a->puladas, 'motivo' => $a->motivo, 'quem' => (string) $a->first_name])->all();
    }

    /** Muda o preço. Tamanho cujo preço alguém mexeu depois da aprovação é pulado: a pessoa aprovou outro número. */
    private function aplicar(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $a = DB::table('loja_remarcacao_agenda')->where('id', $id)->where('status', 'aprovada')->lockForUpdate()->first();
            if ($a === null) {
                return false; // outro processo aplicou, ou cancelaram
            }
            $biz = (int) $a->business_id;
            $itens = (array) json_decode((string) $a->itens, true);
            $agora = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('v.id', array_keys($itens))->whereNull('v.deleted_at')
                ->get(['v.id', 'v.product_id', 'v.sell_price_inc_tax']);
            $vale = $agora->filter(fn ($v) => abs((float) $v->sell_price_inc_tax - (float) $itens[$v->id][0]) < 0.005);
            $filtro = ['produtos' => $vale->pluck('product_id')->unique()->values()->all(), 'precos' => $vale->mapWithKeys(fn ($v) => [(int) $v->id => (float) $itens[$v->id][1]])->all()];
            $lote = null;
            $motivo = null;
            try {
                if ($filtro['precos'] === []) {
                    throw new RemarcacaoRecusada('O preço de todas as peças mudou depois da aprovação.');
                }
                $previa = $this->remarcacao->previa($biz, $filtro, Remarcacao::LISTA, 0);
                $lote = $this->remarcacao->aplicar($biz, (int) $a->aprovada_por, (string) $a->nome, $filtro, Remarcacao::LISTA, 0, $previa['assinatura']);
            } catch (RemarcacaoRecusada $e) {
                $motivo = mb_substr($e->getMessage(), 0, 191);
            }
            DB::table('loja_remarcacao_agenda')->where('id', $id)->update(['status' => $lote === null ? 'recusada' : 'aplicada', 'remarcacao_id' => $lote, 'motivo' => $motivo,
                'puladas' => count($itens) - count($filtro['precos']), 'aplicada_em' => now(), 'updated_at' => now()]);

            return $lote !== null;
        });
    }

    /**
     * O preço de agora e o novo de cada tamanho; só entra o que baixa.
     *
     * @param  array<int, float>  $produtos  produto => desconto
     * @return array<int, array<int, array{0: float, 1: float}>> produto => variação => [agora, novo]
     */
    private function precos(int $biz, array $produtos): array
    {
        $variacoes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('p.id', array_keys($produtos) ?: [0])
            ->whereNull('v.deleted_at')->whereNull('p.deleted_at')->orderBy('v.id')->get(['v.id', 'v.product_id', 'v.sell_price_inc_tax']);
        $remarcadas = DB::table('vestuario_remarcacao_itens as i')->join('vestuario_remarcacoes as r', 'r.id', '=', 'i.remarcacao_id')->where('i.business_id', $biz)->where('r.status', 'aplicada')
            ->whereIn('i.variation_id', $variacoes->pluck('id'))->orderBy('i.id')->get(['i.variation_id', 'i.preco_antes', 'i.preco_depois'])->groupBy('variation_id');
        $saida = [];
        foreach ($variacoes as $v) {
            $agora = round((float) $v->sell_price_inc_tax, 2);
            $cheio = $agora;
            // De trás para a frente, enquanto uma remarcação continua a outra; preço mexido à mão no meio vira o novo cheio.
            foreach (collect($remarcadas->get($v->id, []))->reverse() as $r) {
                if (abs((float) $r->preco_depois - $cheio) >= 0.005 || (float) $r->preco_antes <= $cheio) {
                    break;
                }
                $cheio = round((float) $r->preco_antes, 2);
            }
            $novo = round($cheio * (1 - $produtos[(int) $v->product_id] / 100), 2);
            if ($novo > 0 && $novo < $agora) {
                $saida[(int) $v->product_id][(int) $v->id] = [$agora, $novo];
            }
        }

        return $saida;
    }

    /** @return array<int, true> variações em remarcação aprovada que ainda não aconteceu */
    private function agendadas(int $biz): array
    {
        $ids = [];
        foreach (DB::table('loja_remarcacao_agenda')->where('business_id', $biz)->where('status', 'aprovada')->pluck('itens') as $itens) {
            $ids += array_fill_keys(array_keys((array) json_decode((string) $itens, true)), true);
        }

        return $ids;
    }
}
