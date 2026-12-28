<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contracts\Cobranca\CobrancaDoApp;
use App\Contracts\Cobranca\FalhaCobranca;
use App\Transaction;
use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O caixa espera o banco confirmar o Pix antes de concluir a venda (chave `pix_confirmado_no_caixa`, UC-VLOJ-372 a 375).
 *
 * A cobrança nasce antes da venda (origem `avulsa`, então o aviso do banco não lança nada sozinho) e a venda, ao gravar,
 * traz o número dela. O servidor confere: é desta empresa, está paga, cobre o Pix da venda e ainda não foi usada. O
 * recebimento entra pelo caminho de sempre da venda, uma vez. Só vale para empresa com conta de cobrança ligada; sem ela,
 * o Pix segue como hoje. Tier 0: a empresa é sempre explícita.
 */
final class PixNoCaixa
{
    /** Pix no ERP (a convenção da web). */
    private const PIX = 'custom_pay_1';

    private const PERGUNTAR_AO_BANCO_A_CADA = 4;

    public function __construct(private readonly RegrasDaLoja $regras, private readonly CobrancaDoApp $cobrancas) {}

    public function ligado(int $biz): bool
    {
        return $this->regras->ligada($biz, 'pix_confirmado_no_caixa') && Schema::hasTable('fin_contas_bancarias')
            && DB::table('fin_contas_bancarias')->where('business_id', $biz)->whereNull('deleted_at')->whereNotNull('payment_gateway_credential_id')->exists();
    }

    /** @return array{id:int, copia_cola:string} */
    public function cobrar(int $biz, int $loja, int $contato, float $valor, int $userId): array
    {
        $centavos = (int) round($valor * 100);
        $c = DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->first(['name', 'is_default']);
        try {
            $cobranca = $this->cobrancas->emitir($biz, ['contact_id' => $c === null ? 0 : $contato, 'valor_centavos' => $centavos, 'vencimento' => now()->toDateString(),
                'descricao' => 'Compra na loja', 'origem_type' => 'avulsa', 'origem_id' => null, 'metodo' => 'pix', 'imediato' => true,
                'pagador' => ['nome' => $c->name ?? null, 'documento' => null, 'email' => null]]);
        } catch (FalhaCobranca $e) {
            throw new LojaException($e->getMessage());
        }
        $emv = (string) DB::table('cobrancas')->where('business_id', $biz)->where('id', $cobranca)->value('pix_emv');
        $id = (int) DB::table('loja_pix_no_caixa')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'user_id' => $userId, 'cobranca_id' => $cobranca,
            'valor_centavos' => $centavos, 'created_at' => now(), 'updated_at' => now()]);
        if ($emv === '') {
            throw new LojaException('O banco não devolveu o código do Pix. Tente de novo.');
        }

        return ['id' => $id, 'copia_cola' => $emv];
    }

    /** O aviso do banco chega sozinho; de tempos em tempos o caixa também pergunta. @return array{pago: bool, valor: float} */
    public function situacao(int $biz, int $id): array
    {
        $p = $this->linha($biz, $id);
        if ($p->status !== 'paga' && Cache::add("loja:pix-no-caixa:{$p->cobranca_id}", 1, self::PERGUNTAR_AO_BANCO_A_CADA)) {
            try {
                $this->cobrancas->consultar($biz, (int) $p->cobranca_id);
                $p = $this->linha($biz, $id);
            } catch (FalhaCobranca) {
                // Banco sem resposta: segue esperando o aviso.
            }
        }

        return ['pago' => $p->status === 'paga', 'valor' => (int) ($p->valor_pago_centavos ?? $p->valor_centavos) / 100];
    }

    /** Desistiu: o cliente não consegue mais pagar este código. Já pago, fica na lista de sobras. */
    public function cancelar(int $biz, int $id): void
    {
        $p = $this->linha($biz, $id);
        try {
            $this->cobrancas->cancelar($biz, (int) $p->cobranca_id, 'Cancelado no caixa');
        } catch (FalhaCobranca $e) {
            throw new LojaException($e->codigo === 'nao_cancelavel' ? 'O cliente já pagou este Pix. Use-o nesta venda.' : $e->getMessage());
        }
    }

    /** Pix que o banco confirmou e nenhuma venda usa (a tela fechou, a venda foi recusada ou desfeita). Sem prazo: o dinheiro está na conta (UC-VLOJ-541). @return list<array{id:int, valor:float, quando:string}> */
    public function sobras(int $biz, int $loja): array
    {
        return DB::table('loja_pix_no_caixa as p')->join('cobrancas as c', 'c.id', '=', 'p.cobranca_id')->where('p.business_id', $biz)->where('c.business_id', $biz)->where('p.location_id', $loja)
            ->whereNull('p.transaction_id')->where('c.status', 'paga')->orderByDesc('p.id')->limit(200)->get(['p.id', 'p.valor_centavos', 'c.valor_pago_centavos', 'c.paga_em'])
            ->map(fn (object $p) => ['id' => (int) $p->id, 'valor' => (int) ($p->valor_pago_centavos ?? $p->valor_centavos) / 100, 'quando' => (string) $p->paga_em])->all();
    }

    /**
     * Por que esta venda não pode gravar ainda. Nulo = pode.
     *
     * @param  array<string, mixed>  $input
     * @param  callable(mixed): float  $numero
     * @param  int|null  $rascunho  o rascunho que está virando venda: o Pix que já é dele vale
     */
    public function recusa(User $user, int $biz, array $input, callable $numero, ?int $rascunho = null): ?string
    {
        $pix = $this->pixDaVenda($input, $numero);
        if ($pix <= 0 || ! $this->ligado($biz)) {
            return null;
        }
        if (! empty($input['pix_confirmado'])) {
            $p = $this->usavel($biz, (int) $input['pix_confirmado'], $rascunho);
            if ($p === null) {
                return 'Este Pix ainda não foi confirmado pelo banco, ou já foi usado em outra venda.';
            }

            return (int) ($p->valor_pago_centavos ?? $p->valor_centavos) < $pix
                ? 'O Pix confirmado é de R$ '.number_format((int) ($p->valor_pago_centavos ?? $p->valor_centavos) / 100, 2, ',', '.').' e a venda cobra R$ '.number_format($pix / 100, 2, ',', '.').' em Pix.' : null;
        }
        if (! empty($input['pix_sem_confirmacao'])) {
            return $user->can('sell.delete') ? null : 'Só a gerente conclui a venda sem o banco confirmar o Pix.';
        }

        if ($rascunho !== null) {
            return $this->pixDoRascunho($biz, $rascunho) >= $pix ? null
                : 'Falta o banco confirmar o Pix. Receba por Pix em Nova venda, ou tire o Pix deste rascunho para concluir.';
        }

        return 'Falta o banco confirmar o Pix. Use o botão de receber por Pix no caixa.';
    }

    /** A venda guardada sem internet não tem como ter a confirmação do banco (UC-VLOJ-540). @param array<string, mixed> $input */
    public function recusaSemInternet(int $biz, array $input, callable $numero): ?string
    {
        return $this->pixDaVenda($input, $numero) > 0 && $this->ligado($biz)
            ? 'Venda sem internet não entra com Pix: o banco não confirmou. Lance em Nova venda, com internet.' : null;
    }

    /** O pagamento em Pix saiu da venda, ou a venda foi desfeita: o Pix volta para a lista dos sem venda (UC-VLOJ-541). */
    public static function soltar(int $biz, int $vendaId, bool $desfeita = false): void
    {
        if (! Schema::hasTable('loja_pix_no_caixa')) {
            return;
        }
        if ($desfeita || ! DB::table('transaction_payments')->where('business_id', $biz)->where('transaction_id', $vendaId)->where('method', self::PIX)->where('is_return', 0)->exists()) {
            DB::table('loja_pix_no_caixa')->where('business_id', $biz)->where('transaction_id', $vendaId)->update(['transaction_id' => null, 'updated_at' => now()]);
        }
    }

    /** Dentro da transação da venda: marca o Pix como usado. Outro caixa usou antes = a venda inteira volta. @param array<string, mixed> $input */
    public function usar(Transaction $venda, array $input): void
    {
        $biz = (int) $venda->business_id;
        if (! empty($input['pix_confirmado']) && $this->ligado($biz)) {
            $p = DB::table('loja_pix_no_caixa')->where('business_id', $biz)->where('id', (int) $input['pix_confirmado'])
                ->where(fn ($q) => $q->whereNull('transaction_id')->orWhere('transaction_id', $venda->id));
            if ((clone $p)->lockForUpdate()->doesntExist()) {
                throw new LojaException('Este Pix já foi usado em outra venda.');
            }
            $p->update(['transaction_id' => $venda->id, 'updated_at' => now()]);
        }
    }

    /** Observação da venda quando a gerente liberou sem a confirmação. @param array<string, mixed> $input */
    public function aviso(User $user, int $biz, array $input, callable $numero): ?string
    {
        return ! empty($input['pix_sem_confirmacao']) && empty($input['pix_confirmado']) && $this->pixDaVenda($input, $numero) > 0 && $this->ligado($biz)
            ? 'Pix sem confirmação do banco, liberado por '.trim($user->first_name.' '.$user->last_name).'.' : null;
    }

    /** @param array<string, mixed> $input */
    private function pixDaVenda(array $input, callable $numero): int
    {
        if (($input['status'] ?? '') !== 'final') {
            return 0;
        }
        $soma = 0.0;
        foreach ((array) ($input['payment'] ?? []) as $p) {
            if (is_array($p) && ($p['method'] ?? '') === self::PIX && empty($p['is_return'])) {
                $soma += $numero($p['amount'] ?? 0);
            }
        }

        return (int) round($soma * 100);
    }

    private function pixDoRascunho(int $biz, int $rascunho): int
    {
        return (int) DB::table('loja_pix_no_caixa as p')->join('cobrancas as c', fn ($j) => $j->on('c.id', '=', 'p.cobranca_id')->where('c.business_id', $biz))
            ->where('p.business_id', $biz)->where('p.transaction_id', $rascunho)->where('c.status', 'paga')->sum(DB::raw('COALESCE(c.valor_pago_centavos, p.valor_centavos)'));
    }

    private function usavel(int $biz, int $id, ?int $rascunho): ?object
    {
        return $this->consulta($biz, $id)->where(fn ($q) => $q->whereNull('p.transaction_id')->when($rascunho, fn ($w) => $w->orWhere('p.transaction_id', $rascunho)))->where('c.status', 'paga')->first(['p.valor_centavos', 'c.valor_pago_centavos']);
    }

    private function linha(int $biz, int $id): object
    {
        $p = $this->consulta($biz, $id)->first(['p.cobranca_id', 'p.valor_centavos', 'c.status', 'c.valor_pago_centavos']);
        abort_if($p === null, 404);

        return $p;
    }

    private function consulta(int $biz, int $id): \Illuminate\Database\Query\Builder
    {
        return DB::table('loja_pix_no_caixa as p')->join('cobrancas as c', fn ($j) => $j->on('c.id', '=', 'p.cobranca_id')->where('c.business_id', $biz))->where('p.business_id', $biz)->where('p.id', $id);
    }
}
