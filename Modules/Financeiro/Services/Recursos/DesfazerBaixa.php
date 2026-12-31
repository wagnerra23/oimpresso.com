<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Contracts\Financeiro\RecebimentoDeFora;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\EstornoDeBaixa;

/**
 * Desfazer pela tela um recebimento ou pagamento dado por engano (US-FIN-104). Nasce a linha contrária e a conta volta a
 * ficar em aberto; nada se apaga. O que veio de outro lugar (venda, banco, extrato, cheque) se desfaz lá, senão os dois
 * lados deixariam de bater.
 */
final class DesfazerBaixa implements RecebimentoDeFora
{
    public function __construct(private readonly BaixaManual $baixa)
    {
    }

    /** @throws \DomainException recusa, com a frase para a tela */
    public function desfazer(int $businessId, int $tituloId, string $motivo, int $userId): Titulo
    {
        $trava = app(PagamentoDaVendaPeloFinanceiro::class);
        $origens = $trava->origensDoTitulo($businessId, $tituloId);
        PagamentoDaVendaPeloFinanceiro::temTitulos(); // antes da transação: ver o motivo lá
        $titulo = DB::transaction(function () use ($businessId, $tituloId, $motivo, $userId, $trava, $origens): Titulo {
            // A venda e as contas dela primeiro, na ordem de quem recebe na venda: um espera o outro, sem impasse.
            array_map(fn (int $id) => $trava->travar($businessId, $id), $origens);
            // SUPERADMIN: empresa explícita; trava a conta para dois cliques não estornarem duas vezes.
            $titulo = Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->lockForUpdate()->findOrFail($tituloId);
            $baixas = TituloBaixa::semEstornadas(TituloBaixa::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)
                ->where('titulo_id', $titulo->id))->where(fn ($q) => $q->whereNull('meio_pagamento')
                ->orWhereNotIn('meio_pagamento', [TituloBaixa::MEIO_COMPENSACAO, 'retencao']))->orderBy('id')->get();
            $recusa = $this->recusa($businessId, $titulo, $baixas);
            if ($recusa !== null) {
                throw new \DomainException($recusa);
            }
            foreach ($baixas as $b) {
                $this->baixa->estornar($businessId, (int) $b->id, $userId, 'Desfeita: '.$motivo);
            }
            EstornoDeBaixa::historico($titulo->refresh(), User::findOrFail($userId),
                ($titulo->tipo === 'receber' ? 'Recebimento desfeito' : 'Pagamento desfeito').'. Motivo: '.$motivo);

            return $titulo;
        });
        $this->baixa->acertarOrigem($businessId, (int) $titulo->id);

        if ($titulo->status !== 'cancelado' || $titulo->titulo_pai_id === null) {
            return $titulo;
        }

        // SUPERADMIN: empresa explícita. O pedaço de um recebimento em partes voltou para a conta de onde saiu: é ela que está em
        // aberto. Fora do alcance da pessoa (US-FIN-102), fica o pedaço, que ela já via.
        return app(ContasDaLoja::class)->limitar(Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId), $businessId, User::find($userId))->find($titulo->titulo_pai_id) ?? $titulo;
    }

    /** @param \Illuminate\Support\Collection<int, TituloBaixa> $baixas */
    private function recusa(int $businessId, Titulo $titulo, \Illuminate\Support\Collection $baixas): ?string
    {
        return match (true) {
            $titulo->status === 'cancelado' => 'Esta conta está cancelada.',
            $baixas->isEmpty() => 'Esta conta não tem recebimento nem pagamento para desfazer. Se ela foi agrupada, desfaça o agrupamento.',
            ! empty($titulo->metadata['restante_id']) => 'Este pagamento em parte foi feito no celular: desfaça por lá, para o restante voltar junto.',
            $baixas->contains(fn (TituloBaixa $b) => $b->transaction_payment_id !== null) => 'Este pagamento foi registrado na venda ou na compra: desfaça por lá.',
            default => $this->deForaDaTela($businessId, $baixas),
        };
    }

    /**
     * UC-VLOJ-797: a mesma recusa para quem exclui o recebimento pela venda ou pela compra.
     *
     * @param list<int> $pagamentos ids de transaction_payments
     */
    public function recusaDosPagamentos(int $businessId, array $pagamentos): ?string
    {
        // SUPERADMIN: empresa explícita.
        $baixas = TituloBaixa::semEstornadas(TituloBaixa::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)
            ->whereIn('transaction_payment_id', $pagamentos))->get();

        return $baixas->isEmpty() ? null : $this->deForaDaTela($businessId, $baixas);
    }

    /** @param \Illuminate\Support\Collection<int, TituloBaixa> $baixas */
    private function deForaDaTela(int $businessId, \Illuminate\Support\Collection $baixas): ?string
    {
        $ids = $baixas->pluck('id')->all();
        $tem = fn (string $tabela, ?string $desfeita = null) => DB::table($tabela)->where('business_id', $businessId)->whereIn('baixa_id', $ids)
            ->when($desfeita !== null, fn ($q) => $q->whereNull($desfeita))->exists();

        return match (true) {
            $baixas->contains(fn (TituloBaixa $b) => $b->getAttribute('cobranca_id') !== null) || $tem('fin_pagamentos_banco') => self::DO_BANCO,
            $tem('fin_conciliacao_partes', 'desfeita_em') => 'Esta baixa veio do extrato: desfaça na Conciliação.',
            $tem('fin_cheques') => 'Esta baixa é de um cheque: registre a devolução em Rotinas › Cheques.',
            default => null,
        };
    }
}
