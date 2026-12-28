<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contracts\Financeiro\ContaAReceberDaOrigem as Contrato;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

/** Conta a receber pedida pelo núcleo, pela mesma porta dos outros módulos (CriaTituloAReceber). Tier 0: empresa sempre explícita. */
final class ContaAReceberDaOrigem implements Contrato
{
    public function __construct(private readonly CriaTituloAReceber $titulos, private readonly CobrancaAbertaDoTitulo $cobrancas) {}

    public function lancar(int $businessId, string $origem, int $origemId, int $contatoId, float $valor, string $vencimento, string $competencia, string $descricao, int $userId): bool
    {
        $nome = (string) DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->value('name');
        $this->titulos->criarAReceber(new NovoTituloAReceber(businessId: $businessId, contatoId: $contatoId, valor: $valor, vencimento: $vencimento, descricao: $nome === '' ? $descricao : $nome,
            origemTipo: $origem, origemId: $origemId, criadoPor: $userId, competenciaMes: $competencia, observacoes: $descricao));

        return true;
    }

    public function situacoes(int $businessId, string $origem, array $origemIds): array
    {
        $chaves = [];
        foreach ($origemIds as $id) {
            $chaves[NovoTituloAReceber::chave($origem, $id)] = $id;
        }

        return DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('origem_chave', array_map('strval', array_keys($chaves)))->pluck('status', 'origem_chave')
            ->mapWithKeys(fn ($s, $c) => [$chaves[$c] => (string) $s])->all();
    }

    public function cancelar(int $businessId, string $origem, int $origemId, string $motivo, int $userId): ?string
    {
        return DB::transaction(function () use ($businessId, $origem, $origemId, $motivo, $userId): ?string {
            // SUPERADMIN: a empresa é a do pedido, e não a da sessão; o filtro é o where business_id explícito
            $t = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->where('origem_chave', NovoTituloAReceber::chave($origem, $origemId))->lockForUpdate()->first();
            if ($t === null || $t->status === 'cancelado') {
                return null;
            }
            if ($t->status !== 'aberto' || Titulo::idsComBaixaAtiva($businessId, [(int) $t->id]) !== []) {
                return Titulo::MSG_CANCELAR_COM_BAIXA;
            }
            // Boleto ou Pix emitido: o cliente ainda poderia pagar uma conta que não existe mais.
            if ($this->cobrancas->abertas($businessId, (int) $t->id)->isNotEmpty()) {
                return 'Há um boleto ou Pix emitido para esta conta. Cancele a cobrança no Financeiro antes.';
            }
            $t->fill(['status' => 'cancelado', 'metadata' => ['motivo_cancelamento' => $motivo] + (array) ($t->metadata ?? []), 'updated_by' => $userId])->save();

            return null;
        });
    }
}
