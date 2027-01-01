<?php

namespace Modules\Fiscal\Http\Controllers;

use App\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\Funcoes\AvisosDaCarta;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Manifestacao\ManifestacaoService;
use Modules\NfeBrasil\Services\NfeCartaCorrecaoService;
use Modules\NfeBrasil\Services\NfeInutilizacaoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Support\RecusaDaNota;

/**
 * Ações de mutação fiscal (Wave 4) — thin delegate.
 *
 * Delega pra Services existentes em Modules/NfeBrasil sem duplicar lógica:
 *  - Cancelar NFe → NfeService::cancelar (FSM cascade ADR 0143 LIVE biz=1)
 *  - Manifestar DF-e → ManifestacaoService (cienciar/confirmar/desconhecer/nao-realizada)
 *
 * Retorna back()->with('flash') pra usuário ficar na tela Fiscal cockpit.
 *
 * Multi-tenant Tier 0 (ADR 0093):
 *  - $businessId via session('user.business_id')
 *  - guard explícito no findOrFail (HasBusinessScope cobre, mas defesa em profundidade)
 *
 * Permissões:
 *  - fiscal.nfe.acoes: cancelar NFe
 *  - fiscal.dfe.manage: manifestar DF-e
 *
 * Throttle 30/min anti-DOS herda do pattern Modules/NfeBrasil/Routes/web.php
 * (proteção SEFAZ — disparos descontrolados podem ban IP no webservice).
 *
 * Wave 5 (PR #5) adicionou:
 *  - cartaCorrecao (CCe 110110) → NfeCartaCorrecaoService
 *  - inutilizar (faixa numérica) → NfeInutilizacaoService
 *
 * Retransmitir nota rejeitada permanece backlog PR #6 (re-build payload).
 */
class AcoesController extends Controller
{
    /**
     * Teto de notas por lote de manifestação.
     *
     * Existe pra que o relatório caiba no request: o laço é sequencial e cada nota é uma ida
     * à SEFAZ. O `LOTE_ORCAMENTO_SEGUNDOS` é a defesa real (para antes do `max_execution_time`
     * e devolve as restantes como "não tentadas"); este teto só evita aceitar um payload que
     * jamais caberia — e mantém o front honesto sobre quantas dá pra selecionar de uma vez.
     */
    public const LOTE_MAX_NOTAS = 50;

    /**
     * Orçamento de tempo do laço do lote, em segundos.
     *
     * Abaixo do `max_execution_time` típico do shared hosting (60s). Quando estoura, o laço
     * PARA e as notas restantes voltam como "não tentadas" — o relatório sempre chega. Sem
     * isso, o request morreria no meio com metade das notas já manifestadas na SEFAZ e nenhum
     * registro do que aconteceu, que é o lote silencioso que esta tela não pode ter.
     */
    public const LOTE_ORCAMENTO_SEGUNDOS = 45.0;

    /**
     * POST /fiscal/acoes/nfe/{emissao}/cancelar
     *
     * Cancela NFe/NFC-e autorizada dentro da janela legal (24h NFCe / 168h NFe).
     * Justificativa obrigatória ≥15 caracteres (regra CONFAZ).
     *
     * Chama NfeService::cancelar que orquestra:
     *  - Validação janela legal
     *  - Envio evento 110111 SEFAZ
     *  - Persistir NfeEvento (cstat 135 = homologado)
     *  - Update NfeEmissao.status='cancelada'
     *
     * Até 2026-10-26 esta lista dizia "dispara FSM cascade ADR 0143" — medido: o NfeService::cancelar
     * não dispara FSM nenhuma. Agora, com `escopo=venda` (R-NFE-044), este método executa a ação FSM
     * `cancelar_venda` da venda depois de a nota ser cancelada; com `escopo=nota` (padrão) só a nota.
     */
    public function cancelarNfe(Request $request, NfeService $nfeService, int $emissao): RedirectResponse
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes')) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }

        $data = $request->validate([
            'motivo' => ['required', 'string', 'min:15', 'max:255'],
            // R-NFE-044 · a tela pergunta: só a nota (para reemitir) ou a venda junto. Sem o campo,
            // só a nota — o comportamento de antes, para quem ainda não manda a escolha.
            'escopo' => ['sometimes', 'string', 'in:nota,venda'],
        ]);
        $cancelarVenda = ($data['escopo'] ?? 'nota') === 'venda';

        $businessId = (int) session('user.business_id');

        // Defesa em profundidade — global scope já filtra, mas guard explícito
        // protege caso futuro alguém remova HasBusinessScope.
        $nfeEmissao = NfeEmissao::query()
            ->where('id', $emissao)
            ->where('business_id', $businessId)
            ->firstOrFail();

        if ($nfeEmissao->status !== 'autorizada') {
            return back()->with('error', "Apenas notas autorizadas podem ser canceladas. Status atual: {$nfeEmissao->status}");
        }

        // R-NFE-044 · com "venda junto", confere ANTES se a venda pode ser cancelada — senão a nota
        // ficaria cancelada na SEFAZ (irreversível) com a venda de pé. Recusou: nada é cancelado.
        if ($cancelarVenda && ($recusa = $this->recusaDaVenda($businessId, $nfeEmissao)) !== null) {
            return back()->with('error', "Nada foi cancelado. {$recusa}");
        }

        try {
            $evento = $nfeService->cancelar($businessId, $nfeEmissao->id, $data['motivo']);

            Log::info('Fiscal.acoes.cancelarNfe ok', [
                'business_id'    => $businessId,
                'nfe_emissao_id' => $nfeEmissao->id,
                'evento_id'      => $evento->id,
                'cstat_evento'   => $evento->cstat_evento,
            ]);

            $msg = "NFe {$nfeEmissao->numero} cancelada · cstat {$evento->cstat_evento}";
            if (! $cancelarVenda) {
                return back()->with('success', $msg);
            }

            // R-NFE-044 · "cancelar a venda junto": a ação FSM `cancelar_venda` da venda da nota, que
            // roda o CancelarVendaCascade (notas por job idempotente, boleto pendente, reserva de
            // estoque, aviso ao cliente). A nota já cancelada não é cancelada de novo.
            [$ok, $msgVenda] = $this->cancelarVendaDaNota($businessId, $nfeEmissao, $data['motivo']);

            return back()->with($ok ? 'success' : 'error', "{$msg}. {$msgVenda}");
        } catch (\Throwable $e) {
            Log::error('Fiscal.acoes.cancelarNfe falhou', [
                'business_id'    => $businessId,
                'nfe_emissao_id' => $nfeEmissao->id,
                'error'          => $e->getMessage(),
            ]);

            report($e);

            return back()->with('error', self::falhaGenerica('cancelar a NF-e'));
        }
    }

    /**
     * R-NFE-044 · cancela a venda de uma nota pela ação FSM `cancelar_venda` (mesmo tenant).
     *
     * @return array{0: bool, 1: string}
     */
    protected function cancelarVendaDaNota(int $businessId, NfeEmissao $nota, string $motivo): array
    {
        if (($recusa = $this->recusaDaVenda($businessId, $nota)) !== null) {
            return [false, $recusa];
        }
        $venda = $this->vendaDaNota($businessId, $nota);

        // A vez vem antes da transação: quem devolve ou exclui esta venda espera, em vez de os dois se travarem.
        $fila = app(\App\Services\Estoque\Vez::class);
        $vez = ["documento:{$businessId}:{$venda->id}"];
        if (! $fila->pegar($vez)) {
            return [false, "A venda #{$venda->id} não foi cancelada: outra pessoa está gravando nela. Espere um instante e cancele a venda pela tela de Vendas."];
        }
        try {
            app(\App\Domain\Fsm\Services\ExecuteStageActionService::class)
                ->execute($venda->refresh(), 'cancelar_venda', auth()->user(), ['motivo' => $motivo]);
        } catch (\Throwable $e) {
            Log::warning('Fiscal.acoes.cancelarNfe: venda não cancelada', [
                'business_id' => $businessId, 'transaction_id' => $venda->id, 'error' => $e->getMessage(),
            ]);

            report($e);

            return [false, "A venda #{$venda->id} não foi cancelada. O erro foi registrado; tente de novo ou fale com o suporte."];
        } finally {
            $fila->soltar($vez);
        }

        return [true, "Venda #{$venda->id} cancelada."];
    }

    private function vendaDaNota(int $businessId, NfeEmissao $nota): ?\App\Transaction
    {
        return \App\Transaction::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $nota->transaction_id)
            ->where('type', 'sell')
            ->first();
    }

    /**
     * R-NFE-044 · por que a venda da nota NÃO pode ser cancelada (null = pode). Usa as pendências do
     * cancelamento da venda (US-SELL-077, `App\Services\Sells\CancelamentoDaVenda`: venda com dinheiro
     * recebido não cancela) quando o serviço existe — o texto vem dele, não é repetido aqui.
     */
    protected function recusaDaVenda(int $businessId, NfeEmissao $nota): ?string
    {
        $venda = $this->vendaDaNota($businessId, $nota);
        if ($venda === null) {
            return 'A nota não tem venda nesta empresa — nada mais foi cancelado.';
        }
        if (empty($venda->current_stage_id)) {
            return "A venda #{$venda->id} não está no fluxo de vendas; cancele-a pela tela de Vendas.";
        }
        $servico = 'App\\Services\\Sells\\CancelamentoDaVenda';
        if (class_exists($servico)) {
            $pendencias = app($servico)->pendencias($businessId, (int) $venda->id);
            if ($pendencias !== []) {
                return implode(' ', $pendencias);
            }
        }

        return null;
    }

    /**
     * POST /fiscal/acoes/dfe/{recebido}/{acao}
     *
     * Manifestação destinatário SEFAZ — 4 ações:
     *  - cienciar     → tpEvento 210210 (ciência da operação)
     *  - confirmar    → tpEvento 210200 (confirmação)
     *  - desconhecer  → tpEvento 210220 (desconhecimento — exige justificativa)
     *  - nao_realizada → tpEvento 210240 (operação não realizada — exige justificativa)
     *
     * Delega pra ManifestacaoService (Modules/NfeBrasil/Services/Manifestacao/).
     * Idempotente: re-chamar mesma ação retorna evento existente.
     */
    public function manifestarDfe(
        Request $request,
        ManifestacaoService $service,
        int $recebido,
        string $acao,
    ): RedirectResponse {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.dfe.manage')) {
            abort(403, 'Sem permissão fiscal.dfe.manage');
        }

        $businessId = (int) session('user.business_id');

        $acoesValidas = ['cienciar', 'confirmar', 'desconhecer', 'nao_realizada'];
        if (! in_array($acao, $acoesValidas, true)) {
            abort(404, 'Ação manifestação não reconhecida');
        }

        $justificativa = null;
        if (in_array($acao, ['desconhecer', 'nao_realizada'], true)) {
            $data = $request->validate([
                'justificativa' => ['required', 'string', 'min:15', 'max:255'],
            ]);
            $justificativa = $data['justificativa'];
        }

        // Carga escopada por tenant (ADR 0093) — FORA do try, pra que o 404 de DF-e
        // inexistente/alheia suba como 404 em vez de virar flash de "manifestação falhou".
        $dfe = NfeDfeRecebido::query()
            ->where('business_id', $businessId)
            ->where('id', $recebido)
            ->first();

        if (! $dfe) {
            abort(404, 'DF-e não encontrada neste business');
        }

        try {
            // ManifestacaoService API: cada método recebe o MODELO `NfeDfeRecebido` e retorna
            // o evento aplicado — mesma forma do consumidor de `Modules/NfeBrasil`
            // (`ManifestacaoController::bulkConfirmar`). Passar `(business_id, id)` aqui rendia
            // `TypeError` engolido pelo catch abaixo: a tela reportava erro e nada manifestava.
            $evento = match ($acao) {
                'cienciar'      => $service->cienciar($dfe),
                'confirmar'     => $service->confirmar($dfe),
                'desconhecer'   => $service->desconhecer($dfe, $justificativa),
                'nao_realizada' => $service->naoRealizada($dfe, $justificativa),
            };

            // A SEFAZ recusar não é exceção: sem olhar o evento, a tela dizia "registrada" (UC-FDFE-25).
            if ($recusa = $evento->recusaDaSefaz()) {
                return back()->with('error', $recusa);
            }

            Log::info('Fiscal.acoes.manifestarDfe ok', [
                'business_id'      => $businessId,
                'dfe_recebido_id'  => $recebido,
                'acao'             => $acao,
            ]);

            $labels = [
                'cienciar'      => 'Ciência registrada',
                'confirmar'     => 'Operação confirmada',
                'desconhecer'   => 'Desconhecimento registrado',
                'nao_realizada' => 'Operação não realizada registrada',
            ];

            return back()->with('success', $labels[$acao]);
        } catch (\Throwable $e) {
            Log::error('Fiscal.acoes.manifestarDfe falhou', [
                'business_id'     => $businessId,
                'dfe_recebido_id' => $recebido,
                'acao'            => $acao,
                'error'           => $e->getMessage(),
            ]);

            report($e);

            return back()->with('error', self::falhaGenerica('registrar a manifestação'));
        }
    }

    /**
     * POST /fiscal/acoes/dfe/lote
     *
     * Manifestação em lote — a MESMA ação para as N DF-e selecionadas.
     *
     * ── Por que UMA requisição HTTP, e não N do navegador ────────────────────────────────
     * O protótipo (`prototipo-ui/cowork/Wagner/fiscal-subpages.jsx`, `data-contract="lote-dfe"`) diz
     * *"uma requisição por nota"*, e é assim que roda: uma chamada ao motor **por nota**, em
     * laço sequencial — nunca paralelo, porque cada evento precisa do seu `nSeqEvento` isolado
     * (paralelo gera duplicidade, cStat 573). O que NÃO se multiplica é a requisição do
     * navegador: a rota por linha tem `throttle:30,1`, então um lote de 50 notas disparado
     * como 50 POSTs morreria no 31º — deixando 30 manifestadas e 20 não, sem ninguém saber
     * quais. Um POST de lote gasta **um** hit e cabe inteiro no orçamento.
     *
     * ── Falha parcial é NOMEADA ──────────────────────────────────────────────────────────
     * Manifestação vai ao ambiente nacional da SEFAZ e é definitiva por nota. Um lote que
     * responde só "3 de 10 falharam" é inútil: a contadora não sabe quais 3 refazer. Cada nota
     * volta com chave, emitente e o motivo — e as que o orçamento de tempo não alcançou voltam
     * como **não tentadas**, que é diferente de falhadas.
     *
     * ── Orçamento de tempo ───────────────────────────────────────────────────────────────
     * Cada ida à SEFAZ leva segundos. Sem teto, um lote grande estoura o `max_execution_time`
     * do shared hosting e o relatório morre junto com o request — as notas já manifestadas
     * ficam manifestadas e ninguém fica sabendo. É exatamente o lote silencioso que esta tela
     * não pode ter. Com o teto, o request sempre volta com o relatório completo.
     *
     * `nao_realizada` NÃO entra no lote: o protótipo oferece três ações em massa (ciência,
     * confirmação, desconhecimento) e mantém a quarta só na linha, onde a decisão é individual.
     */
    public function manifestarDfeLote(
        Request $request,
        ManifestacaoService $service,
    ): RedirectResponse {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.dfe.manage')) {
            abort(403, 'Sem permissão fiscal.dfe.manage');
        }

        $data = $request->validate([
            'ids'           => ['required', 'array', 'min:1', 'max:' . self::LOTE_MAX_NOTAS],
            'ids.*'         => ['integer', 'min:1'],
            'acao'          => ['required', 'string', 'in:cienciar,confirmar,desconhecer'],
            'justificativa' => [
                $request->input('acao') === 'desconhecer' ? 'required' : 'nullable',
                'string', 'min:15', 'max:255',
            ],
        ]);

        $businessId = (int) session('user.business_id');
        $acao = (string) $data['acao'];
        $justificativa = $data['justificativa'] ?? null;
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        $aplicadas = [];
        $falhas = [];
        $naoTentadas = [];

        $inicio = microtime(true);

        foreach ($ids as $id) {
            if ((microtime(true) - $inicio) > self::LOTE_ORCAMENTO_SEGUNDOS) {
                $naoTentadas[] = ['id' => $id];

                continue;
            }

            // Escopo por tenant DENTRO do laço (ADR 0093): id de outro business não vira
            // exceção que aborta o lote — vira uma linha nomeada no relatório, como as demais.
            $dfe = NfeDfeRecebido::query()
                ->where('business_id', $businessId)
                ->where('id', $id)
                ->first();

            if (! $dfe) {
                $falhas[] = ['id' => $id, 'chave' => null, 'emitente' => null, 'erro' => 'DF-e não encontrada neste business'];

                continue;
            }

            if (! in_array($dfe->status_manifestacao, [NfeDfeRecebido::STATUS_PENDENTE, NfeDfeRecebido::STATUS_CIENCIA], true)) {
                $falhas[] = $this->linhaLote($dfe, 'Já manifestada (' . $dfe->status_manifestacao . ')');

                continue;
            }

            try {
                $evento = match ($acao) {
                    'cienciar'    => $service->cienciar($dfe),
                    'confirmar'   => $service->confirmar($dfe),
                    'desconhecer' => $service->desconhecer($dfe, (string) $justificativa),
                };

                if ($recusa = $evento->recusaDaSefaz()) {
                    $falhas[] = $this->linhaLote($dfe, $recusa);

                    continue;
                }

                $aplicadas[] = $this->linhaLote($dfe, null);
            } catch (\Throwable $e) {
                report($e);
                $falhas[] = $this->linhaLote($dfe, 'Não foi possível manifestar esta nota. O erro foi registrado.');
            }
        }

        Log::info('Fiscal.acoes.manifestarDfeLote', [
            'business_id'  => $businessId,
            'acao'         => $acao,
            'pedidas'      => count($ids),
            'aplicadas'    => count($aplicadas),
            'falhas'       => count($falhas),
            'nao_tentadas' => count($naoTentadas),
        ]);

        return back()->with('fiscal.dfe.lote', [
            'acao'        => $acao,
            'pedidas'     => count($ids),
            'aplicadas'   => $aplicadas,
            'falhas'      => $falhas,
            'naoTentadas' => $naoTentadas,
        ]);
    }

    /** Linha do relatório do lote — identifica a nota pra contadora saber qual refazer. */
    /**
     * Mensagem que o usuário lê quando a ação estoura exceção.
     *
     * Nunca o `$e->getMessage()`: os serviços lançam `RuntimeException` tanto para regra de
     * negócio quanto vinda de lib/banco (`QueryException` é `RuntimeException`), e o texto
     * técnico — SQL, caminho de arquivo, resposta crua da SEFAZ — ia parar na tela. O detalhe
     * fica no log (`Log::error` + `report($e)`). Auditoria Fiscal 2026-11-05, lote 1.4.
     */
    public static function falhaGenerica(string $acao): string
    {
        return "Não foi possível {$acao}. O erro foi registrado; tente de novo ou fale com o suporte.";
    }

    private function linhaLote(NfeDfeRecebido $dfe, ?string $erro): array
    {
        return [
            'id'       => (int) $dfe->id,
            'chave'    => (string) $dfe->chave_44,
            'emitente' => (string) ($dfe->nome_emitente ?? ''),
            'erro'     => $erro,
        ];
    }

    /**
     * POST /fiscal/acoes/nfe/{emissao}/cce
     *
     * Aplica Carta de Correção Eletrônica (CCe — tpEvento 110110).
     *
     * Regras CONFAZ Ajuste SINIEF 07/2005 Art. 14:
     *  - Texto correção: 15-1000 caracteres
     *  - Janela: 720h (30d) após autorização
     *  - Sequência: 1-20 por NFe
     *  - NFe deve estar 'autorizada'
     */
    public function cartaCorrecao(
        Request $request,
        NfeCartaCorrecaoService $service,
        int $emissao,
    ): RedirectResponse {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes')) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }

        // `n_seq_evento` ainda é aceito (tela antiga em cache), mas não decide nada: o número da
        // carta vem do servidor (NfeCartaCorrecaoService::proximaSequencia). Ver auditoria A1.
        $data = $request->validate([
            'texto_correcao' => ['required', 'string', 'min:15', 'max:1000'],
            'ciente'         => ['nullable', 'boolean'],
            'n_seq_evento'   => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $businessId = (int) session('user.business_id');

        $nfeEmissao = NfeEmissao::query()
            ->where('id', $emissao)
            ->where('business_id', $businessId)
            ->firstOrFail();

        if ($nfeEmissao->status !== 'autorizada') {
            return back()->with('error', "A carta de correção só vale para nota autorizada. Esta nota está como {$nfeEmissao->status}.");
        }

        if (empty($data['ciente']) && FuncoesDoFiscal::ligada($businessId, 'carta')
            && ($aviso = AvisosDaCarta::mensagem($data['texto_correcao'])) !== null) {
            return back()->withErrors(['ciente' => $aviso]);
        }

        $sequencia = $service->proximaSequencia($businessId, (int) $nfeEmissao->id);
        if ($sequencia > NfeCartaCorrecaoService::MAX_SEQUENCIA) {
            return back()->with('error', 'Esta nota já tem '.NfeCartaCorrecaoService::MAX_SEQUENCIA.' cartas de correção, o limite da SEFAZ. Para corrigir de novo, fale com o seu contador.');
        }
        $data['n_seq_evento'] = $sequencia;

        try {
            $evento = $service->aplicar(
                $businessId,
                $nfeEmissao->id,
                $data['texto_correcao'],
                $sequencia,
            );

            Log::info('Fiscal.acoes.cartaCorrecao ok', [
                'business_id'    => $businessId,
                'nfe_emissao_id' => $nfeEmissao->id,
                'n_seq_evento'   => $data['n_seq_evento'],
                'evento_id'      => $evento->id,
                'cstat_evento'   => $evento->cstat_evento,
            ]);

            return back()->with('success', "Carta de correção nº {$sequencia} da NF-e {$nfeEmissao->numero} registrada na SEFAZ.");
        } catch (\Throwable $e) {
            Log::error('Fiscal.acoes.cartaCorrecao falhou', [
                'business_id'    => $businessId,
                'nfe_emissao_id' => $nfeEmissao->id,
                'n_seq_evento'   => $data['n_seq_evento'],
                'error'          => $e->getMessage(),
            ]);

            report($e);

            return back()->with('error', self::falhaGenerica('aplicar a carta de correção'));
        }
    }

    /**
     * POST /fiscal/acoes/nfe/inutilizar
     *
     * Inutiliza faixa numérica de NFe (SEFAZ cstat=102) — fecha "buracos"
     * fiscais por números pegos no banco mas sem autorização SEFAZ.
     *
     * Delega NfeInutilizacaoService::inutilizar (Service já existente US-SELL-030).
     */
    public function inutilizar(
        Request $request,
        NfeInutilizacaoService $service,
    ): RedirectResponse {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes')) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }

        $data = $request->validate([
            'modelo'        => ['required', 'string', 'in:55,65'],
            'serie'         => ['required', 'string', 'max:3'],
            'numero_de'     => ['required', 'integer', 'min:1'],
            'numero_ate'    => ['required', 'integer', 'min:1', 'gte:numero_de'],
            'justificativa' => ['required', 'string', 'min:15', 'max:255'],
        ]);

        $businessId = (int) session('user.business_id');

        try {
            $inut = $service->inutilizar(
                $businessId,
                $data['modelo'],
                $data['serie'],
                (int) $data['numero_de'],
                (int) $data['numero_ate'],
                $data['justificativa'],
            );

            Log::info('Fiscal.acoes.inutilizar ok', [
                'business_id'     => $businessId,
                'modelo'          => $data['modelo'],
                'serie'           => $data['serie'],
                'faixa'           => "[{$data['numero_de']}..{$data['numero_ate']}]",
                'inutilizacao_id' => $inut->id,
                'cstat'           => $inut->cstat,
                'status'          => $inut->status,
            ]);

            $msg = $inut->status === 'autorizado'
                ? "Faixa [{$data['numero_de']}..{$data['numero_ate']}] inutilizada · cstat {$inut->cstat}"
                : "Inutilização rejeitada · cstat {$inut->cstat}";

            return back()->with($inut->status === 'autorizado' ? 'success' : 'error', $msg);
        } catch (\Throwable $e) {
            Log::error('Fiscal.acoes.inutilizar falhou', [
                'business_id' => $businessId,
                'modelo'      => $data['modelo'],
                'serie'       => $data['serie'],
                'faixa'       => "[{$data['numero_de']}..{$data['numero_ate']}]",
                'error'       => $e->getMessage(),
            ]);

            report($e);

            return back()->with('error', self::falhaGenerica('inutilizar a faixa'));
        }
    }

    /**
     * POST /fiscal/acoes/nfe/{emissao}/retransmitir
     *
     * Retransmite NFe rejeitada/denegada/erro_envio (Wave 6 / PR #6).
     * Delega `NfeService::retransmitir` (UPDATE preservation contract CONFAZ
     * Art. 14 — não deleta antiga, marca `inutilizada` + null transaction_id
     * pra liberar UNIQUE constraint, depois reemite com novo número via
     * `emitirParaTransaction`).
     *
     * Status retransmissíveis: rejeitada / denegada / erro_envio.
     * NÃO retransmite: autorizada (idempotente — usar CC-e) / cancelada
     * (número usado oficialmente — exige FSM emitir_nova_apos_cancelamento).
     */
    public function retransmitir(
        Request $request,
        NfeService $nfeService,
        int $emissao,
    ): RedirectResponse {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes')) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }

        $businessId = (int) session('user.business_id');

        // Cross-tenant guard explícito (defesa em profundidade — Service também valida)
        $nfeEmissao = NfeEmissao::query()
            ->where('id', $emissao)
            ->where('business_id', $businessId)
            ->firstOrFail();

        $statusValidos = ['rejeitada', 'denegada', 'erro_envio'];
        if (! in_array($nfeEmissao->status, $statusValidos, true)) {
            return back()->with(
                'error',
                "Retransmissão só aplica em NFe rejeitada/denegada/erro_envio. Status atual: {$nfeEmissao->status}"
            );
        }

        try {
            $nova = $nfeService->retransmitir($businessId, $nfeEmissao->id);

            Log::info('Fiscal.acoes.retransmitir ok', [
                'business_id'     => $businessId,
                'emissao_antiga'  => $emissao,
                'numero_antigo'   => $nfeEmissao->numero,
                'emissao_nova_id' => $nova->id,
                'numero_novo'     => $nova->numero,
                'status_novo'     => $nova->status,
                'cstat_novo'      => $nova->cstat,
            ]);

            $msg = $nova->status === 'autorizada'
                ? "NFe retransmitida · novo nº {$nova->numero} · cstat {$nova->cstat}"
                : "Retransmissão enviada · status {$nova->status} · cstat {$nova->cstat} · {$nova->motivo}";

            return back()->with($nova->status === 'autorizada' ? 'success' : 'error', $msg);
        } catch (\Throwable $e) {
            Log::error('Fiscal.acoes.retransmitir falhou', [
                'business_id'    => $businessId,
                'nfe_emissao_id' => $nfeEmissao->id,
                'error'          => $e->getMessage(),
            ]);

            // O mesmo motivo e o mesmo botão que a gaveta da venda mostra ao Emitir (UC-FNFE-153). Sem venda, não há o que explicar.
            $venda = Transaction::where('business_id', $businessId)->find($nfeEmissao->transaction_id);
            $recusa = $venda === null ? null : RecusaDaNota::de($e, $venda);
            if ($recusa === null || $recusa['error'] === 'emissao_falhou') {
                report($e);
            }

            return $recusa === null
                ? back()->with('error', self::falhaGenerica('retransmitir a NF-e'))
                : back()->with('recusa_da_nota', ['message' => $recusa['message'], 'acao' => $recusa['acao'] ?? null]);
        }
    }

    /**
     * POST /fiscal/acoes/nfe/{emissao}/devolucao
     *
     * R-NFE-039 · emite a NF-e de devolução (finNFe 4, refNFe da origem) de uma nota autorizada.
     * A base e as alíquotas vêm do XML da nota de origem (R-NFE-026/027, DevolucaoService); aqui só
     * permissão, empresa da sessão e as quantidades por item (`itens[nItem] = quantidade`).
     */
    public function devolucao(Request $request, DevolucaoService $devolucao, int $emissao): RedirectResponse
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes')) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }

        $data = $request->validate([
            'itens'   => ['required', 'array', 'min:1'],
            'itens.*' => ['required', 'numeric', 'gt:0'],
        ]);

        $businessId = (int) session('user.business_id');

        $origem = NfeEmissao::query()
            ->where('id', $emissao)
            ->where('business_id', $businessId)
            ->firstOrFail();

        $quantidades = [];
        foreach ($data['itens'] as $nItem => $qtd) {
            $quantidades[(int) $nItem] = (float) $qtd;
        }

        try {
            $nova = $devolucao->emitirDevolucao($businessId, (int) $origem->id, $quantidades);

            Log::info('Fiscal.acoes.devolucao ok', [
                'business_id'      => $businessId,
                'nfe_origem_id'    => $origem->id,
                'nfe_devolucao_id' => $nova->id,
                'status'           => $nova->status,
            ]);

            return back()->with(
                $nova->status === 'autorizada' ? 'success' : 'error',
                $nova->status === 'autorizada'
                    ? "NF-e de devolução nº {$nova->numero} autorizada · cstat {$nova->cstat}"
                    : "NF-e de devolução enviada · status {$nova->status} · cstat {$nova->cstat} · {$nova->motivo}",
            );
        } catch (\Throwable $e) {
            Log::error('Fiscal.acoes.devolucao falhou', [
                'business_id'   => $businessId,
                'nfe_origem_id' => $origem->id,
                'error'         => $e->getMessage(),
            ]);

            report($e);

            return back()->with('error', self::falhaGenerica('emitir a NF-e de devolução'));
        }
    }

    /**
     * POST /fiscal/acoes/venda-devolucao/{sellReturn}/nfe
     *
     * Onda 1 do protótipo Devolução V3.2: a NF-e de devolução sai da devolução de venda registrada,
     * declarando só o saldo ainda não declarado. O vínculo linha → item e as recusas estão em
     * DevolucaoService::planoDaDevolucaoDeVenda; a recusa volta com a mensagem dela, porque é o
     * que diz ao usuário por que ir à tela do Fiscal.
     */
    public function devolucaoDaVenda(DevolucaoService $devolucao, int $sellReturn): RedirectResponse
    {
        $businessId = (int) session('user.business_id');

        if (! DevolucaoService::ligadaPara($businessId)) {
            abort(404);
        }
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes')) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }

        try {
            $plano = $devolucao->planoDaDevolucaoDeVenda($businessId, $sellReturn);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        try {
            $nova = $devolucao->emitirDevolucao($businessId, $plano['origem_id'], $plano['itens']);

            Log::info('Fiscal.acoes.devolucao_da_venda ok', [
                'business_id'      => $businessId,
                'sell_return_id'   => $sellReturn,
                'nfe_origem_id'    => $plano['origem_id'],
                'nfe_devolucao_id' => $nova->id,
                'status'           => $nova->status,
            ]);

            return back()->with(
                $nova->status === 'autorizada' ? 'success' : 'error',
                $nova->status === 'autorizada'
                    ? "NF-e de devolução nº {$nova->numero} autorizada · cstat {$nova->cstat}"
                    : "NF-e de devolução enviada · status {$nova->status} · cstat {$nova->cstat} · {$nova->motivo}",
            );
        } catch (\Throwable $e) {
            Log::error('Fiscal.acoes.devolucao_da_venda falhou', [
                'business_id'    => $businessId,
                'sell_return_id' => $sellReturn,
                'error'          => $e->getMessage(),
            ]);

            report($e);

            return back()->with('error', self::falhaGenerica('emitir a NF-e de devolução'));
        }
    }
}
