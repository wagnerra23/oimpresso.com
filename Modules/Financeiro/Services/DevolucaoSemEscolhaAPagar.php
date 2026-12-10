<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

/**
 * Devolução de venda SEM escolha financeira (API do Connector, tela antiga, ocorrência sem a
 * escolha) vira parcela A PAGAR ao cliente — decisão do Luiz em 2026-12-10 ("seguir caminho do
 * Luiz"): a mesma regra da tela nova com "abater" (2026-12-09, PR #12132).
 *
 * - A parcela a receber da venda NÃO muda (mês fechado e caixa fechado não veem a parcela mudar).
 * - O que a devolução ainda deve ao cliente (total − pagamentos dela) vira um título `pagar`
 *   contra o cliente, "compensar no próximo acerto" (forma `compensacao`), vencimento hoje, na conta
 *   de Deduções do DRE (ParcelaDeDevolucaoAPagar::contaDeDeducao). Com parcela em aberto na venda,
 *   o Financeiro a agrupa com ela (+300,00 − 50,00 = cliente paga 250,00); com a venda quitada, o
 *   Financeiro paga ao cliente ou compensa no próximo acerto.
 * - Ligada à devolução da venda por `origem_chave = devolucao_venda_sr:{sell_return}` (e `_vN` a
 *   cada aumento). Não escreve nada na venda nem na devolução do core.
 * - Por diferença, como o abatimento antigo: aumentou → título novo da diferença; diminuiu (edição,
 *   reembolso pela gaveta, ocorrência cancelada) → cancela os títulos mais novos ainda livres e
 *   recria a sobra. Título já pago (com baixa) ou agrupado não é cancelado: a redução para ali
 *   (`DomainException`) — desfaça o grupo ou o pagamento no Financeiro antes.
 *
 * Só vale para devolução nova (DevolucaoVendaTituloService::segueParcelaAPagar). As antigas seguem
 * abatendo como foram gravadas.
 *
 * Tier 0: `business_id` da devolução em toda leitura e escrita.
 */
class DevolucaoSemEscolhaAPagar
{
    public const PREFIXO = 'devolucao_venda_sr:';

    private const EPS = 0.005;

    public function __construct(
        private LancamentoDeTitulo $lancamento,
        private ParcelaDeDevolucaoAPagar $parcelas,
    ) {
    }

    public static function chave(int $devolucaoId): string
    {
        return self::PREFIXO.$devolucaoId;
    }

    /**
     * Títulos desta devolução que valem (não cancelados), do mais antigo ao mais novo.
     *
     * @return Collection<int, Titulo>
     */
    public function ativos(Transaction $devolucao, bool $travar = false): Collection
    {
        $q = $this->daDevolucao($devolucao)->where('status', '!=', 'cancelado')->orderBy('id');

        return ($travar ? $q->lockForUpdate() : $q)->get();
    }

    /** Quanto desta devolução já está lançado a pagar no Financeiro (títulos que valem). */
    public function lancado(Transaction $devolucao): float
    {
        return round((float) $this->ativos($devolucao)->sum(fn (Titulo $t) => (float) $t->valor_total), 2);
    }

    /**
     * O que já está preso no Financeiro (título com pagamento ou agrupado): não volta mais para a
     * devolução, então não pode ser reembolsado de novo pela gaveta.
     */
    public function travado(Transaction $devolucao): float
    {
        $businessId = (int) $devolucao->business_id;

        return round((float) $this->ativos($devolucao)
            ->filter(fn (Titulo $t) => $this->preso($businessId, $t))
            ->sum(fn (Titulo $t) => (float) $t->valor_total), 2);
    }

    /**
     * Deixa lançado a pagar exatamente `$devido`. Devolve o último título criado (ou null).
     *
     * @param  array{ocorrencia_id:int, observacao:string}|null  $origem  ocorrência que mexeu (lote)
     * @param  Collection<int, Titulo>  $titulosDaVenda  parcelas a receber da venda (para agrupar)
     */
    public function sincronizar(Transaction $devolucao, float $devido, ?array $origem, Collection $titulosDaVenda): ?Titulo
    {
        $businessId = (int) $devolucao->business_id;
        $ativos = $this->ativos($devolucao, true);
        $lancado = round((float) $ativos->sum(fn (Titulo $t) => (float) $t->valor_total), 2);
        $diferenca = round(round($devido, 2) - $lancado, 2);
        if (abs($diferenca) < self::EPS) {
            return null;
        }

        if ($diferenca > 0) {
            return $this->lancar($devolucao, $diferenca, $origem, $titulosDaVenda);
        }

        // Diminuiu: cancela os mais novos ainda livres; a sobra do último volta como título novo.
        $tirar = -$diferenca;
        $ultimo = null;
        foreach ($ativos->sortByDesc('id') as $titulo) {
            if ($tirar < self::EPS) {
                break;
            }
            if ($this->preso($businessId, $titulo)) {
                throw new \DomainException("A parcela a pagar {$titulo->numero} da devolução já foi paga ou agrupada no Financeiro: desfaça lá antes de diminuir a devolução.");
            }
            $valor = round((float) $titulo->valor_total, 2);
            $this->cancelar($titulo, 'devolução alterada');
            if ($valor > $tirar + self::EPS) {
                $ultimo = $this->lancar($devolucao, round($valor - $tirar, 2), $origem, $titulosDaVenda, $titulo);
                $tirar = 0.0;
            } else {
                $tirar = round($tirar - $valor, 2);
            }
        }

        return $ultimo;
    }

    /** Devolução excluída: cancela os títulos ainda livres. O preso fica, e é avisado no log. */
    public function cancelarTodos(Transaction $devolucao, string $motivo): void
    {
        $businessId = (int) $devolucao->business_id;
        foreach ($this->ativos($devolucao, true) as $titulo) {
            if ($this->preso($businessId, $titulo)) {
                \Illuminate\Support\Facades\Log::warning('financeiro.devolucao.a_pagar.preso', [
                    'business_id' => $businessId,
                    'sell_return_id' => $devolucao->id,
                    'titulo_id' => $titulo->id,
                    'motivo' => $motivo,
                ]);

                continue;
            }
            $this->cancelar($titulo, $motivo);
        }
    }

    /**
     * @param  array{ocorrencia_id:int, observacao:string}|null  $origem
     * @param  Collection<int, Titulo>  $titulosDaVenda
     */
    private function lancar(Transaction $devolucao, float $valor, ?array $origem, Collection $titulosDaVenda, ?Titulo $herdaDe = null): Titulo
    {
        $businessId = (int) $devolucao->business_id;
        $numero = (string) ($devolucao->invoice_no ?: '#'.$devolucao->id);
        $contato = empty($devolucao->contact_id) ? null : DB::table('contacts')
            ->where('business_id', $businessId)
            ->where('id', $devolucao->contact_id)
            ->first(['id', 'name', 'supplier_business_name']);

        $meta = [
            'descricao' => "Devolução {$numero} — pagar ao cliente",
            'regra' => 'sem_escolha',
            'devolucao_sell_return_id' => (int) $devolucao->id,
            'agrupar_com' => $titulosDaVenda
                ->filter(fn (Titulo $t) => (float) $t->valor_aberto > self::EPS)
                ->sortBy(fn (Titulo $t) => $t->vencimento->toDateString())
                ->map(fn (Titulo $t) => (string) $t->numero)
                ->values()
                ->all(),
        ];
        $ocorrenciaId = $herdaDe !== null
            ? (int) (((array) ($herdaDe->metadata ?? []))['devolucao_ocorrencia_id'] ?? 0)
            : (int) ($origem['ocorrencia_id'] ?? 0);
        if ($ocorrenciaId > 0) {
            // A mesma chave da parcela da tela nova: o Financeiro mostra o selo da ocorrência.
            $meta['devolucao_ocorrencia_id'] = $ocorrenciaId;
        }
        $criadoPor = (int) ($devolucao->created_by ?? 1);

        return $this->lancamento->criar([
            'business_id' => $businessId,
            'tipo' => 'pagar',
            'cliente_id' => $contato === null ? null : (int) $contato->id,
            'cliente_descricao' => $contato === null ? 'Cliente' : (string) ($contato->supplier_business_name ?: $contato->name),
            'valor_total' => number_format($valor, 2, '.', ''),
            'vencimento' => Carbon::today(config('app.timezone'))->toDateString(),
            'forma_pagamento' => ParcelaDeDevolucaoAPagar::FORMAS['acerto'],
            'plano_conta_id' => $this->parcelas->contaDeDeducao($businessId),
            'origem' => 'manual',
            'origem_chave' => $this->proximaChave($devolucao),
            'observacoes' => $origem !== null && $herdaDe === null
                ? mb_substr("Devolução {$numero}: valor a pagar ao cliente · {$origem['observacao']}", 0, 250)
                : "Devolução {$numero}: valor a pagar ao cliente",
            'metadata' => $meta,
            'created_by' => $criadoPor,
            'updated_by' => $criadoPor,
        ]);
    }

    private function cancelar(Titulo $titulo, string $motivo): void
    {
        $meta = (array) ($titulo->metadata ?? []);
        $meta['motivo_cancelamento'] = $motivo;
        $titulo->fill(['status' => 'cancelado', 'metadata' => $meta])->save();
    }

    /** Título com pagamento (baixa) ou dentro de um agrupamento que vale. */
    private function preso(int $businessId, Titulo $titulo): bool
    {
        $pago = (float) DB::table('fin_titulo_baixas')
            ->where('business_id', $businessId)
            ->where('titulo_id', $titulo->id)
            ->sum('valor_baixa');
        if ($pago > self::EPS) {
            return true;
        }

        return app(AgrupamentoDeTitulos::class)->doTitulo($businessId, (int) $titulo->id) !== null;
    }

    /** `devolucao_venda_sr:{id}` no primeiro, `_v2`, `_v3`... nos seguintes (cancelados contam). */
    private function proximaChave(Transaction $devolucao): string
    {
        $ja = $this->daDevolucao($devolucao)->count();
        $base = self::chave((int) $devolucao->id);

        return $ja === 0 ? $base : $base.'_v'.($ja + 1);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Titulo> */
    private function daDevolucao(Transaction $devolucao)
    {
        $base = self::chave((int) $devolucao->id);

        // SUPERADMIN: Observer sem session — títulos da devolução pelo business_id dela
        return Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', (int) $devolucao->business_id)
            ->where('tipo', 'pagar')
            ->where(fn ($q) => $q->where('origem_chave', $base)
                ->orWhere('origem_chave', 'like', str_replace('_', '\\_', $base).'\\_v%'));
    }
}
