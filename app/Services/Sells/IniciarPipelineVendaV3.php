<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Domain\Fsm\Modelos\CatalogoModelos;
use App\Domain\Fsm\Models\ModeloEmpresa;
use App\Domain\Fsm\Models\SaleProcess;
use App\Domain\Fsm\Models\SaleStageHistory;
use App\Domain\Fsm\Services\InitialStageResolver;
use App\Domain\Fsm\Support\FsmAuthorizationFlag;
use App\Scopes\ScopeByBusiness;
use App\Transaction;
use Database\Seeders\FsmProcessoVendaComProducaoSeeder;
use Illuminate\Support\Facades\Schema;

/**
 * Põe a venda gravada pela Venda V3 (`Sells/CreateV3.tsx`) no processo `venda_com_producao`
 * (UC-V400 / UC-V401 · ADR 0143).
 *
 * Só a V3 entra aqui: o `SellPosController@store` chama este serviço quando o payload traz
 * `origem_tela=venda_v3`. A venda pelo `/pos/create` (`Sells/Create.tsx`) continua nascendo
 * fora do pipeline, como sempre (Fronteira do `CreateV3.casos.md`).
 *
 * Mesmo caminho auditado do `SaleFsmActionController::startPipeline` e do
 * `IniciarPipelineMarketplace`: o estágio vem do `InitialStageResolver`, a escrita de
 * `current_stage_id` é autorizada por `FsmAuthorizationFlag::mark` (o trait
 * `GuardsFsmTransitions` barra qualquer outra) e o início fica em `sale_stage_history` sem ação.
 *
 * A empresa sem o processo ganha o processo na hora (seeder idempotente), como o marketplace
 * faz — senão a venda da V3 nasceria fora do pipeline em silêncio, que é o defeito consertado.
 *
 * Gráfica (US-SELL-082 · UC-PCROT-07/08): sem flag desde [W] 2026-12-13, com o
 * modelo de fluxo da empresa (`fsm_modelos_empresa`, ADR 0435) sendo um que produz por OS — os que têm
 * processo de produção no catálogo: cv-pequena, cv-pcp e grafica —, a venda entra no processo de
 * venda DO MODELO, na etapa inicial dele (Orçamento). É esse processo que, em "Aprovado", cria a OS
 * do PCP por item (CriarOsDaVenda, gancho do ProducaoServiceProvider); o `venda_com_producao` nunca
 * cria. Sem modelo, com o legado, com modelo sem produção ou com o processo do modelo
 * desativado: o caminho de antes, sem mudança.
 */
class IniciarPipelineVendaV3
{
    public const ORIGEM = 'venda_v3';

    /** Público: a Situação da V3 (SellsV3Controller::etapasDaVenda) mostra as etapas deste processo. */
    public const PROCESSO = 'venda_com_producao';

    public function __construct(private InitialStageResolver $resolver)
    {
    }

    /**
     * Chave do processo em que a venda V3 desta empresa entra: o do modelo de gráfica ou o
     * `venda_com_producao`. Pública para a Situação da V3 mostrar as etapas certas.
     */
    public function chaveDoProcesso(int $businessId): string
    {
        return $this->processoDoModelo($businessId)?->key ?? self::PROCESSO;
    }

    /**
     * Onde a venda está para a produção por OS (UC-V466): 'aprovada', 'aguarda' (parou antes de Aprovado) ou null quando a
     * empresa não produz por OS ou a venda está em outro processo.
     */
    public function situacaoNaProducao(int $businessId, int $etapaId): ?string
    {
        $processo = $etapaId > 0 ? $this->processoDoModelo($businessId) : null;
        $etapa = $processo?->stages()->toBase()->where('id', $etapaId)->first(['key', 'sort_order']);
        $aprovado = $etapa === null ? null : $processo->stages()->toBase()->where('key', AprovarOrcamentoConvertidoV3::ETAPA_APROVADO)->value('sort_order');

        return $aprovado === null ? null : ((int) $etapa->sort_order < (int) $aprovado ? 'aguarda' : 'aprovada');
    }

    public function iniciar(Transaction $venda, int $userId): void
    {
        if ($venda->current_stage_id !== null) {
            return;
        }

        $businessId = (int) $venda->business_id;
        $doModelo = $this->processoDoModelo($businessId);
        if ($doModelo !== null) {
            $this->iniciarNoModelo($venda, $doModelo, $userId);

            return;
        }

        $processo = $this->processo($businessId);
        if (! $processo) {
            (new FsmProcessoVendaComProducaoSeeder())->runForBusiness($businessId);
            $processo = $this->processo($businessId);
        }
        if (! $processo) {
            // O processo existe mas foi desativado pela empresa: é escolha dela, a venda segue
            // gravada sem pipeline, como o startPipeline recusaria.
            \Log::warning('Venda V3 sem pipeline: processo venda_com_producao inativo', [
                'business_id' => $businessId, 'transaction_id' => (int) $venda->id,
            ]);

            return;
        }

        $stageKey = $this->resolver->resolve($venda);
        $stageId = (int) $processo->stages()->where('key', $stageKey)->firstOrFail()->getKey();

        FsmAuthorizationFlag::mark($venda::class, $venda->getKey());
        $venda->current_stage_id = $stageId;
        $venda->save();

        SaleStageHistory::withoutGlobalScope(ScopeByBusiness::class)->create([
            'business_id' => $businessId,
            'transaction_id' => (int) $venda->id,
            'action_id' => null,
            'from_stage_id' => null,
            'to_stage_id' => $stageId,
            'user_id' => $userId,
            'payload_snapshot' => [
                'pipeline_started' => true,
                'process_key' => self::PROCESSO,
                'origem' => self::ORIGEM,
                'mapped_from' => "status={$venda->status} payment_status={$venda->payment_status} sub_status={$venda->sub_status}",
            ],
            'executed_at' => now(),
        ]);
    }

    /**
     * Entra na etapa inicial do processo do modelo (o InitialStageResolver mapeia para as chaves do
     * `venda_com_producao`, que o modelo não tem). Mesma escrita auditada do caminho de antes.
     */
    private function iniciarNoModelo(Transaction $venda, SaleProcess $processo, int $userId): void
    {
        $inicial = $processo->stages()->where('is_initial', true)->orderBy('sort_order')->firstOrFail();
        $stageId = (int) $inicial->getKey();

        FsmAuthorizationFlag::mark($venda::class, $venda->getKey());
        $venda->current_stage_id = $stageId;
        $venda->save();

        SaleStageHistory::withoutGlobalScope(ScopeByBusiness::class)->create([
            'business_id' => (int) $venda->business_id,
            'transaction_id' => (int) $venda->id,
            'action_id' => null,
            'from_stage_id' => null,
            'to_stage_id' => $stageId,
            'user_id' => $userId,
            'payload_snapshot' => [
                'pipeline_started' => true,
                'process_key' => (string) $processo->key,
                'modelo' => (string) $processo->modelo,
                'origem' => self::ORIGEM,
                'mapped_from' => "status={$venda->status} payment_status={$venda->payment_status} sub_status={$venda->sub_status}",
            ],
            'executed_at' => now(),
        ]);
    }

    /**
     * Processo de venda do modelo de gráfica da empresa, ativo; null = caminho de antes.
     *
     * Tier 0: o modelo e o processo são lidos com o `business_id` da venda (o global scope lê a
     * sessão, e este serviço roda dentro do store com a empresa já resolvida).
     */
    private function processoDoModelo(int $businessId): ?SaleProcess
    {
        if (! Schema::hasTable('fsm_modelos_empresa')) {
            return null;
        }
        $modelo = ModeloEmpresa::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->value('modelo');
        if (! is_string($modelo) || $modelo === CatalogoModelos::LEGADO) {
            return null;
        }
        // Só modelo que produz por OS: sem processo de produção no catálogo, a aprovação não cria OS.
        $definicao = CatalogoModelos::modelo($modelo);
        if ($definicao === null || ! isset($definicao['processos']['producao'])) {
            return null;
        }

        $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('key', CatalogoModelos::chaveProcesso($modelo, 'venda'))
            ->where('active', true)
            ->first();
        if (! $processo) {
            // O modelo foi escolhido mas o processo de venda dele não está ativo: a venda segue no de antes.
            \Log::warning('Venda V3 da gráfica no processo antigo: processo de venda do modelo ausente ou inativo', [
                'business_id' => $businessId, 'modelo' => $modelo,
            ]);
        }

        return $processo;
    }

    private function processo(int $businessId): ?SaleProcess
    {
        return SaleProcess::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('key', self::PROCESSO)
            ->where('active', true)
            ->first();
    }
}
