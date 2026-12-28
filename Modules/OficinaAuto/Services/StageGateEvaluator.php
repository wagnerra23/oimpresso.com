<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use Modules\Arquivos\Entities\Arquivo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Services\Recursos\EntregaDaOs;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;
use Modules\OficinaAuto\SideEffects\ConcluirOsOficina;

/**
 * StageGateEvaluator — checklist de bloqueio por etapa (F3 OS-V2-5).
 *
 * Avalia, pra uma ServiceOrder + uma transição FSM (`action_key`), os requisitos que
 * precisam estar satisfeitos ANTES da OS poder avançar. É o ESPELHO servidor do
 * "Checklist de etapa" do drawer — a UI mostra, o backend ENFORÇA
 * (`ServiceOrderFsmActionController::execute` bloqueia 422 quando há requisito
 * bloqueante pendente, salvo override explícito de gerente/superadmin).
 *
 * Regras DATA-DRIVEN por transição (config `RULES` abaixo, keyed por process_key +
 * action_key) — NUNCA hardcoded no componente React. Hoje a config vive como constante
 * de módulo (revisável, versionada, server-side); migrar pra tabela/seeder fica trivial
 * quando houver sinal de customização per-business (ADR 0105 — sem feature sem sinal).
 *
 * Tipos de requisito:
 *   - `auto`   → calculado do estado real (DVI/fotos/itens/aprovação). BLOQUEIA.
 *   - `manual` → conferência humana (advisory). NÃO bloqueia o servidor (o operador
 *     confirma na UI via checkbox persistido local); fica como lembrete na checklist.
 *
 * Multi-tenant Tier 0 [ADR 0093]: opera sobre uma ServiceOrder já scopada por
 * business_id (Route Model Binding + global scope). Só lê relações.
 *
 * @see Modules/OficinaAuto/Database/Seeders/OficinaAutoFsmSeeder.php (processo oficina_mecanica_os)
 * @see app/Http/Controllers/ServiceOrderFsmActionController.php
 * @see resources/js/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderStageGate.tsx
 */
class StageGateEvaluator
{
    public function __construct(private AssinaturaEntrega $assinatura, private AprovacaoDosItens $aprovacaoDosItens)
    {
    }

    /**
     * Config de requisitos por process_key → action_key → list de regras.
     *
     * Cobre o fluxo real de reparo `oficina_mecanica_os` (ADR 0194 · [W] 2026-06-02).
     * Transições sem regra cadastrada => gate satisfeito (não bloqueia).
     *
     * `ajuste` (opcional) = chave de `business.common_settings` que liga a regra; desligada, a regra
     * nem aparece no checklist.
     *
     * @var array<string, array<string, list<array{key:string, label:string, type:string, blocking:bool, ajuste?:string}>>>
     */
    private const RULES = [
        'oficina_mecanica_os' => [
            // Diagnóstico → Aguardando aprovação: precisa da vistoria + foto + orçamento.
            'enviar_orcamento' => [
                ['key' => 'dvi_min',   'label' => 'Vistoria com pelo menos um item',        'type' => 'auto', 'blocking' => true],
                ['key' => 'dvi_foto',  'label' => 'Pelo menos uma foto na vistoria',        'type' => 'auto', 'blocking' => true],
                ['key' => 'orcamento', 'label' => 'Orçamento com pelo menos um item',  'type' => 'auto', 'blocking' => true],
            ],
            // Aguardando aprovação → (peças|execução): exige aprovação do cliente registrada.
            'aprovar_pedir_pecas' => [
                ['key' => 'aprovado', 'label' => 'Aprovação do cliente registrada', 'type' => 'auto', 'blocking' => true],
            ],
            'aprovar_executar' => [
                ['key' => 'aprovado', 'label' => 'Aprovação do cliente registrada', 'type' => 'auto', 'blocking' => true],
            ],
            // Execução → Pronto p/ retirar: conferência humana dos itens executados.
            // Sem flag de "item concluído" no schema (ADR 0105 — sem sinal) → manual/advisory.
            'concluir_servico' => [
                ['key' => 'itens_exec', 'label' => 'Itens do serviço executados (conferir)', 'type' => 'manual', 'blocking' => false],
                ['key' => 'tem_item',   'label' => 'Orçamento com pelo menos um item',        'type' => 'auto',   'blocking' => true],
            ],
            // Pronto p/ retirar → Entregue: o veículo só sai com foto do serviço feito
            // (US-OFICINA-047 · UC-FLX-22). Fica na entrega, não no concluir_servico, porque é o
            // último ponto antes de o veículo sair e é a etapa que o modelo "Oficina mecânica" do
            // catálogo marca ("Entregue · Fotos do serviço").
            // Assinatura do cliente (US-OFICINA-048 · UC-FLX-22): só entra quando a empresa liga
            // `common_settings[oficina_entrega_exige_assinatura]` (desligada por padrão) — com ela
            // desligada o checklist é exatamente o de antes.
            'entregar' => [
                ['key' => 'servico_foto', 'label' => 'Foto do serviço feito (enviada depois de a OS entrar em execução)', 'type' => 'auto', 'blocking' => true],
                ['key' => 'assinatura', 'label' => 'Assinatura do cliente', 'type' => 'auto', 'blocking' => true, 'ajuste' => AssinaturaEntrega::CHAVE],
            ],
        ],
    ];

    /** Ações que geram a venda: sem cliente não concluem ([W] 2026-12-21). */
    private const ACOES_QUE_COBRAM = [
        'oficina_mecanica_os' => ['concluir_servico', 'entregar'],
        'cacamba_manutencao'  => ['concluir'],
    ];

    /** Ações em que o carro sai da oficina. */
    private const ACOES_DE_ENTREGA = ['entregar'];

    /** Requisito que nem o gerente libera: a trava está em ConcluirOsOficina. */
    public const SEM_LIBERACAO = 'cliente';

    /** @param  array{requirements:list<array{key:string,ok:bool}>}  $gate */
    public static function podeSerLiberado(array $gate): bool
    {
        return ! in_array(self::SEM_LIBERACAO, array_column($gate['requirements'], 'key'), true);
    }

    /**
     * Avalia o gate de uma transição.
     *
     * @return array{
     *   action_key:string,
     *   requirements:list<array{key:string,label:string,type:string,ok:bool,blocking:bool}>,
     *   blocking_unmet:int,
     *   total:int,
     *   done:int,
     *   satisfied:bool
     * }
     */
    public function evaluate(ServiceOrder $order, ?string $processKey, string $actionKey): array
    {
        $rules = [];
        foreach (self::RULES[$processKey ?? ''][$actionKey] ?? [] as $regra) {
            if (! isset($regra['ajuste']) || $this->assinatura->exigida((int) $order->business_id)) {
                $rules[] = $regra;
            }
        }

        // Só aparece quando falta: OS com cliente segue com o checklist de sempre.
        if (in_array($actionKey, self::ACOES_QUE_COBRAM[$processKey ?? ''] ?? [], true) && ConcluirOsOficina::faltaCliente($order)) {
            array_unshift($rules, ['key' => self::SEM_LIBERACAO, 'label' => 'Cliente informado na OS', 'type' => 'auto', 'blocking' => true]);
        }

        // UC-OBD-17: entrou item (ou subiu preço) depois do sim do cliente. Só aparece quando falta.
        if (in_array($actionKey, self::ACOES_QUE_COBRAM[$processKey ?? ''] ?? [], true) && $this->aprovacaoDosItens->faltaNovoSim($order)) {
            $rules[] = ['key' => 'novo_sim', 'label' => 'Cliente aprovou o que entrou depois do sim (envie o orçamento de novo)', 'type' => 'auto', 'blocking' => true];
        }

        // Função `entrega`: a conta em aberto prende o carro. Aparece antes do clique, e só enquanto falta.
        if (in_array($actionKey, self::ACOES_DE_ENTREGA, true) && app(RecursosDaOficina::class)->ligado((int) $order->business_id, 'entrega') && ($entrega = app(EntregaDaOs::class))->prenderia($order)) {
            $rules[] = ['key' => 'pagamento', 'label' => 'Pagamento recebido (faltam R$ '.number_format($entrega->faltaReceber($order), 2, ',', '.').')', 'type' => 'auto', 'blocking' => true];
        }

        if (empty($rules)) {
            return [
                'action_key'     => $actionKey,
                'requirements'   => [],
                'blocking_unmet' => 0,
                'total'          => 0,
                'done'           => 0,
                'satisfied'      => true,
            ];
        }

        $chaves = array_column($rules, 'key');
        $ctx = $this->context($order, in_array('servico_foto', $chaves, true), in_array('assinatura', $chaves, true));

        $requirements = [];
        $blockingUnmet = 0;
        $done = 0;

        foreach ($rules as $rule) {
            $ok = $this->checkRule($rule['key'], $ctx);
            if ($ok) {
                $done++;
            }
            if ($rule['blocking'] && ! $ok) {
                $blockingUnmet++;
            }
            $requirements[] = [
                'key'      => $rule['key'],
                'label'    => $rule['label'],
                'type'     => $rule['type'],
                'ok'       => $ok,
                'blocking' => $rule['blocking'],
            ];
        }

        return [
            'action_key'     => $actionKey,
            'requirements'   => $requirements,
            'blocking_unmet' => $blockingUnmet,
            'total'          => count($rules),
            'done'           => $done,
            'satisfied'      => $blockingUnmet === 0,
        ];
    }

    /**
     * Snapshot do estado real da OS pros requisitos `auto`.
     *
     * `servico_photos` só é calculado quando a transição pede (`$comFotoServico`) — custa uma
     * consulta na trilha FSM.
     *
     * @return array{dvi_count:int, dvi_photos:int, items_count:int, approval_state:string, servico_photos:int, assinatura:bool}
     */
    private function context(ServiceOrder $order, bool $comFotoServico = false, bool $comAssinatura = false): array
    {
        // loadMissing é idempotente — não re-busca relações já carregadas pelo Controller.
        $order->loadMissing([
            'dviInspectionItems',
            'dviInspectionItems.arquivos',
            'items',
            'arquivos',
        ]);

        $dvi = $order->dviInspectionItems;

        // Fotos: por item DVI (HasArquivos) OU foto OS-level (laudo). Qualquer uma conta.
        $dviItemPhotos = (int) $dvi->sum(fn ($item) => $item->arquivos->count());
        $laudoPhotos = (int) $order->arquivos->count();

        return [
            'dvi_count'      => $dvi->count(),
            'dvi_photos'     => $dviItemPhotos + $laudoPhotos,
            'items_count'    => $order->items->count(),
            'approval_state' => $order->approval_state,
            'servico_photos' => $comFotoServico ? $this->fotosDoServico($order) : 0,
            'assinatura'     => $comAssinatura && $this->assinatura->colhida($order),
        ];
    }

    /**
     * Fotos do serviço feito: as da OS e as dos itens da vistoria enviadas a partir do momento
     * em que a OS entrou em `em_execucao` (última entrada na trilha FSM do processo da oficina).
     *
     * Não existe marcação de "foto do serviço" no arquivo — o laudo e a vistoria usam o mesmo
     * anexo. A data de envio contra a entrada na execução é o que separa a foto do antes da
     * foto do depois. Limite: OS que chegou a "Pronto p/ retirar" sem passar por `em_execucao`
     * na trilha (importada ou repontuada direto) não tem referência — aí qualquer foto da OS
     * conta, como no gate da vistoria.
     * Só imagem conta: o app também aceita PDF como anexo da OS, e PDF não é foto do serviço.
     *
     * Tier 0 (ADR 0093): o app chama sem sessão, e sem sessão o escopo global do Arquivo não
     * filtra. Por isso a trilha e as fotos são filtradas pelo business_id da OS aqui.
     */
    private function fotosDoServico(ServiceOrder $order): int
    {
        $bizId = (int) $order->business_id;

        $inicio = DB::table('sale_stage_history as h')
            ->join('sale_process_stages as s', 's.id', '=', 'h.to_stage_id')
            ->join('sale_processes as p', 'p.id', '=', 's.process_id')
            ->where('h.business_id', $bizId)
            ->where('p.business_id', $bizId)
            ->where('h.transaction_id', $order->id)
            ->where('p.key', 'oficina_mecanica_os')
            ->where('s.key', 'em_execucao')
            ->max('h.executed_at');
        $desde = $inicio !== null ? Carbon::parse($inicio) : null;

        /** @var \Illuminate\Support\Collection<int, Arquivo> $fotos */
        $fotos = $order->arquivos->concat($order->dviInspectionItems->flatMap(fn ($item) => $item->arquivos));

        return $fotos
            ->filter(fn ($a) => (int) $a->business_id === $bizId)
            ->filter(fn ($a) => str_starts_with((string) $a->mime_type, 'image/'))
            ->filter(fn ($a) => $desde === null || ($a->created_at !== null && $a->created_at->gte($desde)))
            ->count();
    }

    /**
     * @param  array{dvi_count:int, dvi_photos:int, items_count:int, approval_state:string, servico_photos:int, assinatura:bool}  $ctx
     */
    private function checkRule(string $key, array $ctx): bool
    {
        return match ($key) {
            'dvi_min'    => $ctx['dvi_count'] >= 1,
            'dvi_foto'   => $ctx['dvi_photos'] >= 1,
            'orcamento'  => $ctx['items_count'] >= 1,
            'tem_item'   => $ctx['items_count'] >= 1,
            self::SEM_LIBERACAO => false, // a regra só entra na lista quando o cliente falta
            'novo_sim'   => false, // idem: só entra quando falta o novo sim
            'pagamento'  => false, // idem: só entra enquanto falta receber
            'aprovado'   => $ctx['approval_state'] === 'approved',
            'servico_foto' => $ctx['servico_photos'] >= 1,
            'assinatura' => $ctx['assinatura'],
            'itens_exec' => true, // manual/advisory — operador confere; não bloqueia servidor
            default      => true,
        };
    }
}
