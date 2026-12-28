<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\AccountTransaction;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Trava do mês fechado (US-FIN-100). Fechado até junho, nada com data de junho para trás entra, muda de valor ou de data,
 * nem sai: conta, baixa, venda, compra, despesa e pagamento. Receber hoje uma conta antiga continua podendo: a baixa é de
 * hoje. Só vale na empresa que ligou a função e fechou algum mês; nas outras a consulta devolve null e nada muda.
 *
 * A recusa é ValidationException: toda tela sabe mostrá-la, e ela acontece antes de gravar.
 */
final class MesFechado
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    /** O último mês fechado (aaaa-mm), ou null. */
    public function ultimo(int $businessId): ?string
    {
        $mes = DB::table('fin_meses_fechados')->where('business_id', $businessId)->whereNull('reaberto_em')->max('mes');

        return $mes === null || ! $this->recursos->ligado($businessId, 'fechar_mes') ? null : (string) $mes;
    }

    /** @param array<string, array{rotulo: string, centavos: int}>|null $numeros as linhas do resultado de quando fechou (US-FIN-105) */
    public function fechar(int $businessId, string $mes, int $userId, ?array $numeros = null): void
    {
        DB::table('fin_meses_fechados')->insert(['business_id' => $businessId, 'mes' => $mes, 'fechado_por' => $userId, 'numeros' => $numeros === null ? null : json_encode($numeros), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function reabrir(int $businessId, string $mes, string $motivo, int $userId): void
    {
        DB::table('fin_meses_fechados')->where('business_id', $businessId)->whereNull('reaberto_em')->where('mes', '>=', $mes)
            ->update(['reaberto_em' => now(), 'reaberto_por' => $userId, 'motivo' => mb_substr($motivo, 0, 255), 'updated_at' => now()]);
        $anterior = \Carbon\CarbonImmutable::parse($mes.'-01')->subMonth()->format('Y-m');
        if (! DB::table('fin_meses_fechados')->where('business_id', $businessId)->whereNull('reaberto_em')->where('mes', $anterior)->exists()) {
            $this->fechar($businessId, $anterior, $userId); // o que vem antes continua fechado
        }
    }

    /** @param list<string|null> $datas as datas que a gravação toca (a de antes e a de depois) */
    public function exigirAberto(int $businessId, array $datas): void
    {
        $datas = array_filter($datas);
        // Sem pessoa (aviso do banco, agenda da noite) não há trava: dinheiro que entrou nunca é recusado.
        if ($datas === [] || auth()->guest() || ($ultimo = $this->ultimo($businessId)) === null) {
            return;
        }
        foreach ($datas as $data) {
            if (substr((string) $data, 0, 7) <= $ultimo) {
                $recusa = 'O mês '.implode('/', array_reverse(explode('-', $ultimo))).' está fechado. Use uma data depois dele ou peça para reabrir em Rotinas.';
                if (request()->hasSession()) {
                    session()->flash('error', $recusa); // telas que só mostram o aviso do topo
                }

                throw \App\Support\MotivoDaRecusa::anotar(ValidationException::withMessages(['mes_fechado' => $recusa]));
            }
        }
    }

    /** Liga a trava nos modelos que as telas gravam. */
    public static function vigiar(): void
    {
        $vigia = function (string $modelo, string $campoDaData, array $campos, ?\Closure $vale = null): void {
            $conferir = function (Model $m, bool $sempre) use ($campoDaData, $campos, $vale): void {
                $biz = (int) $m->getAttribute('business_id');
                if ($biz <= 0 || ($vale !== null && ! $vale($m)) || (! $sempre && $m->exists && ! self::mudou($m, [...$campos, $campoDaData]))) {
                    return;
                }
                app(self::class)->exigirAberto($biz, [$m->getRawOriginal($campoDaData), $m->getAttributes()[$campoDaData] ?? null]);
            };
            $modelo::saving(fn (Model $m) => $conferir($m, false));
            $modelo::deleting(fn (Model $m) => $conferir($m, true));
        };
        // valor_aberto e status mudam quando se recebe hoje uma conta antiga: não são mudança do mês fechado.
        // O pedaço de uma baixa em partes (manual) é conta como as outras; a parcela segue a venda, que já tem a sua trava.
        $daPessoa = fn (Titulo $t) => ! self::$pagando && ($t->titulo_pai_id === null || $t->origem === 'manual');
        $vigia(Titulo::class, 'competencia_mes', ['valor_total', 'plano_conta_id'], $daPessoa);
        // Reativar traz de volta para o mês fechado um valor que ele não tinha.
        Titulo::updating(function (Titulo $t) use ($daPessoa): void {
            if ($t->origem === 'manual' && $t->isDirty('status') && $t->getRawOriginal('status') === 'cancelado' && $daPessoa($t)) {
                app(self::class)->exigirAberto((int) $t->business_id, [$t->getRawOriginal('competencia_mes'), $t->getAttributes()['competencia_mes'] ?? null]);
            }
        });
        $vigia(TituloBaixa::class, 'data_baixa', ['valor_baixa', 'juros', 'multa', 'desconto']);
        $vigia(Transaction::class, 'transaction_date', ['final_total', 'status', 'type'], fn (Transaction $t) => in_array($t->type, ['sell', 'purchase', 'expense', 'sell_return', 'purchase_return'], true));
        $vigia(TransactionPayment::class, 'paid_on', ['amount', 'method']);

        // Depósito, retirada e transferência direto na conta: a linha não guarda a empresa, quem guarda é a conta.
        $daConta = function (AccountTransaction $m, bool $sempre): void {
            if (auth()->guest() || (! $sempre && $m->exists && ! self::mudou($m, ['amount', 'type', 'operation_date']))) {
                return;
            }
            $biz = (int) DB::table('accounts')->where('id', $m->getAttribute('account_id'))->value('business_id');
            if ($biz > 0) {
                app(self::class)->exigirAberto($biz, [$m->getRawOriginal('operation_date'), $m->getAttributes()['operation_date'] ?? now()->toDateString()]);
            }
        };
        AccountTransaction::saving(fn (AccountTransaction $m) => $daConta($m, false));
        AccountTransaction::deleting(fn (AccountTransaction $m) => $daConta($m, true));
    }

    private static bool $pagando = false;

    public static function estaPagando(): bool
    {
        return self::$pagando;
    }

    /** A baixa em partes tira do título o que foi pago: é pagamento de hoje, não mudança da conta antiga. */
    public static function pagando(\Closure $fazer): mixed
    {
        $antes = self::$pagando;
        self::$pagando = true;
        try {
            return $fazer();
        } finally {
            self::$pagando = $antes;
        }
    }

    /** @param list<string> $campos */
    private static function mudou(Model $m, array $campos): bool
    {
        foreach ($campos as $c) {
            $antes = $m->getRawOriginal($c);
            $agora = $m->getAttributes()[$c] ?? null;
            if (is_numeric($antes) && is_numeric($agora) ? abs((float) $antes - (float) $agora) > 0.004 : (string) $antes !== (string) $agora) {
                return true;
            }
        }

        return false;
    }
}
