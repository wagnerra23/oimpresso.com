<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Services\VendaDoAcerto;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\ContactUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compra da funcionária com desconto próprio, limite e desconto na folha (chave `compra_da_funcionaria`, UC-VLOJ-363 a 367).
 *
 * PREÇO. O menor entre o preço cheio com o desconto dela e o da promoção do dia: os dois nunca somam. Quem calcula é o
 * servidor. LIMITE. O que ela já deve à loja mais a compra não passa do limite. FOLHA. A compra "na folha" é uma venda a
 * prazo; a folha do mês traz a linha "Compras na loja", e ao virar definitiva a linha quita as vendas, da mais antiga para
 * a mais nova, pela forma `folha`, que não é dinheiro no caixa. Folha que volta a rascunho desfaz a quitação.
 *
 * Tier 0: a empresa é sempre explícita.
 */
final class CompraDaFuncionaria
{
    /** `transaction_payments.method`: quita o título sem entrada no caixa (TituloAutoService). */
    public const METODO = 'folha';

    public const LINHA_DA_FOLHA = 'Compras na loja';

    public const FORMAS = ['folha' => 'Descontar na folha', 'pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'cartao' => 'Cartão'];

    public function __construct(
        private readonly RegrasDaLoja $regras, private readonly Condicional $precos, private readonly DividaDoCliente $divida,
        private readonly VendaDoAcerto $venda, private readonly TransactionUtil $util, private readonly ContactUtil $contatos,
    ) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, 'compra_da_funcionaria');
    }

    /** @return list<array{user_id:int, nome:string, contact_id:int, desconto_pct:float, limite:float, deve:float, livre:float}> */
    public function lista(int $biz): array
    {
        return DB::table('loja_funcionarias as f')->join('users as u', 'u.id', '=', 'f.user_id')->where('f.business_id', $biz)->where('u.business_id', $biz)->whereNull('u.deleted_at')
            ->orderBy('u.first_name')->get(['f.*', 'u.first_name', 'u.last_name'])->map(function (object $f) use ($biz) {
                $deve = $this->divida->total($biz, (int) $f->contact_id);

                return ['user_id' => (int) $f->user_id, 'nome' => trim($f->first_name.' '.$f->last_name), 'contact_id' => (int) $f->contact_id, 'desconto_pct' => round((float) $f->desconto_pct, 2),
                    'limite' => round((float) $f->limite, 2), 'deve' => $deve, 'livre' => max(0.0, round((float) $f->limite - $deve, 2))];
            })->values()->all();
    }

    /** Define desconto e limite. Na primeira vez, cria (ou liga) o cadastro de cliente dela. */
    public function definir(int $biz, int $userId, float $desconto, float $limite, ?int $contatoId, int $por): void
    {
        DB::transaction(function () use ($biz, $userId, $desconto, $limite, $contatoId, $por) {
            $u = DB::table('users')->where('business_id', $biz)->where('id', $userId)->whereNull('deleted_at')->first(['first_name', 'last_name', 'contact_number']);
            if ($u === null) {
                throw new LojaException('Funcionária não encontrada.');
            }
            $f = DB::table('loja_funcionarias')->where('business_id', $biz)->where('user_id', $userId)->lockForUpdate()->first();
            if ($f !== null) {
                DB::table('loja_funcionarias')->where('id', $f->id)->update(['desconto_pct' => $desconto, 'limite' => $limite, 'updated_by' => $por, 'updated_at' => now()]);

                return;
            }
            if ($contatoId !== null) {
                $ok = DB::table('contacts')->where('business_id', $biz)->where('id', $contatoId)->whereIn('type', ['customer', 'both'])->where('is_default', 0)->whereNull('deleted_at')->exists();
                if (! $ok || DB::table('loja_funcionarias')->where('business_id', $biz)->where('contact_id', $contatoId)->exists()) {
                    throw new LojaException($ok ? 'Este cliente já é o cadastro de outra funcionária.' : 'Cliente não encontrado.');
                }
            } else {
                $nome = trim($u->first_name.' '.$u->last_name);
                $contatoId = (int) $this->contatos->createNewContact(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'first_name' => $nome, 'mobile' => (string) $u->contact_number, 'created_by' => $por])['data']->id;
            }
            DB::table('loja_funcionarias')->insert(['business_id' => $biz, 'user_id' => $userId, 'contact_id' => $contatoId, 'desconto_pct' => $desconto, 'limite' => $limite,
                'updated_by' => $por, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /**
     * Preço de cada peça para ela: nunca soma o desconto dela com a promoção.
     *
     * @param  list<int>  $variacoes
     * @return array<int, array{cheio: float, dela: float}>
     */
    public function precos(int $biz, int $loja, object $f, array $variacoes): array
    {
        $cheios = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('v.id', $variacoes)->pluck('v.sell_price_inc_tax', 'v.id');
        $hoje = $this->precos->precos($biz, $loja, $variacoes, (int) $f->contact_id);

        return $cheios->map(fn ($cheio, $v) => ['cheio' => round((float) $cheio, 2),
            'dela' => min(round((float) $cheio * (1 - (float) $f->desconto_pct / 100), 2), $hoje[(int) $v] ?? round((float) $cheio, 2))])->all();
    }

    /** @param list<array{variation_id:int, quantidade:float}> $itens @return array{venda_id:int, total:float} */
    public function comprar(int $biz, int $userId, int $loja, array $itens, string $forma, string $chave, int $por): array
    {
        $repetida = "loja:compra-funcionaria:{$biz}:{$chave}";

        return Cache::lock($repetida.':trava', 30)->block(10, fn () => Cache::get($repetida) ?? DB::transaction(function () use ($biz, $userId, $loja, $itens, $forma, $por, $repetida) {
            $f = $this->funcionaria($biz, $userId, true);
            $ids = array_column($itens, 'variation_id');
            if (count(array_unique($ids)) !== count($ids)) {
                throw new LojaException('A mesma peça aparece duas vezes. Some as quantidades numa linha só.');
            }
            $precos = $this->precos($biz, $loja, $f, $ids);
            $linhas = [];
            $total = 0.0;
            foreach ($itens as $i) {
                $v = (int) $i['variation_id'];
                $p = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->where('s.location_id', $loja))
                    ->where('p.business_id', $biz)->where('v.id', $v)->whereNull('v.deleted_at')->lockForUpdate()->first(['p.id', 'p.name', 'p.enable_stock', 's.qty_available']);
                if ($p === null) {
                    throw new LojaException('Peça não encontrada.');
                }
                if ((int) $p->enable_stock === 1 && (float) $p->qty_available < $i['quantidade']) {
                    throw new LojaException("{$p->name}: a loja só tem ".rtrim(rtrim(number_format((float) $p->qty_available, 4, ',', ''), '0'), ',').'.');
                }
                $linhas[] = ['product_id' => (int) $p->id, 'variation_id' => $v, 'quantidade' => (float) $i['quantidade'], 'preco' => $precos[$v]['dela']];
                $total += $i['quantidade'] * $precos[$v]['dela'];
            }
            $total = round($total, 2);
            if ($forma === 'folha') {
                $deve = $this->divida->total($biz, (int) $f->contact_id);
                if (round(($deve + $total) * 100) > round((float) $f->limite * 100)) {
                    throw new LojaException('Passa do limite dela: limite '.self::brl((float) $f->limite).', já deve '.self::brl($deve).' e esta compra é de '.self::brl($total).'.');
                }
            }
            try {
                $r = $this->venda->criar($biz, $loja, (int) $f->contact_id, $linhas, $forma === 'folha' ? 'prazo' : $forma, Carbon::today()->endOfMonth()->toDateString(),
                    'Compra da funcionária'.($forma === 'folha' ? ' · descontar na folha' : ''), $por, 'cliente');
            } catch (ConsignacaoRecusada $e) {
                throw new LojaException($e->getMessage());
            }
            $saida = ['venda_id' => (int) $r['venda']->id, 'total' => $total];
            Cache::put($repetida, $saida, now()->addDay());

            return $saida;
        }));
    }

    /** Quanto descontar na folha do mês: o que ela deve e vence até o fim dele, menos o que outra folha em rascunho já leva. Zero com a chave desligada. */
    public function naFolha(int $biz, int $userId, string $ate): float
    {
        $f = $this->ligada($biz) ? DB::table('loja_funcionarias')->where('business_id', $biz)->where('user_id', $userId)->first() : null;
        if ($f === null) {
            return 0.0;
        }

        $deve = array_sum(array_map(fn (array $p) => $p['vencimento'] <= substr($ate, 0, 10) ? $p['valor'] : 0, $this->divida->parcelas($biz, (int) $f->contact_id))) / 100;

        return round(max(0.0, $deve - $this->emRascunho($biz, $userId)), 2);
    }

    /** O que as folhas ainda não definitivas já descontam. A definitiva já quitou: não está mais na dívida (UC-VLOJ-536). */
    private function emRascunho(int $biz, int $userId): float
    {
        return (float) DB::table('essentials_payroll_group_transactions as g')->join('transactions as t', 't.id', '=', 'g.transaction_id')
            ->join('essentials_payroll_groups as f', fn ($j) => $j->on('f.id', '=', 'g.payroll_group_id')->where('f.business_id', $biz))
            ->where('t.business_id', $biz)->where('t.type', 'payroll')->where('t.expense_for', $userId)->where('f.status', '<>', 'final')
            ->pluck('t.essentials_deductions')->sum(fn ($json) => self::valorDaLinha((string) $json));
    }

    /**
     * Depois de gravar um grupo de folha: a linha "Compras na loja" da folha definitiva quita as vendas; em rascunho, ou se
     * a linha mudou, desfaz e refaz. Chamar de novo não muda nada. Empresa sem funcionária cadastrada: não faz nada.
     */
    public function sincronizarFolha(int $biz, int $grupoId): void
    {
        if (! Schema::hasTable('loja_funcionarias') || ! DB::table('loja_funcionarias')->where('business_id', $biz)->exists()) {
            return;
        }
        $grupo = DB::table('essentials_payroll_groups')->where('business_id', $biz)->where('id', $grupoId)->first(['id', 'status']);
        if ($grupo === null) {
            return;
        }
        $folhas = DB::table('essentials_payroll_group_transactions as g')->join('transactions as t', 't.id', '=', 'g.transaction_id')->where('t.business_id', $biz)
            ->where('g.payroll_group_id', $grupo->id)->get(['t.id', 't.ref_no', 't.expense_for', 't.essentials_deductions']);
        foreach ($folhas as $folha) {
            $f = DB::table('loja_funcionarias')->where('business_id', $biz)->where('user_id', $folha->expense_for)->first();
            if ($f !== null) {
                $this->quitar($biz, (int) $f->contact_id, $folha, $grupo->status === 'final' ? self::valorDaLinha((string) $folha->essentials_deductions) : 0.0);
            }
        }
    }

    private function quitar(int $biz, int $contato, object $folha, float $descontar): void
    {
        $marca = 'FOLHA-'.$folha->id;
        $feitos = TransactionPayment::query()->where('business_id', $biz)->where('method', self::METODO)->where('transaction_no', $marca)->get();
        if (round((float) $feitos->sum('amount') * 100) === round($descontar * 100)) {
            return;
        }
        $feitos->each(fn (TransactionPayment $p) => TransactionPayment::deletePayment($p));
        $resto = (int) round($descontar * 100);
        $porVenda = [];
        foreach ($this->divida->parcelas($biz, $contato) as $p) {
            $valor = min($resto, $p['valor']);
            if ($valor <= 0) {
                break;
            }
            $porVenda[(int) $p['venda']->id] = ($porVenda[(int) $p['venda']->id] ?? 0) + $valor;
            $resto -= $valor;
        }
        if ($resto > 0 && $this->ligada($biz)) {
            // Outra folha, ou ela mesma no caixa, já pagou: descontar de novo tiraria do salário o que não é devido (UC-VLOJ-537).
            throw new LojaException('A folha '.$folha->ref_no.' desconta '.self::brl($descontar).' de "'.self::LINHA_DA_FOLHA.'", mas esta funcionária só deve '
                .self::brl(round($descontar - $resto / 100, 2)).'. Corrija o desconto e salve de novo.');
        }
        foreach ($porVenda as $venda => $centavos) {
            TransactionPayment::create(['business_id' => $biz, 'transaction_id' => $venda, 'amount' => $centavos / 100, 'method' => self::METODO, 'transaction_no' => $marca, 'is_return' => 0,
                'paid_on' => now()->format('Y-m-d H:i:s'), 'created_by' => (int) auth()->id(), 'payment_for' => $contato, 'note' => 'Descontado na folha '.$folha->ref_no,
                'payment_ref_no' => $this->util->generateReferenceNumber('sell_payment', $this->util->setAndGetReferenceCount('sell_payment', $biz), $biz)]);
            $t = Transaction::query()->where('business_id', $biz)->findOrFail($venda);
            $this->util->updatePaymentStatus($t->id, $t->final_total);
        }
    }

    private static function valorDaLinha(string $json): float
    {
        $d = (array) json_decode($json, true);
        $soma = 0.0;
        foreach ((array) ($d['deduction_names'] ?? []) as $i => $nome) {
            if (trim((string) $nome) === self::LINHA_DA_FOLHA) {
                $soma += (float) ($d['deduction_amounts'][$i] ?? 0);
            }
        }

        return round($soma, 2);
    }

    public function funcionaria(int $biz, int $userId, bool $travar = false): object
    {
        $f = DB::table('loja_funcionarias')->where('business_id', $biz)->where('user_id', $userId)->when($travar, fn ($q) => $q->lockForUpdate())->first();
        if ($f === null) {
            throw new LojaException('Esta pessoa ainda não tem desconto e limite de funcionária.');
        }

        return $f;
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
