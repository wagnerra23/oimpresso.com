<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Business;
use App\Contact;
use App\Exceptions\SellReturnExceedsSold;
use App\TransactionPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Crédito do cliente com validade (Devolução V3.2, onda 3 · decisão 6 do roteiro, resposta do Luiz
 * em 2026-12-08: "as duas na tela" — crédito que vence e vale-troca que não vence).
 *
 * O dinheiro do crédito fica onde o caixa já lê: `contacts.balance` (o mesmo saldo do vale-troca,
 * pelo pagamento "advance" na devolução). Esta classe só guarda, por crédito, quanto foi usado e
 * quanto venceu:
 *
 *  - **Uso.** Quando o cliente paga uma venda com o saldo, o uso consome primeiro o crédito que
 *    vence antes (o mais favorável ao cliente). Apagar aquele pagamento devolve o uso.
 *  - **Vencimento.** No dia seguinte ao `vence_em`, o que sobrou do crédito sai do saldo
 *    (`devolucao:vencer-creditos`, todo dia). Nunca tira mais do que o saldo do cliente tem.
 *  - **Validade.** Meses da empresa (`business.common_settings.devolucao_credito_meses`, padrão 6),
 *    contados da data em que o crédito nasce. Só créditos novos vencem: saldo de antes fica.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta (roda também no listener do
 * pagamento e no agendador, sem sessão).
 */
final class CreditoDoCliente
{
    public const MESES_PADRAO = 6;

    public const MESES_MAXIMO = 60;

    private const EPS = 0.005;

    public static function ligado(): bool
    {
        return Schema::hasTable('cliente_creditos');
    }

    /** Validade do crédito na empresa, em meses. */
    public function meses(int $businessId): int
    {
        // value() lê a coluna crua (o cast "array" do model não roda): JSON em texto.
        $bruto = Business::query()->whereKey($businessId)->value('common_settings');
        $config = is_array($bruto) ? $bruto : (array) json_decode((string) $bruto, true);
        $meses = (int) ($config['devolucao_credito_meses'] ?? self::MESES_PADRAO);

        return $meses >= 1 && $meses <= self::MESES_MAXIMO ? $meses : self::MESES_PADRAO;
    }

    public function salvarMeses(int $businessId, int $meses): void
    {
        if ($meses < 1 || $meses > self::MESES_MAXIMO) {
            throw new SellReturnExceedsSold('A validade do crédito vai de 1 a ' . self::MESES_MAXIMO . ' meses.');
        }
        $business = Business::query()->findOrFail($businessId);
        $config = (array) ($business->common_settings ?? []);
        $config['devolucao_credito_meses'] = $meses;
        $business->common_settings = $config;
        $business->save();
    }

    /** Data em que um crédito que nasce em `$hoje` vence. */
    public function venceEm(int $businessId, ?Carbon $hoje = null): Carbon
    {
        return ($hoje ?? Carbon::today())->copy()->addMonthsNoOverflow($this->meses($businessId));
    }

    /** Registra o crédito que acabou de subir o saldo do cliente (o pagamento já existe). */
    public function registrar(int $businessId, int $contactId, int $sellReturnId, ?int $ocorrenciaId, int $pagamentoId, string $valor, ?int $userId): int
    {
        return (int) DB::table('cliente_creditos')->insertGetId([
            'business_id' => $businessId,
            'contact_id' => $contactId,
            'ocorrencia_id' => $ocorrenciaId,
            'sell_return_id' => $sellReturnId,
            'transaction_payment_id' => $pagamentoId,
            'valor' => $valor,
            'usado' => 0,
            'vencido' => 0,
            'vence_em' => $this->venceEm($businessId)->toDateString(),
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * O cliente pagou com o saldo: consome os créditos válidos, o que vence antes primeiro.
     * Chamado pelo listener do pagamento "advance" que DESCE o saldo.
     */
    public function consumir(TransactionPayment $pagamento): void
    {
        if (! self::ligado() || empty($pagamento->payment_for) || empty($pagamento->business_id)) {
            return;
        }
        $businessId = (int) $pagamento->business_id;
        $resto = round($pagamento->valorRecebido(), 4);
        if ($resto <= 0) {
            return;
        }

        DB::transaction(function () use ($businessId, $pagamento, $resto) {
            $creditos = DB::table('cliente_creditos')
                ->where('business_id', $businessId)
                ->where('contact_id', (int) $pagamento->payment_for)
                ->whereNull('cancelado_em')
                ->whereNull('vencido_em')
                ->where('vence_em', '>=', Carbon::today()->toDateString())
                ->whereRaw('valor - usado > 0')
                ->orderBy('vence_em')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'valor', 'usado']);

            foreach ($creditos as $c) {
                if ($resto <= self::EPS / 10) {
                    break;
                }
                $livre = round((float) $c->valor - (float) $c->usado, 4);
                $parte = round(min($livre, $resto), 4);
                if ($parte <= 0) {
                    continue;
                }
                DB::table('cliente_creditos')->where('business_id', $businessId)->where('id', $c->id)
                    ->update(['usado' => DB::raw('usado + ' . $parte), 'updated_at' => now()]);
                DB::table('cliente_credito_usos')->insert([
                    'business_id' => $businessId,
                    'credito_id' => $c->id,
                    'transaction_payment_id' => (int) $pagamento->id,
                    'valor' => $parte,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $resto = round($resto - $parte, 4);
            }
        });
    }

    /** O pagamento feito com o saldo foi apagado: o que ele usou volta para os créditos. */
    public function desfazerUsos(TransactionPayment $pagamento): void
    {
        if (! self::ligado() || empty($pagamento->business_id)) {
            return;
        }
        $businessId = (int) $pagamento->business_id;

        DB::transaction(function () use ($businessId, $pagamento) {
            $usos = DB::table('cliente_credito_usos')
                ->where('business_id', $businessId)
                ->where('transaction_payment_id', (int) $pagamento->id)
                ->whereNull('desfeito_em')
                ->lockForUpdate()
                ->get(['id', 'credito_id', 'valor']);
            foreach ($usos as $u) {
                DB::table('cliente_creditos')->where('business_id', $businessId)->where('id', $u->credito_id)
                    ->whereNull('vencido_em')
                    ->update(['usado' => DB::raw('GREATEST(0, usado - ' . (float) $u->valor . ')'), 'updated_at' => now()]);
                DB::table('cliente_credito_usos')->where('business_id', $businessId)->where('id', $u->id)
                    ->update(['desfeito_em' => now(), 'updated_at' => now()]);
            }
        });
    }

    /**
     * O cliente vai pagar com o saldo: o crédito que venceu ontem sai agora, sem esperar a rotina da madrugada (UC-VLOJ-644).
     * Só com a chave `credito_vence_na_hora`; desligada, vale até a rotina passar, como sempre. Chamar antes de ler o saldo.
     */
    public function vencerDoCliente(int $businessId, int $contactId): void
    {
        if ($contactId > 0 && app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, 'credito_vence_na_hora')) {
            $this->vencer($businessId, null, false, $contactId);
        }
    }

    /**
     * Vence os créditos cujo `vence_em` já passou: o que sobrou sai do saldo do cliente.
     *
     * @return array{creditos:int, valor:float}
     */
    public function vencer(?int $businessId = null, ?Carbon $hoje = null, bool $simular = false, ?int $contactId = null): array
    {
        if (! self::ligado()) {
            return ['creditos' => 0, 'valor' => 0.0];
        }
        $hoje = ($hoje ?? Carbon::today())->toDateString();
        $total = ['creditos' => 0, 'valor' => 0.0];

        $ids = DB::table('cliente_creditos')
            ->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))
            ->when($contactId !== null, fn ($q) => $q->where('contact_id', $contactId))
            ->whereNull('cancelado_em')
            ->whereNull('vencido_em')
            ->where('vence_em', '<', $hoje)
            ->orderBy('id')
            ->get(['id', 'business_id', 'contact_id']);

        foreach ($ids as $credito) {
            [$id, $biz] = [(int) $credito->id, (int) $credito->business_id];
            DB::transaction(function () use ($id, $biz, $credito, $simular, &$total) {
                // O cliente primeiro, como em quem recebe com o saldo: na ordem contrária os dois se travavam.
                $saldo = (float) (DB::table('contacts')->where('business_id', $biz)->where('id', $credito->contact_id)
                    ->lockForUpdate()->value('balance') ?? 0);
                $c = DB::table('cliente_creditos')->where('business_id', $biz)->where('id', $id)
                    ->whereNull('vencido_em')->whereNull('cancelado_em')->lockForUpdate()->first();
                if ($c === null) {
                    return;
                }
                $restante = round((float) $c->valor - (float) $c->usado, 4);
                $sai = round(max(0.0, min($restante, $saldo)), 4);

                $total['creditos']++;
                $total['valor'] = round($total['valor'] + $sai, 2);
                if ($simular) {
                    return;
                }
                if ($sai > 0) {
                    $contato = Contact::query()->where('business_id', $biz)->where('id', (int) $c->contact_id)->lockForUpdate()->first();
                    if ($contato !== null) {
                        // Mesma conta do TransactionUtil::updateContactBalance (balance −= valor; save()).
                        $contato->balance = (float) $contato->balance - $sai;
                        $contato->save();
                    }
                }
                DB::table('cliente_creditos')->where('business_id', $biz)->where('id', $id)
                    ->update(['vencido' => $sai, 'vencido_em' => now(), 'updated_at' => now()]);
                Log::info('devolucao.credito.vencido', ['business_id' => $biz, 'credito_id' => $id, 'contact_id' => $c->contact_id, 'valor' => $sai]);
            });
        }

        return $total;
    }

    /**
     * A ocorrência foi cancelada: o crédito dela deixa de valer. Recusa se já foi usado ou venceu
     * (o dinheiro já saiu do saldo de outro jeito).
     */
    public function cancelarDaOcorrencia(int $businessId, int $ocorrenciaId, string $numero): void
    {
        if (! self::ligado()) {
            return;
        }
        $c = DB::table('cliente_creditos')->where('business_id', $businessId)->where('ocorrencia_id', $ocorrenciaId)
            ->whereNull('cancelado_em')->lockForUpdate()->first();
        if ($c === null) {
            return;
        }
        if ((float) $c->usado > self::EPS || $c->vencido_em !== null) {
            throw new SellReturnExceedsSold(
                "A ocorrência {$numero} não pode ser cancelada: o crédito dela já foi usado ou venceu."
            );
        }
        DB::table('cliente_creditos')->where('business_id', $businessId)->where('id', $c->id)
            ->update(['cancelado_em' => now(), 'updated_at' => now()]);
    }

    /**
     * O crédito de uma ocorrência, para a gaveta.
     *
     * @return array{valor:float, usado:float, vencido:float, vence_em:string, vencido_em:?string, cancelado:bool}|null
     */
    public function daOcorrencia(int $businessId, int $ocorrenciaId): ?array
    {
        if (! self::ligado()) {
            return null;
        }
        $c = DB::table('cliente_creditos')->where('business_id', $businessId)->where('ocorrencia_id', $ocorrenciaId)
            ->orderByDesc('id')->first();
        if ($c === null) {
            return null;
        }

        return [
            'valor' => round((float) $c->valor, 2),
            'usado' => round((float) $c->usado, 2),
            'vencido' => round((float) $c->vencido, 2),
            'vence_em' => (string) $c->vence_em,
            'vencido_em' => $c->vencido_em === null ? null : (string) $c->vencido_em,
            'cancelado' => $c->cancelado_em !== null,
        ];
    }
}
