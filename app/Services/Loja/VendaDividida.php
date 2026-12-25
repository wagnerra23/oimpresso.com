<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Venda cruzada (caso M30, chave `venda_dividida`, UC-VLOJ-425 a 428): duas vendedoras na mesma venda, e a vendedora que
 * vendeu em outra loja.
 *
 * A divisão é uma linha por vendedora, somando 100%. As contas de comissão (relatório, folha, metas e o app) juntam estas
 * linhas à venda: quem está nela recebe a sua parte, e a venda sem divisão segue inteira da vendedora escolhida
 * (`commission_agent`). A soma das partes é sempre a venda.
 *
 * Tier 0: empresa sempre explícita.
 */
final class VendaDividida
{
    public const CHAVE = 'venda_dividida';

    public static function ligada(int $biz): bool
    {
        return app(RegrasDaLoja::class)->ligada($biz, self::CHAVE);
    }

    /**
     * Junta a divisão à consulta de vendas `$t` e devolve como dizer quem vendeu e que parte é dela. Desligada, a consulta
     * fica como era.
     *
     * @return array{vendedora: string, peso: string}
     */
    public static function juntar(mixed $consulta, int $biz, string $t = 't'): array
    {
        if (! self::ligada($biz)) {
            return ['vendedora' => "{$t}.commission_agent", 'peso' => '1'];
        }
        $consulta->leftJoin('loja_venda_vendedoras as vv', fn ($j) => $j->on('vv.transaction_id', '=', "{$t}.id")->on('vv.business_id', '=', "{$t}.business_id"));

        return ['vendedora' => "COALESCE(vv.user_id, {$t}.commission_agent)", 'peso' => 'COALESCE(vv.pct / 100, 1)'];
    }

    /**
     * A comissão de UMA vendedora soma as vendas dela em todas as lojas, mesmo que quem abre o relatório só veja uma: ela
     * vendeu na outra loja e tem de receber. Com loja escolhida no filtro, vale o filtro.
     */
    public static function emTodasAsLojas(int $biz, mixed $vendedora, mixed $loja): bool
    {
        return ! empty($vendedora) && empty($loja) && self::ligada($biz);
    }

    /**
     * Vendas do mês das lojas da pessoa, e as que as vendedoras dessas lojas fizeram em outra.
     *
     * @param  array<int, string>  $lojas  as da pessoa
     * @return array{vendas: list<array<string, mixed>>, vendedoras: list<array<string, mixed>>, cortou: bool}
     */
    public function doMes(int $biz, string $mes, array $lojas, string $busca = ''): array
    {
        $de = Carbon::createFromFormat('!Y-m', $mes)->startOfMonth();
        $lojasDe = $this->lojasDeCadaUma($biz);
        $daEquipe = $this->equipe($lojasDe, array_keys($lojas));
        $base = fn () => DB::table('transactions as t')->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereBetween('t.transaction_date', [$de, $de->copy()->endOfMonth()]);

        $q = $base();
        $e = self::juntar($q, $biz);
        $porVendedora = $q->where(fn ($w) => $w->whereIn('t.location_id', array_keys($lojas))->orWhereIn(DB::raw($e['vendedora']), $daEquipe))
            ->whereRaw("{$e['vendedora']} IS NOT NULL")->groupByRaw("{$e['vendedora']}, t.location_id")
            ->selectRaw("{$e['vendedora']} as quem, t.location_id as loja, SUM(t.final_total * {$e['peso']}) as vendido, SUM(vv.id IS NOT NULL) as divididas")->get();
        $vendedoras = [];
        foreach ($porVendedora as $r) {
            $id = (int) $r->quem;
            $vendedoras[$id] ??= ['id' => $id, 'vendido' => 0.0, 'em_outra_loja' => 0.0, 'divididas' => 0];
            $vendedoras[$id]['vendido'] = round($vendedoras[$id]['vendido'] + (float) $r->vendido, 2);
            $vendedoras[$id]['divididas'] += (int) $r->divididas;
            // Sem loja própria (acesso a todas) não há "outra loja".
            if (isset($lojasDe[$id]) && ! in_array((int) $r->loja, $lojasDe[$id], true)) {
                $vendedoras[$id]['em_outra_loja'] = round($vendedoras[$id]['em_outra_loja'] + (float) $r->vendido, 2);
            }
        }

        $vendas = $base()->join('business_locations as l', 'l.id', '=', 't.location_id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where(fn ($w) => $w->whereIn('t.location_id', array_keys($lojas))->orWhereIn('t.commission_agent', $daEquipe)
                ->orWhereExists(fn ($x) => $x->selectRaw('1')->from('loja_venda_vendedoras as vx')->whereColumn('vx.transaction_id', 't.id')->whereIn('vx.user_id', $daEquipe)))
            ->when($busca !== '', fn ($w) => $w->where('t.invoice_no', 'like', "%{$busca}%"))
            ->orderByDesc('t.id')->limit(101)->get(['t.id', 't.invoice_no', 't.transaction_date', 't.final_total', 't.commission_agent', 'l.name as loja', 'c.name as cliente']);
        $partes = DB::table('loja_venda_vendedoras')->where('business_id', $biz)->whereIn('transaction_id', $vendas->pluck('id'))->orderByDesc('pct')->orderBy('id')->get()->groupBy('transaction_id');
        $nomes = DB::table('users')->where('business_id', $biz)->selectRaw("id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as nome")->pluck('nome', 'id');
        usort($vendedoras, fn ($a, $b) => $b['vendido'] <=> $a['vendido']);

        return ['cortou' => $vendas->count() > 100,
            'vendedoras' => array_map(fn (array $v) => ['nome' => (string) ($nomes[$v['id']] ?? 'Vendedora')] + $v, $vendedoras),
            'vendas' => $vendas->take(100)->map(fn (object $t) => ['id' => (int) $t->id, 'numero' => (string) $t->invoice_no, 'data' => substr((string) $t->transaction_date, 0, 10),
                'total' => round((float) $t->final_total, 2), 'loja' => (string) $t->loja, 'cliente' => $t->cliente, 'dividida' => $partes->has($t->id),
                'vendedoras' => $partes->has($t->id)
                    ? $partes[$t->id]->map(fn (object $p) => ['id' => (int) $p->user_id, 'nome' => (string) ($nomes[$p->user_id] ?? ''), 'pct' => (float) $p->pct])->values()->all()
                    : ($t->commission_agent === null ? [] : [['id' => (int) $t->commission_agent, 'nome' => (string) ($nomes[$t->commission_agent] ?? ''), 'pct' => 100.0]])])->values()->all()];
    }

    /**
     * Grava a divisão. Uma vendedora só, com 100%, desfaz a divisão e vira a vendedora da venda.
     *
     * @param  list<array{id: int, pct: float}>  $partes
     * @param  array<int, string>  $lojas  as da pessoa
     */
    public function dividir(int $biz, int $vendaId, array $partes, array $lojas, User $quem): void
    {
        $ids = array_column($partes, 'id');
        if (count(array_unique($ids)) !== count($ids)) {
            throw new LojaException('A mesma vendedora está duas vezes na venda.');
        }
        if (abs(array_sum(array_column($partes, 'pct')) - 100) > 0.001 || min(array_column($partes, 'pct')) <= 0) {
            throw new LojaException('As partes têm de somar 100%.');
        }
        DB::transaction(function () use ($biz, $vendaId, $partes, $lojas, $quem, $ids) {
            $venda = Transaction::query()->where('business_id', $biz)->where('type', 'sell')->where('status', 'final')->lockForUpdate()->findOrFail($vendaId);
            $antes = DB::table('loja_venda_vendedoras')->where('business_id', $biz)->where('transaction_id', $vendaId)->pluck('pct', 'user_id')->map(fn ($p) => (float) $p)->all();
            $envolvidas = array_unique([...$ids, ...array_keys($antes), ...($venda->commission_agent === null ? [] : [(int) $venda->commission_agent])]);
            abort_unless(isset($lojas[(int) $venda->location_id]) || array_intersect($envolvidas, $this->equipe($this->lojasDeCadaUma($biz), array_keys($lojas))) !== [], 404);
            $mes = Carbon::parse((string) $venda->getRawOriginal('transaction_date'));
            // Folha feita não muda sozinha: dividir depois pagaria a mesma parte para as duas, ou para nenhuma.
            if (DB::table('transactions')->where('business_id', $biz)->where('type', 'payroll')->whereIn('expense_for', $envolvidas)
                ->whereYear('transaction_date', $mes->year)->whereMonth('transaction_date', $mes->month)->exists()) {
                throw new LojaException('A folha deste mês já foi feita para uma destas vendedoras. Acerte a diferença na próxima folha.');
            }
            DB::table('loja_venda_vendedoras')->where('business_id', $biz)->where('transaction_id', $vendaId)->delete();
            usort($partes, fn ($a, $b) => $b['pct'] <=> $a['pct']);
            if (count($partes) > 1) {
                DB::table('loja_venda_vendedoras')->insert(array_map(fn (array $p) => ['business_id' => $biz, 'transaction_id' => $vendaId, 'user_id' => $p['id'], 'pct' => $p['pct'],
                    'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()], $partes));
            }
            // A vendedora da venda continua sendo uma: a de maior parte. Quem não conhece a divisão segue mostrando ela.
            $venda->commission_agent = $partes[0]['id'];
            $venda->save();
            activity()->performedOn($venda)->causedBy($quem)->withProperties(['business_id' => $biz, 'antes' => $antes, 'depois' => array_column($partes, 'pct', 'id')])->log('venda_dividida');
        });
    }

    /** A venda foi editada e passou para quem não está na divisão: a divisão antiga não vale mais. */
    public static function aoTrocarVendedora(Transaction $venda): void
    {
        if ($venda->type !== 'sell' || ! $venda->wasChanged('commission_agent') || ! Schema::hasTable('loja_venda_vendedoras')) {
            return;
        }
        $partes = DB::table('loja_venda_vendedoras')->where('business_id', $venda->business_id)->where('transaction_id', $venda->id);
        if (! (clone $partes)->where('user_id', (int) $venda->commission_agent)->exists()) {
            $partes->delete();
        }
    }

    /** @return list<array{id: int, nome: string}> quem pode estar na divisão */
    public function pessoas(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->where('status', 'active')->whereNull('deleted_at')->where('user_type', '!=', 'user_customer')
            ->selectRaw("id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as nome")->orderBy('nome')->get()
            ->map(fn (object $u) => ['id' => (int) $u->id, 'nome' => (string) $u->nome])->all();
    }

    /** @return array<int, list<int>> pessoa => lojas dela (permissão `location.X`). Quem acessa todas não é de nenhuma. */
    private function lojasDeCadaUma(int $biz): array
    {
        return DB::table('users as u')->join('model_has_permissions as mp', fn ($j) => $j->on('mp.model_id', '=', 'u.id')->where('mp.model_type', User::class))
            ->join('permissions as p', 'p.id', '=', 'mp.permission_id')->where('u.business_id', $biz)->where('p.name', 'like', 'location.%')
            ->get(['u.id', 'p.name'])->groupBy('id')->map(fn ($l) => $l->map(fn (object $p) => (int) substr((string) $p->name, 9))->values()->all())->all();
    }

    /**
     * @param  array<int, list<int>>  $lojasDe
     * @param  list<int>  $lojas
     * @return list<int> as vendedoras destas lojas
     */
    private function equipe(array $lojasDe, array $lojas): array
    {
        return array_keys(array_filter($lojasDe, fn (array $l) => array_intersect($l, $lojas) !== []));
    }
}
