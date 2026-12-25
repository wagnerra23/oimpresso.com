<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\CashRegister;
use App\Contracts\Financeiro\ConferenciaDoCaixa;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Rotinas\MovimentoDeConta;

/**
 * Sangria, suprimento e conferência do caixa (US-FIN-099, desligados por empresa).
 *
 * O movimento entra no turno do núcleo (`cash_register_transactions`, tipo `sangria` ou `suprimento`), então o esperado
 * em dinheiro muda em todas as telas; o motivo e a conta de destino ficam em `fin_caixa_sangrias`. Turno fechado não
 * recebe movimento. Não é receita nem despesa: o dinheiro só muda de lugar, e nenhum título nasce daqui.
 */
final class MovimentoDoCaixa implements ConferenciaDoCaixa
{
    public const TIPOS = ['sangria' => 'debit', 'suprimento' => 'credit'];

    public function ligada(int $businessId): bool
    {
        return app(RecursosDoFinanceiro::class)->ligado($businessId, 'caixa_conferencia');
    }

    /** @throws \DomainException recusa, com a frase para a tela */
    public function registrar(int $businessId, int $turnoId, string $tipo, float $valor, string $motivo, ?int $contaId, int $userId, ?string $chave): void
    {
        $centavos = (int) round($valor * 100);
        if (! isset(self::TIPOS[$tipo]) || $centavos <= 0) {
            throw new \DomainException('Informe um valor maior que zero.');
        }
        DB::transaction(function () use ($businessId, $turnoId, $tipo, $centavos, $motivo, $contaId, $userId, $chave): void {
            $turno = CashRegister::where('business_id', $businessId)->lockForUpdate()->findOrFail($turnoId);
            if ($turno->status !== 'open') {
                throw new \DomainException('Este caixa já foi fechado.');
            }
            if ($chave !== null && DB::table('fin_caixa_sangrias')->where('business_id', $businessId)->where('idempotency_key', $chave)->exists()) {
                return; // o mesmo envio de novo: já está gravado
            }
            if ($tipo === 'sangria' && $centavos > $this->esperado($businessId, $turnoId)['cash']) {
                throw new \DomainException('A retirada passa do dinheiro que há no caixa.');
            }
            $mov = $turno->cash_register_transactions()->create(['amount' => $centavos / 100, 'pay_method' => 'cash', 'type' => self::TIPOS[$tipo], 'transaction_type' => $tipo]);
            DB::table('fin_caixa_sangrias')->insert(['business_id' => $businessId, 'cash_register_id' => $turnoId, 'cash_register_transaction_id' => $mov->id,
                'tipo' => $tipo, 'valor' => $centavos / 100, 'motivo' => $motivo, 'conta_bancaria_id' => $contaId, 'idempotency_key' => $chave,
                'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            if ($tipo === 'sangria' && $contaId !== null) {
                $this->levarAoBanco($businessId, (int) $turno->location_id, $contaId, $centavos, $turnoId, $userId);
            }
        });
    }

    /**
     * O dinheiro retirado entra na conta de destino. Se a loja tem conta própria para o dinheiro, ele sai dela: os dois
     * lados do mesmo valor, sem receita nem despesa.
     */
    private function levarAoBanco(int $businessId, int $lojaId, int $contaId, int $centavos, int $turnoId, int $userId): void
    {
        $nota = "Retirada do caixa, turno {$turnoId}";
        $hoje = now()->toDateString();
        $formas = (array) json_decode((string) DB::table('business_locations')->where('business_id', $businessId)->where('id', $lojaId)->value('default_payment_accounts'), true);
        $doDinheiro = ($formas['cash']['is_enabled'] ?? false) ? (int) ($formas['cash']['account'] ?? 0) : 0;
        if ($doDinheiro > 0 && DB::table('accounts')->where('business_id', $businessId)->where('id', $doDinheiro)->whereNull('deleted_at')->exists()) {
            \App\AccountTransaction::createAccountTransaction(['amount' => $centavos / 100, 'account_id' => $doDinheiro, 'type' => 'debit', 'sub_type' => 'fund_transfer',
                'operation_date' => $hoje.' 12:00:00', 'created_by' => $userId, 'note' => $nota]);
        }
        MovimentoDeConta::gravar($businessId, $contaId, $centavos, $hoje, $nota, $userId);
    }

    /** @return array<string, int> forma de pagamento => esperado no turno, em centavos (`cash` sempre vem) */
    public function esperado(int $businessId, int $turnoId): array
    {
        return DB::table('cash_register_transactions as t')->join('cash_registers as c', 'c.id', '=', 't.cash_register_id')
            ->where('c.business_id', $businessId)->where('c.id', $turnoId)->groupBy('t.pay_method')
            // A despesa paga pelo caixa é gravada como `credit`, mas é dinheiro que sai: quem diz é o tipo.
            ->selectRaw("t.pay_method, SUM(IF(t.transaction_type IN ('refund', 'expense', 'sangria'), -t.amount, t.amount)) AS soma")
            ->pluck('soma', 'pay_method')->map(fn ($v) => (int) round(((float) $v) * 100))->all() + ['cash' => 0];
    }

    /**
     * Guarda a sobra ou a falta de cada forma. Cartão e Pix contam pelo valor dos comprovantes, quando a pessoa informa.
     *
     * @param  array<string, float|null>  $contado  forma => valor contado; o que não veio não é conferido
     */
    public function conferir(int $businessId, int $turnoId, array $contado, ?string $justificativa, int $userId): int
    {
        $formas = [];
        $diferenca = 0;
        $esperado = $this->esperado($businessId, $turnoId);
        foreach (array_filter($contado, fn ($v) => $v !== null) as $forma => $valor) {
            $c = (int) round($valor * 100);
            $e = $esperado[$forma] ?? 0;
            $formas[$forma] = ['esperado' => $e, 'contado' => $c, 'diferenca' => $c - $e];
            $diferenca += $c - $e;
        }
        DB::table('fin_caixa_conferencias')->insertOrIgnore(['business_id' => $businessId, 'cash_register_id' => $turnoId, 'formas' => json_encode($formas),
            'diferenca_centavos' => $diferenca, 'justificativa' => $justificativa, 'fechado_por' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return $diferenca;
    }

    /** Outra pessoa revisa o fechamento. Quem fechou não aprova o próprio caixa. */
    public function aprovar(int $businessId, int $turnoId, int $userId): void
    {
        $c = DB::table('fin_caixa_conferencias')->where('business_id', $businessId)->where('cash_register_id', $turnoId)->first();
        abort_if($c === null, 404);
        if ((int) $c->fechado_por === $userId) {
            throw new \DomainException('Quem fechou o caixa não aprova o próprio fechamento.');
        }
        DB::table('fin_caixa_conferencias')->where('id', $c->id)->whereNull('conferido_em')
            ->update(['conferido_por' => $userId, 'conferido_em' => now(), 'updated_at' => now()]);
    }

    /**
     * O que ficou gravado no fechamento de cada turno, em reais, para a tela do Financeiro.
     *
     * @param  list<int>  $turnos
     * @return array<int, array{formas: list<array{forma: string, esperado: float, contado: float, diferenca: float}>, justificativa: ?string, conferido_por: ?string, pode_aprovar: bool}>
     */
    public function conferencias(int $businessId, array $turnos, \App\User $quem): array
    {
        $aprova = $quem->can('view_cash_register') && $quem->can('close_cash_register');

        return DB::table('fin_caixa_conferencias as c')->leftJoin('users as u', 'u.id', '=', 'c.conferido_por')
            ->where('c.business_id', $businessId)->whereIn('c.cash_register_id', $turnos)
            ->get(['c.cash_register_id', 'c.formas', 'c.justificativa', 'c.fechado_por', 'c.conferido_em', 'u.first_name'])
            ->mapWithKeys(fn (object $c) => [(int) $c->cash_register_id => [
                'formas' => array_map(fn (string $forma, array $f) => ['forma' => $forma, 'esperado' => $f['esperado'] / 100,
                    'contado' => $f['contado'] / 100, 'diferenca' => $f['diferenca'] / 100], array_keys($f = json_decode($c->formas, true)), $f),
                'justificativa' => $c->justificativa,
                'conferido_por' => $c->conferido_em === null ? null : (string) $c->first_name,
                'pode_aprovar' => $aprova && $c->conferido_em === null && (int) $c->fechado_por !== (int) $quem->id,
            ]])->all();
    }
}
