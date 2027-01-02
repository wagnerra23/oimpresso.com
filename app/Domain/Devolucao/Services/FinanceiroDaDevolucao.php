<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Events\TransactionPaymentAdded;
use App\Events\TransactionPaymentDeleted;
use App\Exceptions\SellReturnExceedsSold;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\ValePresente;
use App\Services\Sells\TurnoDoCaixa;
use App\Services\Sells\ValeTrocaException;
use App\Services\Sells\ValeTrocaService;
use App\Transaction;
use App\TransactionPayment;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que fazer com o valor de cada ocorrência de devolução de venda (Devolução V3.2, onda 3).
 *
 * A pessoa escolhe na tela, por ocorrência:
 *
 *  | Opção    | Quando aparece / vale                         | O que grava                                              |
 *  |----------|-----------------------------------------------|----------------------------------------------------------|
 *  | abater   | há parcela em aberto na venda                 | título a pagar (forma "acerto") + PD-DV-x na devolução;  |
 *  |          |                                               | o Financeiro AGRUPA com a parcela da venda (2026-12-09)  |
 *  | credito  | cliente cadastrado                            | adiantamento CR-DV-x na devolução + crédito que vence    |
 *  | vale     | cliente cadastrado                            | adiantamento VT-DV-x (vale-troca, não vence)             |
 *  | parcela  | sempre                                        | título a pagar no Financeiro + PD-DV-x na devolução      |
 *  | estorno  | venda paga no cartão, até o valor do cartão   | pagamento "cartão" ES-DV-x com o código da autorização   |
 *  | cobrar   | venda sem nota fiscal                         | CN-DV-x na devolução: o retorno não mexe no financeiro   |
 *  | devolver | chave `devolver_na_hora`, venda toda paga, até| pagamento DN-DV-x na forma escolhida, que sai do turno   |
 *  |          | o que entrou em dinheiro, Pix ou cartão       | de caixa de quem recebeu a devolução                     |
 *
 * Por que um pagamento na devolução em quase todas: o Financeiro abate o que a devolução ainda
 * DEVE ao cliente (total − pagamentos). Registrando o valor da ocorrência como pago (pelo crédito,
 * pela parcela a pagar, pelo estorno ou pelo "cobrar normalmente"), ele deixa de ser abatido e o
 * extrato do cliente não mostra o mesmo valor duas vezes. Só "abater" deixa o valor devido.
 *
 * Tudo roda dentro de `emLote()` (DevolucaoVendaTituloService): o abatimento é calculado uma vez,
 * no fim, com o acumulado e o pagamento já gravados — sem baixa e estorno no mesmo segundo.
 *
 * "abater" mudou em 2026-12-09 (decisão do Luiz no PR #12132): a devolução não abate mais a parcela
 * da venda — mês fechado e caixa fechado não podem ver a parcela mudar, e a venda e o Financeiro
 * têm de mostrar o mesmo valor. A nota de entrada (NF-e de devolução ou o comprovante não fiscal DV)
 * gera a parcela A PAGAR ao cliente, e o Financeiro a agrupa com a parcela a receber
 * (AgrupamentoDeTitulos: +300,00 − 50,00 = +250,00). As ocorrências "abater" anteriores (baixa
 * automática, `financeiro_dados.modelo` ausente) continuam como foram gravadas.
 *
 * Decisão 4 (2026-12-10): o "abater" escolhido a partir de agora leva `agrupar_sozinho`, e o
 * recebimento já agrupa a parcela a pagar com a parcela a receber escolhida (decisão 8)
 * (`agruparSozinho`); a tela mostra a prévia antes. Com boleto registrado no banco, não agrupa: fica
 * `agrupamento_pendente` para o Financeiro. Escolha gravada antes (sem o campo) segue à mão.
 *
 * Ocorrência sem escolha (antes da onda 3, API do Connector, caminho antigo): nada aqui roda. Desde
 * 2026-12-10 (decisão do Luiz, "seguir caminho do Luiz") o Financeiro NÃO abate mais a parcela da
 * venda nesse caminho: o devido vira parcela a pagar ao cliente (DevolucaoSemEscolhaAPagar), como o
 * "abater" daqui. Venda quitada: a mesma parcela, que o Financeiro paga ou compensa. Devolução
 * gravada antes (ou que já abateu) segue abatendo como foi gravada — dado antigo não muda.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda leitura e escrita.
 */
final class FinanceiroDaDevolucao
{
    /** Prefixo do `transaction_no` do pagamento que cada opção grava na devolução da venda. */
    public const PREFIXOS = [
        DevolucaoOcorrencia::FIN_ABATER => 'CR-',
        DevolucaoOcorrencia::FIN_CREDITO => 'CR-',
        DevolucaoOcorrencia::FIN_VALE => 'VT-',
        DevolucaoOcorrencia::FIN_PARCELA => 'PD-',
        DevolucaoOcorrencia::FIN_ESTORNO => 'ES-',
        DevolucaoOcorrencia::FIN_COBRAR => 'CN-',
        DevolucaoOcorrencia::FIN_DEVOLVER => 'DN-',
    ];

    /** Saldo da cliente e vale ao portador: não são dinheiro que a loja recebeu nem que ela possa entregar. */
    private const SEM_DINHEIRO = ['advance', ValePresente::FORMA];

    /** Formas da parcela a pagar, na ordem da tela. */
    public const FORMAS_PARCELA = [
        'dinheiro' => 'Dinheiro no caixa',
        'pix' => 'PIX',
        'transferencia' => 'Transferência',
        'acerto' => 'Compensar no próximo acerto',
    ];

    private const EPS = 0.005;

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly CreditoDoCliente $creditos,
        private readonly ValeTrocaService $vales,
        private readonly RegrasDaLoja $regras,
    ) {
    }

    /**
     * Roda `$trabalho` com o abatimento do Financeiro adiado para o fim (um cálculo só). Sem o
     * módulo Financeiro, só roda.
     *
     * @template T
     *
     * @param  callable(): T  $trabalho
     * @return T
     */
    public static function emLote(callable $trabalho): mixed
    {
        if (class_exists(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class)) {
            return \Modules\Financeiro\Services\DevolucaoVendaTituloService::emLote($trabalho);
        }

        return $trabalho();
    }

    /**
     * A baixa (ou o estorno) que o Financeiro fizer no fim do lote atual vem desta ocorrência:
     * grava `devolucao_ocorrencia_id` e a observação legível ("DV-0012 · abatimento 10% Banner ·
     * atraso (Comercial)"). Fora de um lote, ou sem o módulo Financeiro, não faz nada.
     */
    public static function origemDaBaixa(int $ocorrenciaId, string $observacao): void
    {
        if (class_exists(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class)) {
            \Modules\Financeiro\Services\DevolucaoVendaTituloService::origem($ocorrenciaId, $observacao);
        }
    }

    // ── Situação da venda (tela) ─────────────────────────────────────────────────────────────

    /**
     * O que a tela de registro precisa para oferecer as opções: parcelas da venda, prazo ("caixa"),
     * cartão, nota, cliente e validade do crédito. Só leitura.
     *
     * @return array<string, mixed>
     */
    public function situacao(int $businessId, Transaction $venda): array
    {
        $prazo = $this->prazo($businessId, $venda);
        $parcelas = $this->parcelas($businessId, $venda);
        $aberto = round(array_sum(array_column($parcelas, 'aberto')), 2);
        $cartao = $this->cartaoEstornavel($businessId, (int) $venda->id);
        $semNota = $this->semNota($businessId, (int) $venda->id);
        $clienteAceita = $this->clienteAceitaCredito($businessId, (int) $venda->contact_id);
        $meses = $this->creditos->meses($businessId);

        $opcoes = [];
        if ($semNota) {
            $opcoes[] = $this->opcao(DevolucaoOcorrencia::FIN_COBRAR, 'As parcelas da venda seguem como estão; o retorno não mexe no financeiro.', null);
        }
        $semParcela = $aberto <= self::EPS ? 'Não há parcela em aberto.' : null;
        // 2026-12-09: a parcela da venda não muda, então o "caixa fechado" não bloqueia mais o abater.
        $opcoes[] = $this->opcao(DevolucaoOcorrencia::FIN_ABATER, 'A nota de entrada gera uma parcela a pagar ao cliente, e o Financeiro a agrupa com a parcela em aberto da venda. A parcela da venda não muda.', $semParcela);
        $semCliente = $clienteAceita ? null : 'Cadastre o cliente: o crédito fica no saldo dele, e o Cliente padrão é de todos.';
        $opcoes[] = $this->opcao(DevolucaoOcorrencia::FIN_CREDITO, "Validade de {$meses} meses, usado na próxima venda.", $semCliente);
        $opcoes[] = $this->opcao(DevolucaoOcorrencia::FIN_VALE, 'Saldo do cliente que não vence, usado na próxima venda.', $semCliente);
        $opcoes[] = $this->opcao(DevolucaoOcorrencia::FIN_PARCELA, 'Conta a pagar nova ao cliente, com vencimento e forma de pagamento.', null);
        if ($cartao > self::EPS) {
            $opcoes[] = $this->opcao(DevolucaoOcorrencia::FIN_ESTORNO, 'Faça o estorno na maquininha ou no portal da adquirente e informe a autorização. A taxa da adquirente pode não voltar.', null);
        }

        $devolver = null;
        if ($this->regras->ligada($businessId, 'devolver_na_hora')) {
            $devolver = ['disponivel' => $this->recebidoEmDinheiro($businessId, (int) $venda->id), 'formas' => $this->formasDeDevolver($businessId, $venda, true)];
            $opcoes[] = $this->opcao(DevolucaoOcorrencia::FIN_DEVOLVER, 'A cliente leva o dinheiro na hora, e ele sai do seu caixa.', match (true) {
                $venda->getAttribute('payment_status') !== 'paid' => $semParcela === null
                    ? 'A venda ainda tem valor a receber: abata a devolução dele.'
                    : 'A venda ainda não foi toda paga. Use crédito, vale ou parcela a pagar.',
                $devolver['disponivel'] <= self::EPS => 'Nesta venda não há recebimento em dinheiro, Pix ou cartão para devolver na hora. Use crédito ou vale, ou a parcela a pagar se o Financeiro é que recebeu.',
                default => null,
            });
        }

        // Padrão: a primeira liberada na ordem do protótipo; "cobrar normalmente" (sem efeito no
        // Financeiro), o estorno e o dinheiro na hora nunca vêm marcados sozinhos — a pessoa escolhe.
        $padrao = null;
        $livres = array_column(array_filter($opcoes, fn ($o) => $o['bloqueio'] === null), 'valor');
        foreach ([DevolucaoOcorrencia::FIN_ABATER, DevolucaoOcorrencia::FIN_CREDITO, DevolucaoOcorrencia::FIN_VALE, DevolucaoOcorrencia::FIN_PARCELA] as $preferida) {
            if (in_array($preferida, $livres, true)) {
                $padrao = $preferida;
                break;
            }
        }

        return [
            'opcoes' => $opcoes,
            'padrao' => $padrao,
            'parcelas' => $parcelas,
            'em_aberto' => $aberto,
            'prazo' => $prazo,
            'cartao_estornavel' => $cartao,
            'sem_nota' => $semNota,
            'credito' => ['meses' => $meses, 'vence_em' => $this->creditos->venceEm($businessId)->toDateString()],
            'devolver' => $devolver,
            'formas_parcela' => array_map(fn ($v, $r) => ['valor' => $v, 'rotulo' => $r], array_keys(self::FORMAS_PARCELA), self::FORMAS_PARCELA),
        ];
    }

    // ── Escolha ──────────────────────────────────────────────────────────────────────────────

    /**
     * Confere a escolha contra a venda e o valor da ocorrência e a guarda nela. Aplicada no
     * recebimento (`aplicar`). `$escolha` null: ocorrência sem escolha (Financeiro como sempre).
     *
     * @param  array{opcao?:string|null, forma?:string|null, vencimento?:string|null, autorizacao?:string|null, parcela_titulo_id?:int|null, metodo?:string|null, presente_contact_id?:int|null}|null  $escolha
     */
    public function guardarEscolha(int $businessId, DevolucaoOcorrencia $ocorrencia, ?array $escolha): void
    {
        if ($escolha === null || empty($escolha['opcao'])) {
            return;
        }
        $venda = $this->venda($businessId, (int) $ocorrencia->origem_transaction_id);
        if ($escolha['opcao'] === DevolucaoOcorrencia::FIN_ABATER) {
            $escolha['agrupar_sozinho'] = true; // decisão 4: só escolha nova; a gravada antes segue à mão
        }
        $dados = $this->conferir($businessId, $venda, $ocorrencia, $escolha, true);

        $ocorrencia->financeiro_opcao = (string) $escolha['opcao'];
        $ocorrencia->financeiro_dados = $dados;
        $ocorrencia->save();
    }

    /**
     * @param  array{opcao?:string|null, forma?:string|null, vencimento?:string|null, autorizacao?:string|null, parcela_titulo_id?:int|null, agrupar_sozinho?:bool, metodo?:string|null, presente_contact_id?:int|null}  $escolha
     * @return array<string, mixed>
     */
    private function conferir(int $businessId, Transaction $venda, DevolucaoOcorrencia $ocorrencia, array $escolha, bool $nova = false): array
    {
        $opcao = (string) ($escolha['opcao'] ?? '');
        $valor = round((float) $ocorrencia->total, 2);
        $situacao = $this->situacao($businessId, $venda);
        $disponivel = null;
        foreach ($situacao['opcoes'] as $o) {
            if ($o['valor'] === $opcao) {
                $disponivel = $o;
            }
        }
        if ($disponivel === null) {
            throw new SellReturnExceedsSold(match ($opcao) {
                DevolucaoOcorrencia::FIN_COBRAR => '"Cobrar normalmente" só vale para venda sem nota fiscal.',
                DevolucaoOcorrencia::FIN_ESTORNO => 'O estorno na adquirente só vale para venda paga no cartão.',
                DevolucaoOcorrencia::FIN_DEVOLVER => 'Devolver o dinheiro na hora está desligado nesta empresa.',
                default => 'Escolha o que fazer com o valor da devolução.',
            });
        }
        // UC-VLOJ-216 (troca de presente): o vale vai para quem trouxe a peça, então não importa se a venda foi no Cliente padrão.
        $presente = $opcao === DevolucaoOcorrencia::FIN_VALE ? (int) ($escolha['presente_contact_id'] ?? 0) : 0;
        if ($presente > 0 && ! $this->clienteAceitaCredito($businessId, $presente)) {
            throw new SellReturnExceedsSold('Escolha ou cadastre a cliente que trouxe o presente: o vale fica no nome dela.');
        }
        if ($disponivel['bloqueio'] !== null && $presente === 0) {
            throw new SellReturnExceedsSold($disponivel['bloqueio']);
        }

        $dados = ['valor' => $valor] + ($presente > 0 ? ['presente_contact_id' => $presente] : []);
        if ($opcao === DevolucaoOcorrencia::FIN_PARCELA) {
            $forma = (string) ($escolha['forma'] ?? '');
            if (! array_key_exists($forma, self::FORMAS_PARCELA)) {
                throw new SellReturnExceedsSold('Escolha a forma de pagamento da parcela.');
            }
            $vencimento = (string) ($escolha['vencimento'] ?? '');
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $vencimento) || $vencimento < Carbon::today()->toDateString()) {
                throw new SellReturnExceedsSold('O vencimento da parcela tem de ser hoje ou depois.');
            }
            $dados += ['forma' => $forma, 'vencimento' => $vencimento];
        }
        if ($opcao === DevolucaoOcorrencia::FIN_ESTORNO) {
            $autorizacao = trim((string) ($escolha['autorizacao'] ?? ''));
            if ($autorizacao === '' || mb_strlen($autorizacao) > 60) {
                throw new SellReturnExceedsSold('Informe o código da autorização do estorno na adquirente.');
            }
            if ($valor > (float) $situacao['cartao_estornavel'] + self::EPS) {
                throw new SellReturnExceedsSold('O estorno passa do que foi pago no cartão nesta venda.');
            }
            $dados += ['autorizacao' => $autorizacao];
        }
        if ($opcao === DevolucaoOcorrencia::FIN_DEVOLVER) {
            $forma = array_column($this->formasDeDevolver($businessId, $venda), 'rotulo', 'valor')[(string) ($escolha['metodo'] ?? '')] ?? null;
            if ($forma === null) {
                throw new SellReturnExceedsSold('Escolha em que forma o dinheiro volta à cliente.');
            }
            if ($valor > (float) $situacao['devolver']['disponivel'] + self::EPS) {
                throw new SellReturnExceedsSold('Desta venda, só R$ '.number_format((float) $situacao['devolver']['disponivel'], 2, ',', '.').' foram recebidos na própria venda em dinheiro, Pix ou cartão e ainda não voltaram. Devolva o resto em crédito, vale ou parcela a pagar.');
            }
            $dados += ['metodo' => (string) $escolha['metodo'], 'metodo_rotulo' => $forma];
        }
        if ($opcao === DevolucaoOcorrencia::FIN_CREDITO) {
            $dados += ['meses' => $situacao['credito']['meses']];
        }
        // Decisão 8 (2026-12-10): o abatimento agrupa com UMA parcela, escolhida. Só devolução nova
        // (ou já gravada com a escolha); "abater" gravado antes segue como foi gravado.
        if ($opcao === DevolucaoOcorrencia::FIN_ABATER && ($nova || array_key_exists('parcela_titulo_id', $escolha))) {
            $dados += $this->parcelaDoAbatimento($situacao['parcelas'], $escolha['parcela_titulo_id'] ?? null, $nova);
        }
        if ($opcao === DevolucaoOcorrencia::FIN_ABATER && ! empty($escolha['agrupar_sozinho'])) {
            $dados['agrupar_sozinho'] = true; // decisão 4: agrupa no recebimento
        }

        return $dados;
    }

    // ── Efetivação e cancelamento ────────────────────────────────────────────────────────────

    /**
     * A ocorrência acabou de ser efetivada (o acumulado já tem o valor dela): grava o que a escolha
     * pede. Chamado DENTRO do lote. Sem escolha, não faz nada.
     */
    public function aplicar(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $acumulador, int $userId): void
    {
        $opcao = $ocorrencia->financeiro_opcao;
        if ($opcao === null || $ocorrencia->financeiro_aplicado_em !== null) {
            return;
        }
        $venda = $this->venda($businessId, (int) $ocorrencia->origem_transaction_id);
        // Confere de novo: entre confirmar e receber o prazo pode ter passado.
        $dados = $this->conferir($businessId, $venda, $ocorrencia, ['opcao' => $opcao] + (array) $ocorrencia->financeiro_dados);
        $acumulador->refresh();
        $devido = $this->devidoDaDevolucao($businessId, $acumulador);
        $valor = round(min((float) $dados['valor'], $devido), 2);
        $numero = (string) $ocorrencia->numero;
        $pagamentoId = null;
        $tituloId = null;

        if ($valor > self::EPS) {
            switch ($opcao) {
                case DevolucaoOcorrencia::FIN_ABATER:
                    // 2026-12-09: parcela a pagar ("compensar no próximo acerto", data de hoje) para o
                    // Financeiro agrupar com a parcela da venda. O pagamento PD- na devolução zera o
                    // devido: o Financeiro não dá baixa automática em parcela nenhuma.
                    // Decisão 8: com a parcela escolhida, a parcela a pagar vence com ela (nunca antes
                    // de hoje) e agrupa só com ela.
                    $escolhida = isset($dados['parcela_titulo_id']);
                    $hoje = Carbon::today()->toDateString();
                    $titulo = $this->lancarParcela($businessId, $ocorrencia, $venda, $valor,
                        ['forma' => 'acerto', 'vencimento' => $escolhida ? max($hoje, (string) $dados['parcela_vencimento']) : $hoje], $userId);
                    $tituloId = $titulo['id'];
                    $dados['modelo'] = 'agrupar';
                    $dados['titulo_numero'] = $titulo['numero'];
                    $dados['agrupar_com'] = $escolhida ? [(string) $dados['parcela_numero']] : array_values(array_map(
                        fn (array $p) => $p['numero'],
                        array_filter($this->parcelas($businessId, $venda), fn (array $p) => $p['aberto'] > self::EPS)
                    ));
                    if (! empty($dados['agrupar_sozinho'])) {
                        $dados = $this->agruparSozinho($businessId, $venda, $titulo['id'], $dados, $userId) + $dados;
                    }
                    $pagamentoId = $this->pagar($businessId, $acumulador, $valor, 'other', self::PREFIXOS[DevolucaoOcorrencia::FIN_PARCELA] . $numero,
                        "Devolução {$numero}: parcela a pagar {$titulo['numero']} para agrupar com a parcela da venda no Financeiro", $userId);
                    break;

                case DevolucaoOcorrencia::FIN_CREDITO:
                    $pagamentoId = $this->creditar($businessId, $ocorrencia, $acumulador, $valor, $userId, true);
                    break;

                case DevolucaoOcorrencia::FIN_VALE:
                    $pagamentoId = $this->creditar($businessId, $ocorrencia, $acumulador, $valor, $userId, false, isset($dados['presente_contact_id']) ? (int) $dados['presente_contact_id'] : null);
                    break;

                case DevolucaoOcorrencia::FIN_PARCELA:
                    $titulo = $this->lancarParcela($businessId, $ocorrencia, $venda, $valor, $dados, $userId);
                    $tituloId = $titulo['id'];
                    $dados['titulo_numero'] = $titulo['numero'];
                    $pagamentoId = $this->pagar($businessId, $acumulador, $valor, 'other', self::PREFIXOS[$opcao] . $numero,
                        "Devolução {$numero}: parcela a pagar {$titulo['numero']} no Financeiro", $userId);
                    break;

                case DevolucaoOcorrencia::FIN_ESTORNO:
                    $pagamentoId = $this->pagar($businessId, $acumulador, $valor, 'card', self::PREFIXOS[$opcao] . $numero,
                        "Devolução {$numero}: estorno na adquirente do cartão", $userId, ['card_transaction_number' => (string) $dados['autorizacao']]);
                    app(TurnoDoCaixa::class)->registrarReembolso(TransactionPayment::where('business_id', $businessId)->findOrFail($pagamentoId), $userId);
                    break;

                case DevolucaoOcorrencia::FIN_DEVOLVER:
                    // O dinheiro sai agora, da mão de quem recebe a peça: é essa pessoa que precisa poder pagar.
                    if (! User::where('business_id', $businessId)->findOrFail($userId)->can('sell.payments')) {
                        throw new SellReturnExceedsSold('Você não tem permissão para devolver dinheiro. Peça a quem pode, ou escolha outra opção.');
                    }
                    $pagamentoId = $this->pagar($businessId, $acumulador, $valor, (string) $dados['metodo'], self::PREFIXOS[$opcao] . $numero,
                        "Devolução {$numero}: dinheiro devolvido na hora", $userId);
                    $dados['no_caixa'] = app(TurnoDoCaixa::class)->registrarReembolso(TransactionPayment::where('business_id', $businessId)->findOrFail($pagamentoId), $userId);
                    break;

                case DevolucaoOcorrencia::FIN_COBRAR:
                    $pagamentoId = $this->pagar($businessId, $acumulador, $valor, 'other', self::PREFIXOS[$opcao] . $numero,
                        "Devolução {$numero}: cobrar normalmente, o retorno não mexe no financeiro", $userId);
                    break;
            }
        }

        $dados['valor_aplicado'] = $valor;
        $ocorrencia->financeiro_dados = $dados;
        $ocorrencia->financeiro_pagamento_id = $pagamentoId;
        $ocorrencia->financeiro_titulo_id = $tituloId;
        $ocorrencia->financeiro_aplicado_em = now();
        $ocorrencia->save();
    }

    /**
     * A ocorrência vai ser cancelada: desfaz o que a escolha gravou, ou recusa quando o dinheiro já
     * saiu (estorno feito, parcela paga, crédito usado). Chamado DENTRO do lote, antes de mexer no
     * acumulado.
     */
    public function desfazer(int $businessId, DevolucaoOcorrencia $ocorrencia): void
    {
        if ($ocorrencia->financeiro_aplicado_em === null || $ocorrencia->financeiro_opcao === null) {
            return;
        }
        $numero = (string) $ocorrencia->numero;
        $opcao = $ocorrencia->financeiro_opcao;
        $agrupar = $opcao === DevolucaoOcorrencia::FIN_ABATER && ((((array) $ocorrencia->financeiro_dados)['modelo'] ?? null) === 'agrupar');

        if ($opcao === DevolucaoOcorrencia::FIN_ESTORNO) {
            throw new SellReturnExceedsSold(
                "A ocorrência {$numero} não pode ser cancelada: o valor já voltou ao cliente pelo estorno no cartão."
            );
        }
        if ($opcao === DevolucaoOcorrencia::FIN_DEVOLVER) {
            throw new SellReturnExceedsSold(
                "A ocorrência {$numero} não pode ser cancelada: o dinheiro já foi devolvido à cliente."
            );
        }
        if (($opcao === DevolucaoOcorrencia::FIN_PARCELA || $agrupar) && class_exists(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class)) {
            try {
                app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class)
                    ->cancelar($businessId, (int) $ocorrencia->id, "Devolução {$numero} cancelada");
            } catch (\DomainException $e) {
                throw new SellReturnExceedsSold("A ocorrência {$numero} não pode ser cancelada: " . lcfirst($e->getMessage()));
            }
        }
        if (in_array($opcao, [DevolucaoOcorrencia::FIN_CREDITO, DevolucaoOcorrencia::FIN_ABATER], true)) {
            $this->creditos->cancelarDaOcorrencia($businessId, (int) $ocorrencia->id, $numero);
        }

        $pagamento = $ocorrencia->financeiro_pagamento_id === null ? null : TransactionPayment::query()
            ->where('business_id', $businessId)
            ->find($ocorrencia->financeiro_pagamento_id);
        if ($pagamento !== null) {
            if ($pagamento->getAttributes()['method'] === 'advance') {
                // O crédito ou o vale saem do saldo do cliente: ele precisa ainda ter o saldo.
                $saldo = (float) DB::table('contacts')->where('business_id', $businessId)->where('id', $pagamento->payment_for)->value('balance');
                if ($saldo + self::EPS < (float) $pagamento->amount) {
                    throw new SellReturnExceedsSold("A ocorrência {$numero} não pode ser cancelada: o cliente já usou o saldo que ela gerou.");
                }
            }
            $devolucaoId = (int) $pagamento->transaction_id;
            event(new TransactionPaymentDeleted($pagamento));
            $pagamento->delete();
            $sr = Transaction::where('business_id', $businessId)->where('type', 'sell_return')->find($devolucaoId);
            if ($sr !== null) {
                $this->transactionUtil->updatePaymentStatus($sr->id, $sr->final_total);
            }
        }

        $dados = (array) $ocorrencia->financeiro_dados;
        $dados['desfeito_em'] = now()->toIso8601String();
        $ocorrencia->financeiro_dados = $dados;
        $ocorrencia->financeiro_pagamento_id = null;
        $ocorrencia->financeiro_titulo_id = null;
        $ocorrencia->save();
    }

    // ── Reembolso pela gaveta (aposenta o modal antigo) ──────────────────────────────────────

    /**
     * Paga ao cliente o que a devolução da venda ainda deve (dinheiro, PIX, transferência...), como
     * o modal antigo "Pagar devolução" fazia: um pagamento na devolução, com conta opcional.
     *
     * @param  array{valor:float, metodo:string, data:string, conta_id:?int, observacao:?string}  $dados
     */
    public function reembolsar(int $businessId, Transaction $devolucao, array $dados, int $userId): TransactionPayment
    {
        return self::emLote(function () use ($businessId, $devolucao, $dados, $userId) {
            $devolucao = Transaction::where('business_id', $businessId)->where('type', 'sell_return')
                ->lockForUpdate()->findOrFail($devolucao->id);
            $aPagar = $this->aPagarAoCliente($businessId, $devolucao);
            $valor = round((float) $dados['valor'], 2);
            if ($valor <= 0 || $valor > $aPagar + self::EPS) {
                throw new SellReturnExceedsSold('O reembolso tem de ser maior que zero e até o que falta pagar ao cliente.');
            }
            $metodos = array_keys($this->transactionUtil->payment_types($devolucao->location_id, false, $businessId));
            if ($dados['metodo'] === 'advance' || ! in_array($dados['metodo'], $metodos, true)) {
                throw new SellReturnExceedsSold('Forma de pagamento não aceita nesta loja.');
            }
            $extra = ['paid_on' => Carbon::parse($dados['data'])->format('Y-m-d H:i:s')];
            if (! empty($dados['conta_id'])) {
                if (! DB::table('accounts')->where('business_id', $businessId)->where('id', $dados['conta_id'])->exists()) {
                    throw new SellReturnExceedsSold('Conta não encontrada.');
                }
                $extra['account_id'] = (int) $dados['conta_id'];
            }
            $nota = trim((string) ($dados['observacao'] ?? '')) ?: 'Reembolso ao cliente pela devolução';
            $id = $this->pagar($businessId, $devolucao, $valor, $dados['metodo'], null, $nota, $userId, $extra);
            $pagamento = TransactionPayment::where('business_id', $businessId)->findOrFail($id);
            // UC-SCAIXA-19: o dinheiro sai da gaveta de quem pagou o cliente.
            app(TurnoDoCaixa::class)->registrarReembolso($pagamento, $userId);

            return $pagamento;
        });
    }

    /**
     * O que a loja ainda deve ao cliente nesta devolução: devido (total − pagamentos) menos o que
     * já está abatido nas parcelas da venda e menos a parcela a pagar (regra de 2026-12-10) já paga
     * ou agrupada no Financeiro. A parcela ainda livre pode ser reembolsada aqui: o Financeiro a
     * cancela sozinho no fim do lote.
     */
    public function aPagarAoCliente(int $businessId, Transaction $devolucao): float
    {
        return round(max(0.0, $this->devidoDaDevolucao($businessId, $devolucao) - $this->abatidoAgora($devolucao) - $this->aPagarTravado($devolucao)), 2);
    }

    // ── Gaveta ───────────────────────────────────────────────────────────────────────────────

    /**
     * O que a escolha da ocorrência gravou, para a gaveta.
     *
     * @return array<string, mixed>|null
     */
    public function resumo(int $businessId, DevolucaoOcorrencia $ocorrencia): ?array
    {
        $opcao = $ocorrencia->financeiro_opcao;
        if ($opcao === null) {
            return null;
        }
        $dados = (array) $ocorrencia->financeiro_dados;
        $titulo = null;
        $agrupar = $opcao === DevolucaoOcorrencia::FIN_ABATER && (($dados['modelo'] ?? null) === 'agrupar');
        $agrupamento = null;
        if (($opcao === DevolucaoOcorrencia::FIN_PARCELA || $agrupar) && class_exists(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class)) {
            $t = app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class)->daOcorrencia($businessId, (int) $ocorrencia->id);
            if ($t !== null && class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)) {
                $agrupamento = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->doTitulo($businessId, (int) $t->id);
            }
            if ($t !== null) {
                $titulo = [
                    'id' => (int) $t->id,
                    'numero' => (string) $t->numero,
                    'vencimento' => $t->vencimento->toDateString(),
                    'valor' => round((float) $t->valor_total, 2),
                    'aberto' => round((float) $t->valor_aberto, 2),
                    'status' => (string) $t->status,
                ];
            }
        }

        return [
            'opcao' => $opcao,
            'rotulo' => DevolucaoOcorrencia::FIN_OPCOES[$opcao] ?? $opcao,
            'aplicada' => $ocorrencia->financeiro_aplicado_em !== null,
            'desfeita' => isset($dados['desfeito_em']),
            'valor' => round((float) ($dados['valor_aplicado'] ?? $dados['valor'] ?? $ocorrencia->total), 2),
            'abatido' => isset($dados['abatido']) ? (float) $dados['abatido'] : null,
            'sobra' => isset($dados['sobra']) ? (float) $dados['sobra'] : null,
            'sobra_virou' => $dados['sobra_virou'] ?? null,
            'forma' => isset($dados['forma']) ? (self::FORMAS_PARCELA[$dados['forma']] ?? $dados['forma']) : ($dados['metodo_rotulo'] ?? null),
            'no_caixa' => $dados['no_caixa'] ?? null,
            'vencimento' => $dados['vencimento'] ?? null,
            'autorizacao' => $dados['autorizacao'] ?? null,
            'credito' => $this->creditos->daOcorrencia($businessId, (int) $ocorrencia->id),
            'titulo' => $titulo,
            // 2026-12-09: "abater" pelo modelo novo — parcela a pagar para agrupar, e o grupo.
            'modelo' => $agrupar ? 'agrupar' : null,
            'agrupar_com' => $agrupar ? array_values((array) ($dados['agrupar_com'] ?? [])) : [],
            'agrupamento' => $agrupamento === null ? null : [
                'numero' => $agrupamento['numero'],
                'saldo' => $agrupamento['saldo'],
                'titulo_numero' => $agrupamento['titulo_numero'],
            ],
        ];
    }

    /**
     * Parcelas da venda (títulos a receber), da primeira para a última, com o aberto e a marca
     * "boleto a reemitir". Lista vazia sem o Financeiro.
     *
     * UC-DVREG-35: a parcela que já entrou num agrupamento (a primeira devolução abatida, por exemplo)
     * vem com `agrupada_em`, e a conta que saiu dele entra na lista: é nela que está o que o cliente deve.
     *
     * @return list<array{titulo_id:int, numero:string, vencimento:string, valor:float, aberto:float, status:string, agrupada_em:?string, boleto:bool, boleto_a_reemitir:?array<string, mixed>}>
     */
    public function parcelas(int $businessId, Transaction $venda): array
    {
        if (! class_exists(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class) || ! Schema::hasTable('fin_titulos')) {
            return [];
        }
        $servico = app(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class);
        $boletos = app(\Modules\Financeiro\Services\ReemissaoBoletoDoTitulo::class);
        $lista = [];
        $daVenda = $servico->titulosDaVenda($this->devolucaoEmMemoria($businessId, (int) $venda->id), false);
        $agrupamentos = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class);
        $agrupadas = $agrupamentos->contasQueSairamDe($businessId, $daVenda->pluck('id')->map(fn ($id) => (int) $id)->all());
        $todas = $daVenda->concat($agrupadas);
        $grupos = $agrupamentos->dosTitulos($businessId, $todas->pluck('id')->map(fn ($id) => (int) $id)->all());
        foreach ($todas->sortByDesc(fn ($t) => $t->vencimento->toDateString().sprintf('%012d', $t->id)) as $t) {
            $meta = (array) ($t->metadata ?? []);
            $lista[] = [
                'titulo_id' => (int) $t->id,
                'numero' => (string) $t->numero,
                'vencimento' => $t->vencimento->toDateString(),
                'valor' => round((float) $t->valor_total, 2),
                'aberto' => round((float) $t->valor_aberto, 2),
                'status' => (string) $t->status,
                'agrupada_em' => ($grupos[(int) $t->id]['papel'] ?? null) === 'origem' ? $grupos[(int) $t->id]['numero'] : null,
                'boleto' => $boletos->temBoletoPagavel($t),
                'boleto_a_reemitir' => isset($meta['boleto_a_reemitir']) ? (array) $meta['boleto_a_reemitir'] : null,
            ];
        }

        return array_reverse($lista);
    }

    // ── Peças ────────────────────────────────────────────────────────────────────────────────

    /**
     * Decisão 8 (Luiz, 2026-12-10, venda/obra em várias parcelas): de qual parcela a receber sai o
     * abatimento. Sem escolha, a próxima em aberto (a de vencimento mais próximo). Só parcelas desta
     * venda e desta empresa (`parcelas()`), com saldo. Ao registrar (`$estrita`), parcela que não
     * está em aberto nesta venda é recusada; ao efetivar, se ela foi paga no meio, vai a próxima.
     *
     * @param  list<array{titulo_id:int, numero:string, vencimento:string, aberto:float}>  $parcelas
     * @return array{parcela_titulo_id:int, parcela_numero:string, parcela_vencimento:string}
     */
    private function parcelaDoAbatimento(array $parcelas, mixed $tituloId, bool $estrita): array
    {
        $abertas = array_values(array_filter($parcelas, fn (array $p) => $p['aberto'] > self::EPS));
        $escolhida = $abertas[0] ?? null;
        if ($tituloId !== null && $tituloId !== '') {
            $achada = null;
            foreach ($abertas as $p) {
                if ($p['titulo_id'] === (int) $tituloId) {
                    $achada = $p;
                }
            }
            if ($achada === null && $estrita) {
                throw new SellReturnExceedsSold('A parcela escolhida não está em aberto nesta venda.');
            }
            $escolhida = $achada ?? $escolhida;
        }
        if ($escolhida === null) {
            throw new SellReturnExceedsSold('Não há parcela em aberto.');
        }

        return ['parcela_titulo_id' => $escolhida['titulo_id'], 'parcela_numero' => $escolhida['numero'], 'parcela_vencimento' => $escolhida['vencimento']];
    }

    /** @return array{valor:string, rotulo:string, descricao:string, bloqueio:?string} */
    private function opcao(string $valor, string $descricao, ?string $bloqueio): array
    {
        return ['valor' => $valor, 'rotulo' => DevolucaoOcorrencia::FIN_OPCOES[$valor], 'descricao' => $descricao, 'bloqueio' => $bloqueio];
    }

    /**
     * "Caixa aberto" (decisão do Luiz, 2026-12-08): a venda ainda está dentro do prazo de edição de
     * vendas da empresa (`business.transaction_edit_days`). Fora dele, as parcelas não mudam.
     *
     * @return array{aberto:bool, dias:?int, ate:?string}
     */
    private function prazo(int $businessId, Transaction $venda): array
    {
        $dias = DB::table('business')->where('id', $businessId)->value('transaction_edit_days');
        if ($dias === null) {
            return ['aberto' => true, 'dias' => null, 'ate' => null];
        }
        $ate = Carbon::parse($venda->getAttribute('transaction_date'))->addDays((int) $dias)->toDateString();

        return ['aberto' => $ate >= Carbon::today()->toDateString(), 'dias' => (int) $dias, 'ate' => $ate];
    }

    /** Pago no cartão na venda, menos o que já foi estornado na adquirente pelas devoluções dela. */
    private function cartaoEstornavel(int $businessId, int $vendaId): float
    {
        $cartao = (float) DB::table('transaction_payments')
            ->where('business_id', $businessId)
            ->where('transaction_id', $vendaId)
            ->where('method', 'card')
            ->where('is_return', 0)
            ->sum('amount');
        if ($cartao <= self::EPS) {
            return 0.0;
        }
        $estornado = (float) DB::table('transaction_payments as tp')
            ->join('transactions as sr', 'sr.id', '=', 'tp.transaction_id')
            ->where('tp.business_id', $businessId)
            ->where('sr.business_id', $businessId)
            ->where('sr.type', 'sell_return')
            ->where('sr.return_parent_id', $vendaId)
            ->where('tp.method', 'card')
            ->sum('tp.amount');

        return round(max(0.0, $cartao - $estornado), 2);
    }

    /**
     * Para oferecer, sem a vaga 3 sem nome (UC-S19); quem já a escolheu numa página aberta antes ainda consegue gravar.
     *
     * @return list<array{valor:string, rotulo:string}> formas da loja em que dá para entregar dinheiro; o cartão volta pelo estorno
     */
    private function formasDeDevolver(int $businessId, Transaction $venda, bool $paraOferecer = false): array
    {
        $formas = array_diff_key($this->transactionUtil->payment_types($venda->location_id, false, $businessId), array_flip([...self::SEM_DINHEIRO, 'card', 'cheque', 'other']));
        if ($paraOferecer) {
            $formas = app(\App\Services\Sells\FormaDePagamento::class)->semVagaTresSemNome($formas, $businessId);
        }

        return array_map(fn ($v, $r) => ['valor' => (string) $v, 'rotulo' => (string) $r], array_keys($formas), $formas);
    }

    /**
     * Quanto da venda entrou em dinheiro, Pix ou cartão e ainda não voltou: vale e crédito não viram dinheiro na devolução. O que
     * outra devolução já pagou, estornou ou deixou em conta a pagar sai da conta; "cobrar normalmente" não devolveu nada.
     */
    private function recebidoEmDinheiro(int $businessId, int $vendaId): float
    {
        $soma = fn () => DB::table('transaction_payments as tp')->join('transactions as t', 't.id', '=', 'tp.transaction_id')
            ->where('tp.business_id', $businessId)->where('t.business_id', $businessId)->whereNotIn('tp.method', self::SEM_DINHEIRO);
        $valor = DB::raw('IF(tp.is_return = 0, tp.amount, -tp.amount)');
        $entrou = (float) $soma()->where('t.id', $vendaId)->sum($valor);
        $voltou = (float) $soma()->where('t.type', 'sell_return')->where('t.return_parent_id', $vendaId)
            ->whereRaw("COALESCE(tp.transaction_no, '') NOT LIKE ?", [self::PREFIXOS[DevolucaoOcorrencia::FIN_COBRAR].'%'])->sum($valor);

        return round(max(0.0, $entrou - $voltou), 2);
    }

    /** Venda sem nota fiscal: nenhuma NF-e/NFC-e autorizada ou a caminho ligada a ela. */
    private function semNota(int $businessId, int $vendaId): bool
    {
        if (! Schema::hasTable('nfe_emissoes')) {
            return true;
        }

        return ! DB::table('nfe_emissoes')
            ->where('business_id', $businessId)
            ->where('transaction_id', $vendaId)
            ->whereIn('status', ['autorizada', 'pendente'])
            ->whereNull('deleted_at')
            ->exists();
    }

    private function clienteAceitaCredito(int $businessId, int $contatoId): bool
    {
        $contato = DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->first(['is_default']);

        return $contato !== null && ! (bool) $contato->is_default;
    }

    private function venda(int $businessId, int $vendaId): Transaction
    {
        $venda = Transaction::where('business_id', $businessId)->where('type', 'sell')->find($vendaId);
        if ($venda === null) {
            throw new SellReturnExceedsSold('Venda da devolução não encontrada.');
        }

        return $venda;
    }

    /** Total − pagamentos (estorno de pagamento, `is_return`, desconta), como o vale-troca conta. */
    private function devidoDaDevolucao(int $businessId, Transaction $devolucao): float
    {
        $pago = (float) DB::table('transaction_payments')
            ->where('business_id', $businessId)
            ->where('transaction_id', $devolucao->id)
            ->sum(DB::raw('IF(is_return = 0, amount, -amount)'));

        return round(max(0.0, (float) $devolucao->final_total - $pago), 2);
    }

    /** Quanto desta devolução está abatido agora nas parcelas da venda (baixas que valem). */
    private function abatidoAgora(Transaction $devolucao): float
    {
        if (! class_exists(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class) || ! Schema::hasTable('fin_titulos')) {
            return 0.0;
        }

        return round((float) app(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class)
            ->baixasAtivas($devolucao)->sum(fn ($b) => (float) $b->valor_baixa), 2);
    }

    /** Parcela a pagar desta devolução (regra de 2026-12-10) já paga ou agrupada no Financeiro. */
    private function aPagarTravado(Transaction $devolucao): float
    {
        if (! class_exists(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class) || ! Schema::hasTable('fin_titulos')) {
            return 0.0;
        }

        return round((float) app(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class)->aPagarTravado($devolucao), 2);
    }

    private function devolucaoEmMemoria(int $businessId, int $vendaId): Transaction
    {
        $t = new Transaction();
        $t->forceFill(['id' => 0, 'business_id' => $businessId, 'type' => 'sell_return', 'return_parent_id' => $vendaId, 'final_total' => 0]);

        return $t;
    }

    /** Crédito (com validade) ou vale-troca (sem) de `$valor` no saldo do cliente. Devolve o pagamento. */
    private function creditar(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $acumulador, float $valor, int $userId, bool $comValidade, ?int $paraContato = null): int
    {
        $numero = (string) $ocorrencia->numero;
        $venceEm = $this->creditos->venceEm($businessId);
        try {
            $r = $this->vales->creditarValor(
                $businessId,
                (int) $acumulador->id,
                $userId,
                number_format($valor, 2, '.', ''),
                ($comValidade ? 'CR-' : 'VT-') . $numero,
                $comValidade
                    ? "Crédito da devolução {$numero}, válido até " . $venceEm->format('d/m/Y')
                    : ($paraContato === null ? 'Vale-troca' : 'Troca de presente: vale')." da devolução {$numero}",
                $paraContato,
            );
        } catch (ValeTrocaException $e) {
            throw new SellReturnExceedsSold($e->getMessage());
        }
        if ($comValidade) {
            $this->creditos->registrar($businessId, (int) $acumulador->contact_id, (int) $acumulador->id, (int) $ocorrencia->id, $r['pagamento_id'], $r['valor'], $userId);
        }

        return $r['pagamento_id'];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{id:int, numero:string}
     */
    private function lancarParcela(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $venda, float $valor, array $dados, int $userId): array
    {
        if (! class_exists(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class) || ! Schema::hasTable('fin_titulos')) {
            throw new SellReturnExceedsSold('A parcela a pagar precisa do módulo Financeiro.');
        }
        $contato = DB::table('contacts')->where('business_id', $businessId)->where('id', $venda->contact_id)->first(['id', 'name', 'supplier_business_name']);
        $titulo = app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class)->lancar($businessId, [
            'ocorrencia_id' => (int) $ocorrencia->id,
            'numero' => (string) $ocorrencia->numero,
            'contato_id' => $contato === null ? null : (int) $contato->id,
            'cliente' => $contato === null ? 'Cliente' : (string) ($contato->supplier_business_name ?: $contato->name),
            'valor' => number_format($valor, 2, '.', ''),
            'vencimento' => (string) $dados['vencimento'],
            'forma' => (string) $dados['forma'],
            'criado_por' => $userId,
        ]);

        return ['id' => (int) $titulo->id, 'numero' => (string) $titulo->numero];
    }

    /**
     * Decisão 4 (2026-12-10): agrupa a parcela a pagar da devolução com a parcela a receber
     * escolhida no "abater" (decisão 8: `parcela_titulo_id`, conferida de novo no recebimento) —
     * o mesmo AgrupamentoDeTitulos do botão Agrupar do Financeiro. A parcela nova vence com a
     * parcela escolhida. Trava: parcela com boleto registrado no banco não agrupa sozinha (o boleto
     * antigo continuaria pagável — UC-COB-08); fica para o Financeiro. A prévia da tela é a mesma
     * regra (`previaDoAgrupamento`, regrasDaEscolha.ts).
     *
     * @param  array<string, mixed>  $dados
     * @return array{agrupado_em?:string, agrupamento_pendente?:string}
     */
    private function agruparSozinho(int $businessId, Transaction $venda, int $tituloAPagarId, array $dados, int $userId): array
    {
        if (! class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class) || ! \Modules\Financeiro\Services\AgrupamentoDeTitulos::disponivel()) {
            return ['agrupamento_pendente' => 'O agrupamento automático não está instalado: o Financeiro agrupa.'];
        }
        $parcela = null;
        foreach ($this->parcelas($businessId, $venda) as $p) {
            if (isset($dados['parcela_titulo_id']) && $p['titulo_id'] === (int) $dados['parcela_titulo_id'] && $p['aberto'] > self::EPS) {
                $parcela = $p;
            }
        }
        if ($parcela === null) {
            return ['agrupamento_pendente' => 'Não há parcela em aberto para agrupar.'];
        }
        if (! empty($parcela['boleto'])) {
            return ['agrupamento_pendente' => 'A parcela ' . $parcela['numero']
                . ' tem boleto registrado no banco: o Financeiro agrupa depois de cancelar o boleto.'];
        }
        try {
            $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
                ->agrupar($businessId, [(int) $parcela['titulo_id'], $tituloAPagarId], $userId);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return ['agrupamento_pendente' => $e->getMessage()];
        }

        return ['agrupado_em' => (string) $g['numero']];
    }

    /**
     * Um pagamento na devolução da venda, do jeito do TransactionPaymentController::store (número de
     * referência, evento para a conta e situação do pagamento). Devolve o id.
     *
     * @param  array<string, mixed>  $extra
     */
    private function pagar(int $businessId, Transaction $devolucao, float $valor, string $metodo, ?string $numero, string $nota, int $userId, array $extra = []): int
    {
        $ref = $this->transactionUtil->setAndGetReferenceCount('sell_payment', $businessId);
        $pagamento = TransactionPayment::create([
            'business_id' => $businessId,
            'transaction_id' => $devolucao->id,
            'amount' => number_format($valor, 2, '.', ''),
            'is_return' => 0,
            'method' => $metodo,
            'transaction_no' => $numero,
            'paid_on' => now()->format('Y-m-d H:i:s'),
            'created_by' => $userId,
            'payment_for' => $devolucao->contact_id,
            'note' => $nota,
            'payment_ref_no' => $this->transactionUtil->generateReferenceNumber('sell_payment', $ref, $businessId),
        ] + $extra);
        event(new TransactionPaymentAdded($pagamento, [
            'transaction_type' => 'sell_return',
            'amount' => $pagamento->amount,
            'method' => $metodo,
            'account_id' => $extra['account_id'] ?? null,
        ]));
        $this->transactionUtil->updatePaymentStatus($devolucao->id, $devolucao->final_total);

        return (int) $pagamento->id;
    }
}
