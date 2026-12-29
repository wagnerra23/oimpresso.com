<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Scopes\ScopeByBusiness;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\RegrasDoDono;
use Modules\Jana\Entities\AcaoAprovacao;

/**
 * Executa a tarefa que o DONO aprovou (ADR 0496 item 4). O envio ao cliente segue a ADR 0497
 * (aceita em 2026-12-12) e a ADR 0498 (regra de envio do dono).
 *
 * Só executa quando, ao mesmo tempo:
 * 1. a tarefa é da empresa pedida (outra empresa = não encontrada);
 * 2. grupo `tratado`, nunca `controle` (o controle mede o ganho real: não recebe a ação);
 * 3. status `aprovada` e recibo em `jana_acao_aprovacoes` (mesma empresa, mesma ação, mesma
 *    tarefa): o recibo que o DecisaoDoDono grava, ou o que o degrau "faz e me avisa" grava
 *    (`aprovador = degrau:<id>`, ou `regra:<id>` da regra de envio antiga, ADR 0498), só
 *    enquanto o degrau continuar em "faz e me avisa" e `envio_por_regra` ligado;
 * 4. ainda não executada (`executada_em` vazio): nunca roda duas vezes;
 * 5. fora da janela de desfazer (`desfazer_ate` vencido ou vazio): na janela, o dono ainda pode
 *    voltar atrás e nada é feito nem gravado (a rodada seguinte executa);
 * 6. motor fora da pausa do dono (`Politica::emPausa`): em pausa nada é feito nem gravado, nem o que
 *    já foi aprovado; a primeira rodada depois da pausa executa, com todas as conferências.
 *
 * Ação que chega ao cliente final pede ainda: cliente sem regra "não cobrar" (ações de
 * cobrança); as duas chaves ligadas (ChaveDeEnvio); a ação na lista `envio_cliente_acoes`; o
 * texto exato aprovado (hash do `preparado`, com o texto editado pelo dono quando houver, no
 * recibo; ADR 0497 item 3: a aprovação vale só para o que foi mostrado); horário comercial; e
 * no máximo 1 mensagem do motor por cliente na janela (`envio_intervalo_horas`, padrão 48 h).
 * Com uma trava fechada a mensagem fica guardada em `preparado` e NADA sai.
 *
 * Mensagem a fornecedor, funcionário ou parceiro (`mensagem_a_pessoa`, onda B) pede o mesmo texto
 * exato aprovado (com a edição do dono), horário comercial e as chaves do TIPO de destinatário
 * (`ChaveDeEnvio::estadoParaPessoa`), separadas da do cliente; não tem lista nem limite de 48 h.
 *
 * Os recados que nascem das fontes (onda D: pedir prorrogação ao fornecedor no furo de caixa, avisar o
 * contador do certificado vencendo e da NF-e rejeitada) são da mesma família (`AcaoAPessoa`) e passam
 * pelas mesmas travas. O lembrete do título grande é mensagem ao cliente, com todas as travas da
 * cobrança (inclusive a lista `envio_cliente_acoes`).
 *
 * Ação interna (rascunho de compra; e, na onda D, as propostas de preço do orçamento e do produto e a
 * lista de ligação das vendas do mês, guardadas em `forja_motor_rascunhos`) roda depois da aprovação
 * mesmo com o envio desligado e nunca grava por cima de preço, quantidade, título ou estoque.
 * Sem executor (a aprovação é o fim): `responder_cliente`.
 *
 * `aprovar_pagamento` aprova o título no Financeiro (nunca paga) só com o recibo do DONO naquele
 * cartão, com o texto visto (hash) e a chave `janaSimAprovaPagamento` da empresa; recibo de degrau
 * ou regra fecha sem aprovar.
 *
 * `corrigir_nfe_rejeitada` com a chave `janaSimCorrigirNfe` e a causa resolvível vira "retransmitir"
 * (RetransmitirNfeAcao): só com o sim do dono naquele cartão, pela nota vista (hash); a SEFAZ fica
 * com um job na fila, depois do commit.
 */
final class ExecutorDeAcoes
{
    /** acao_tipo => classe. Fora daqui, nada se executa. */
    public const ACOES = [
        CobrarClienteAcao::ACAO    => CobrarClienteAcao::class,
        LembrarOrcamentoAcao::ACAO => LembrarOrcamentoAcao::class,
        ReativarClienteAcao::ACAO  => ReativarClienteAcao::class,
        AvisarAtrasoOsAcao::ACAO   => AvisarAtrasoOsAcao::class,
        RascunhoDeCompraAcao::ACAO => RascunhoDeCompraAcao::class,
        LembrarAntesVencimentoAcao::ACAO => LembrarAntesVencimentoAcao::class,
        MensagemAPessoaAcao::ACAO  => MensagemAPessoaAcao::class,
        // Onda D: as fontes que eram só revisão passam a deixar a ação pronta no cartão.
        LembrarTituloGrandeAcao::ACAO       => LembrarTituloGrandeAcao::class,
        PedirProrrogacaoAcao::ACAO          => PedirProrrogacaoAcao::class,
        AvisarContadorCertificadoAcao::ACAO => AvisarContadorCertificadoAcao::class,
        AvisarContadorNfeAcao::ACAO         => AvisarContadorNfeAcao::class,
        PropostaDePrecoOrcamentoAcao::ACAO  => PropostaDePrecoOrcamentoAcao::class,
        PropostaDePrecoProdutoAcao::ACAO    => PropostaDePrecoProdutoAcao::class,
        ListaDeLigacaoAcao::ACAO            => ListaDeLigacaoAcao::class,
        // Etapa 5 da tela única: o sim do dono aprova o título no Financeiro (nunca paga).
        AprovarPagamentoAcao::ACAO          => AprovarPagamentoAcao::class,
        // Etapa 7 da tela única: o sim do dono grava o orçamento pedido na conversa (rascunho, nada sai).
        OrcamentoPelaConversaAcao::ACAO     => OrcamentoPelaConversaAcao::class,
    ];

    /** Fecham a tarefa sem mandar nada, mas também sem erro. */
    public const PREPARADA_SEM_ENVIO = 'preparada_sem_envio';

    public const AGUARDA_APROVACAO = 'preparada_aguarda_aprovacao';

    /** A aprovação ainda pode ser desfeita: nada roda, nada é gravado. */
    public const NA_JANELA = 'na_janela_de_desfazer';

    /** O dono pausou o motor: nada roda, nada é gravado, e a tarefa continua aprovada. */
    public const EM_PAUSA = 'em_pausa';

    /** `execucao.entrega`: a mensagem foi aceita para envio, mas o WhatsApp ainda não disse que saiu. */
    public const NA_FILA = 'na_fila';

    public function __construct(private readonly ChaveDeEnvio $chave) {}

    /**
     * O que o canal devolveu sobre a mensagem aceita. Com o id, a tarefa espera o desfecho
     * ({@see \Modules\Forja\Listeners\AtualizarEnvioDaTarefa}); sem ele, vale o comportamento antigo.
     *
     * @param  array<string, mixed>  $r
     * @return array{mensagem_id?: int, entrega?: string}
     */
    public static function naFila(array $r): array
    {
        $id = (int) ($r['mensagem_id'] ?? 0);

        return $id > 0 ? ['mensagem_id' => $id, 'entrega' => self::NA_FILA] : [];
    }

    /** @return list<string> */
    public static function tipos(): array
    {
        return array_keys(self::ACOES);
    }

    public function acao(string $acaoTipo): ?AcaoExecutavel
    {
        $classe = self::ACOES[$acaoTipo] ?? null;

        return $classe !== null ? app($classe) : null;
    }

    /**
     * A ação manda uma mensagem que o dono vê e aprova pelo texto: ao cliente final (ADR 0497) ou a
     * fornecedor, funcionário ou parceiro (onda B). É o que põe o texto exato no cartão.
     */
    public static function mandaMensagem(?AcaoExecutavel $acao): bool
    {
        return $acao !== null && ($acao->chegaAoCliente() || $acao instanceof AcaoAPessoa);
    }

    /**
     * @return array<string, mixed> o `execucao` gravado (ou o motivo de não ter rodado)
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException tarefa de outra empresa
     * @throws \DomainException controle, não aprovada ou sem recibo do dono
     */
    public function executar(int $businessId, Tarefa $t, int $userId): array
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios para executar.');
        }

        $acao = $this->acao((string) $t->acao_tipo);

        return DB::transaction(function () use ($businessId, $t, $userId, $acao): array {
            /** @var Tarefa $tarefa */
            $tarefa = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereKey($t->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($tarefa->grupo === Tarefa::GRUPO_CONTROLE || $tarefa->status === Tarefa::CONTROLE) {
                throw new \DomainException('Tarefa do grupo de controle nunca é executada: ela mede o ganho real do motor.');
            }
            if ($tarefa->status !== Tarefa::APROVADA || $tarefa->grupo !== Tarefa::GRUPO_TRATADO) {
                throw new \DomainException('Só tarefa aprovada pelo dono é executada.');
            }
            $recibo = $this->recibo($businessId, $tarefa);
            if ($recibo === null) {
                throw new \DomainException('Sem recibo de aprovação do dono para esta tarefa: nada é executado.');
            }
            if ($tarefa->getAttribute('executada_em') !== null) {
                return ['status' => 'ja_executada'] + self::json($tarefa->getAttribute('execucao'));
            }
            $ate = $tarefa->desfazer_ate;
            if ($ate !== null && $ate->isFuture()) {
                return ['status' => self::NA_JANELA, 'motivo' => 'O dono ainda pode desfazer esta aprovação: roda depois de '.$ate->copy()->setTimezone('America/Sao_Paulo')->format('H:i').'.'];
            }
            if (Politica::emPausa($businessId)) {
                return ['status' => self::EM_PAUSA, 'motivo' => 'O motor está em pausa nesta empresa: segue quando o dono tirar a pausa.'];
            }
            if ($acao === null) {
                return ['status' => 'sem_executor', 'motivo' => 'Ação interna: a aprovação do dono é o fim.'];
            }

            $preparado = $acao->preparar($businessId, $tarefa);
            if (($preparado['status'] ?? null) !== 'pronto') {
                return $this->fechar($businessId, $tarefa, $preparado, ['status' => (string) ($preparado['status'] ?? 'dispensada'), 'motivo' => $preparado['motivo'] ?? null], $userId);
            }
            $degrau = $this->degrauDoRecibo($businessId, $recibo, (string) $tarefa->acao_tipo);
            if ($degrau === false) {
                return $this->fechar($businessId, $tarefa, $preparado, ['status' => 'parada_regra_desligada', 'motivo' => 'O "faz e me avisa" deste tipo foi desligado antes de rodar: nada saiu.'], $userId);
            }

            if ($acao instanceof AprovarPagamentoAcao) {
                // Pagamento só com o sim do dono NAQUELE cartão: degrau ou regra nunca aprova.
                if ($degrau !== null) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => AprovarPagamentoAcao::NAO_APROVADO, 'motivo' => 'Aprovar pagamento só com o seu sim no cartão: o "faz e me avisa" não aprova.'], $userId);
                }
                $visto = (string) ($recibo['contexto']['preparado_hash'] ?? '');
                if ($visto === '' || ! hash_equals($visto, (string) $preparado['hash'])) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::AGUARDA_APROVACAO, 'motivo' => 'O título mudou desde a aprovação (valor ou vencimento): nada foi aprovado.'], $userId);
                }
                $aprovador = (string) ($recibo['contexto']['aprovador'] ?? '');
                $preparado['aprovado_por'] = str_starts_with($aprovador, 'dono:') ? (int) substr($aprovador, 5) : $userId;
            }

            if ($acao instanceof AvisarContadorNfeAcao && ($preparado['canal'] ?? null) === RetransmitirNfeAcao::CANAL) {
                // Etapa 5: com a chave `janaSimCorrigirNfe`, o cartão da nota é "retransmitir" (nada vai ao
                // contador). Só com o sim do dono NAQUELE cartão, para a nota que ele viu (hash).
                if ($degrau !== null) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => RetransmitirNfeAcao::NAO_RETRANSMITIDA, 'motivo' => 'Retransmitir nota só com o seu sim no cartão: o "faz e me avisa" não retransmite.'], $userId);
                }
                $erro = $this->comOTextoAprovado($preparado, $recibo);
                if ($erro !== null || ! hash_equals((string) ($recibo['contexto']['preparado_hash'] ?? ''), (string) $preparado['hash'])) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::AGUARDA_APROVACAO, 'motivo' => 'A nota mudou desde a aprovação: nada foi retransmitido.'], $userId);
                }
                $acao = app(RetransmitirNfeAcao::class);
            }

            if ($acao->chegaAoCliente()) {
                $clienteId = (int) ($preparado['destinatario']['cliente_id'] ?? 0);
                if (in_array((string) $tarefa->acao_tipo, RegrasDoDono::ACOES_DE_COBRANCA, true) && RegrasDoDono::naoCobrar($businessId, $clienteId)) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => 'dispensada', 'motivo' => RegrasDoDono::MOTIVO_NAO_COBRAR], $userId);
                }
                // O texto que o dono aprovou: o editado por ele, se editou, sempre conferido de novo
                // contra os valores de hoje no banco.
                $erro = $this->comOTextoAprovado($preparado, $recibo);
                if ($erro !== null) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::AGUARDA_APROVACAO, 'motivo' => 'A mensagem mudou desde a aprovação: '.$erro], $userId);
                }
                $estado = $this->chave->estado($businessId);
                if (! $estado['ligado']) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::PREPARADA_SEM_ENVIO, 'motivo' => $estado['motivo']], $userId);
                }
                // A chave por empresa (etapa 5 da tela única) só vale com o sim do dono no cartão:
                // recibo de degrau ou de regra ("faz e me avisa") lê só a lista fixa.
                $naLista = $degrau === null
                    ? $this->chave->acaoNaListaDaEmpresa((string) $tarefa->acao_tipo, $businessId)
                    : $this->chave->acaoNaLista((string) $tarefa->acao_tipo);
                if (! $naLista) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::PREPARADA_SEM_ENVIO, 'motivo' => AcaoAoCliente::FORA_DA_LISTA], $userId);
                }
                if (! hash_equals((string) ($recibo['contexto']['preparado_hash'] ?? ''), (string) $preparado['hash'])) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::AGUARDA_APROVACAO, 'motivo' => 'A mensagem de hoje não é a que foi aprovada (um título foi pago ou mudou): nada saiu (ADR 0497 item 3).'], $userId);
                }
                if (! self::horarioComercial()) {
                    // Não fecha: tenta de novo na próxima rodada dentro do horário.
                    $this->gravar($businessId, $tarefa, $preparado, ['status' => 'aguardando_horario', 'motivo' => 'Fora do horário comercial.'], null);

                    return ['status' => 'aguardando_horario', 'motivo' => 'Fora do horário comercial.'];
                }
                if ($this->recebeuHaPouco($businessId, (int) $tarefa->id, $clienteId)) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => 'bloqueada_limite', 'motivo' => sprintf('O cliente já recebeu mensagem do motor nas últimas %d h.', self::intervaloHoras())], $userId);
                }
            } elseif ($acao instanceof AcaoAPessoa) {
                // Fornecedor, funcionário ou parceiro: o texto aprovado, a chave do tipo e o horário.
                $erro = $this->comOTextoAprovado($preparado, $recibo);
                if ($erro !== null) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::AGUARDA_APROVACAO, 'motivo' => 'A mensagem mudou desde a aprovação: '.$erro], $userId);
                }
                $estado = $this->chave->estadoParaPessoa($businessId, (string) ($preparado['destinatario']['tipo'] ?? ''));
                if (! $estado['ligado']) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::PREPARADA_SEM_ENVIO, 'motivo' => $estado['motivo']], $userId);
                }
                if (! hash_equals((string) ($recibo['contexto']['preparado_hash'] ?? ''), (string) $preparado['hash'])) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::AGUARDA_APROVACAO, 'motivo' => 'A mensagem de hoje não é a que foi aprovada (a pessoa ou o texto mudou): nada saiu.'], $userId);
                }
                if (! self::horarioComercial()) {
                    $this->gravar($businessId, $tarefa, $preparado, ['status' => 'aguardando_horario', 'motivo' => 'Fora do horário comercial.'], null);

                    return ['status' => 'aguardando_horario', 'motivo' => 'Fora do horário comercial.'];
                }
            }

            if ($acao instanceof RascunhoDeCompraAcao) {
                // Etapa 5: o rascunho de pedido por fornecedor só com o sim do dono NAQUELE cartão; o "faz e me avisa" segue na requisição.
                $preparado['sim_do_dono'] = $degrau === null;
            }
            if ($acao instanceof RascunhoDoGerente || $acao instanceof OrcamentoPelaConversaAcao) {
                // O rascunho que o cartão mostrou na aprovação: se os números mudaram, guarda o de hoje e diz.
                // Orçamento pela conversa: com o hash diferente, a ação NÃO grava (só o valor que o dono viu).
                $preparado['aprovado_hash'] = isset($recibo['contexto']['preparado_hash']) ? (string) $recibo['contexto']['preparado_hash'] : null;
            }
            $resultado = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $acao->executar($businessId, $tarefa, $preparado));

            return $this->fechar($businessId, $tarefa, $preparado, $resultado, $userId);
        });
    }

    /**
     * Põe no `preparado` o texto que o dono aprovou (o editado por ele, se editou), conferido de novo
     * contra o `preparado` de agora. Devolve o problema, ou null quando está certo.
     *
     * @param  array<string, mixed>  $preparado
     * @param  array{id: int, contexto: array<string, mixed>}  $recibo
     */
    private function comOTextoAprovado(array &$preparado, array $recibo): ?string
    {
        $editada = isset($recibo['contexto']['mensagem_aprovada']) ? (string) $recibo['contexto']['mensagem_aprovada'] : null;
        if ($editada === null) {
            return null;
        }
        $erro = MensagemDoDono::conferir($preparado, $editada);
        if ($erro !== null) {
            return $erro;
        }
        $preparado = MensagemDoDono::aplicar($preparado, $editada);

        return null;
    }

    /** @return array{id: int, contexto: array<string, mixed>}|null */
    private function recibo(int $businessId, Tarefa $tarefa): ?array
    {
        $id = $tarefa->aprovacao_id;
        if ($id === null || ! Schema::hasTable('jana_acao_aprovacoes')) {
            return null;
        }
        // SUPERADMIN: o motor roda sem sessão (comando, fila, link do celular); a empresa vem por
        // parâmetro e o filtro abaixo é obrigatório (ADR 0093).
        $r = AcaoAprovacao::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('id', (int) $id)
            ->where('acao_key', 'forja_motor.'.$tarefa->acao_tipo)
            ->whereIn('status', ['aprovada', 'executada'])
            ->first(['id', 'contexto']);
        if ($r === null) {
            return null;
        }
        $contexto = self::json($r->contexto);
        if ((int) ($contexto['tarefa_id'] ?? 0) !== (int) $tarefa->id) {
            return null; // recibo de outra tarefa
        }

        return ['id' => (int) $r->id, 'contexto' => $contexto];
    }

    /**
     * Recibo gravado pelo próprio motor, no degrau "faz e me avisa" do dono: `degrau:<id>` (onda B)
     * ou `regra:<id>` (regra de envio antiga, ADR 0498, migrada para o degrau com `regra_envio_id`).
     * O degrau precisa continuar em "faz e me avisa", da mesma empresa e da mesma ação, com a
     * chave de emergência `envio_por_regra` ligada.
     *
     * @param  array{id: int, contexto: array<string, mixed>}  $recibo
     * @return int|false|null id do degrau; false = desligado; null = aprovação do dono
     */
    private function degrauDoRecibo(int $businessId, array $recibo, string $acaoTipo): int|false|null
    {
        $aprovador = (string) ($recibo['contexto']['aprovador'] ?? '');
        if (str_starts_with($aprovador, 'degrau:')) {
            $coluna = 'id';
            $id = (int) substr($aprovador, 7);
        } elseif (str_starts_with($aprovador, 'regra:')) {
            $coluna = 'regra_envio_id';
            $id = (int) substr($aprovador, 6);
        } else {
            return null;
        }
        if ($id <= 0 || config('projectmgmt.motor.envio_por_regra', false) !== true || ! Schema::hasTable('forja_motor_degraus')) {
            return false;
        }
        $degrau = DB::table('forja_motor_degraus')
            ->where('business_id', $businessId)
            ->where($coluna, $id)
            ->where('acao', $acaoTipo)
            ->where('degrau', Degrau::AVISA)
            ->value('id');

        return $degrau !== null ? (int) $degrau : false;
    }

    /** Outra tarefa da mesma empresa já mandou mensagem a este cliente dentro da janela. */
    public function recebeuHaPouco(int $businessId, int $tarefaId, int $clienteId): bool
    {
        if ($clienteId <= 0) {
            return false;
        }
        $desde = Carbon::now()->subHours(self::intervaloHoras());
        $recentes = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('id', '!=', $tarefaId)
            ->whereNotNull('executada_em')
            ->where('executada_em', '>=', $desde)
            ->get(['id', 'preparado', 'execucao']);

        foreach ($recentes as $r) {
            $exec = self::json($r->getAttribute('execucao'));
            $prep = self::json($r->getAttribute('preparado'));
            if (($exec['status'] ?? null) === 'enviada' && (int) ($prep['destinatario']['cliente_id'] ?? 0) === $clienteId) {
                return true;
            }
        }

        return false;
    }

    public static function intervaloHoras(): int
    {
        return max(24, (int) config('projectmgmt.motor.envio_intervalo_horas', 48));
    }

    /** Horário comercial em Brasília: dias e horas de `projectmgmt.motor.envio_horario`. */
    public static function horarioComercial(?CarbonImmutable $agora = null): bool
    {
        $agora ??= CarbonImmutable::now('America/Sao_Paulo');
        $agora = $agora->setTimezone('America/Sao_Paulo');
        $cfg = (array) config('projectmgmt.motor.envio_horario', []);
        $dias = (array) ($cfg['dias'] ?? [1, 2, 3, 4, 5]);
        $de = (string) ($cfg['de'] ?? '08:00');
        $ate = (string) ($cfg['ate'] ?? '18:00');
        $hora = $agora->format('H:i');

        return in_array((int) $agora->dayOfWeekIso, array_map('intval', $dias), true) && $hora >= $de && $hora < $ate;
    }

    /**
     * @param  array<string, mixed>  $preparado
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function fechar(int $businessId, Tarefa $tarefa, array $preparado, array $resultado, int $userId): array
    {
        return $this->gravar($businessId, $tarefa, $preparado, $resultado, $userId, true);
    }

    /**
     * Só escreve em `forja_motor_tarefas`, da própria empresa. Pelo query builder e em JSON, para
     * não depender dos casts do model.
     *
     * @param  array<string, mixed>  $preparado
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function gravar(int $businessId, Tarefa $tarefa, array $preparado, array $resultado, ?int $userId, bool $fecha = false): array
    {
        $agora = Carbon::now();
        $execucao = array_filter([
            'status'      => (string) ($resultado['status'] ?? 'nao_enviada'),
            'motivo'      => isset($resultado['motivo']) ? mb_substr((string) $resultado['motivo'], 0, 300) : null,
            'canal'       => $resultado['canal'] ?? ($preparado['canal'] ?? null),
            'requisicoes' => $resultado['requisicoes'] ?? null,
            'pedidos'     => $resultado['pedidos'] ?? null,
            'recados'     => $resultado['recados'] ?? null,
            'rascunho_id' => $resultado['rascunho_id'] ?? null,
            'mensagem_id' => $resultado['mensagem_id'] ?? null,
            'entrega'     => $resultado['entrega'] ?? null,
            'por'         => $userId,
            'em'          => $agora->toIso8601String(),
        ], fn ($v) => $v !== null);

        $dados = [
            'preparado'  => json_encode($preparado, JSON_UNESCAPED_UNICODE),
            'execucao'   => json_encode($execucao, JSON_UNESCAPED_UNICODE),
            'updated_at' => $agora,
        ];
        if ($fecha) {
            $dados['executada_em'] = $agora;
        }
        Tarefa::query()->where('business_id', $businessId)->whereKey($tarefa->getKey())->whereNull('executada_em')->update($dados);

        return $execucao;
    }

    /** @param  mixed  $v */
    public static function json($v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if (is_string($v) && $v !== '') {
            $d = json_decode($v, true);

            return is_array($d) ? $d : [];
        }

        return [];
    }
}
