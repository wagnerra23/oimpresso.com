<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoAPessoa;
use Modules\Forja\Services\Motor\Acoes\AprovarPagamentoAcao;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\ListaDeLigacaoAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\RascunhoDoGerente;
use Modules\Forja\Services\Motor\Acoes\RetransmitirNfeAcao;

/**
 * Em que pé está uma tarefa já decidida, em palavras simples, com o próximo passo.
 *
 * - Mandada e o cliente ainda não pagou: "Esperando o cliente".
 * - Mandada e entrou pagamento de um título da mensagem depois do envio: "Resolvido: entrou R$ X"
 *   (baixas em `fin_titulo_baixas` da própria empresa, sem estorno, a partir do dia do envio).
 * - Não saiu por horário, 48 h, opt-out, envio desligado ou mensagem que mudou: "Parado", com o
 *   motivo.
 * - Aprovada há pouco e ainda na janela de desfazer: "Aprovada: dá para desfazer", até que horas.
 * - Aprovada com o motor em pausa: "Em pausa"; segue sozinha quando o dono tirar a pausa.
 * - Aprovada pelo motor no degrau "faz e me avisa": o texto do estado diz que foi ele.
 * - Proposta ainda sem decisão ({@see estadoDaProposta}): "Para decidir", com o que o dono faz no
 *   cartão (aprovar ou editar o texto, conferir a mensagem que não ficou pronta...).
 * - Recado a fornecedor, funcionário ou parceiro (`mensagem_a_pessoa`, onda B): mesmo caminho, com
 *   a chave de envio do tipo da pessoa e "Mensagem enviada" quando sai (não há pagamento a medir).
 * Todo estado traz `proximo` (o próximo passo em palavras simples, sempre preenchido) e
 * `precisa_de_voce` (true quando o próximo passo é do dono; false quando o motor acompanha
 * sozinho). É o que o filtro "Só o que precisa de mim" da tela usa.
 * Lido na hora de abrir a tela; nada é gravado aqui.
 */
class EstadoDoCartao
{
    public const NADA_A_FAZER = 'Nada a fazer: o motor acompanha.';

    /** Cartão que só avisa, depois do sim: a decisão do pedido segue na tela do módulo dono. */
    private const DECIDA_NA_TELA = 'É com você: aprovar ou recusar o pedido é na tela do módulo.';

    /** @var array<string, int>|null janela de medição de cada ação, em dias (lida uma vez) */
    private ?array $janelas = null;

    /** @var array<int, bool> empresa => em pausa (lida uma vez por abertura da tela) */
    private array $pausas = [];

    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly ChaveDeEnvio $chave,
        private readonly RegistroDeFontes $fontes,
    ) {}

    /**
     * Estado de uma proposta que ainda espera o dono. A mensagem é a que o cartão mostra (montada
     * agora pelo controller), para o próximo passo dizer a verdade sobre o que sai.
     *
     * @param  array<string, mixed>|null  $mensagem
     * @return array{chave: string, rotulo: string, detalhe: ?string, proximo: string, valor: ?float, precisa_de_voce: bool}
     */
    public function estadoDaProposta(Tarefa $t, ?array $mensagem, bool $envioLigado): array
    {
        $sai = $this->emPausa((int) $t->business_id)
            ? 'a mensagem fica guardada e sai quando você tirar o motor da pausa.'
            : 'a mensagem sai na próxima rodada, em horário comercial.';
        if ($mensagem !== null && isset($mensagem['para'])) {
            $proximo = $this->proximoDoRecado($mensagem, $sai);

            return ['chave' => 'para_decidir', 'rotulo' => 'Para decidir', 'detalhe' => null, 'proximo' => $proximo, 'valor' => null, 'precisa_de_voce' => true];
        }
        $proximo = match (true) {
            (string) $t->acao_tipo === AprovarPagamentoAcao::ACAO => 'Aprovar, deixar para depois ou recusar com motivo. '.AprovarPagamentoAcao::FRASE,
            $mensagem === null && self::soAvisa($t) !== null => self::soAvisa($t),
            $mensagem === null => 'Aprovar, deixar para depois ou recusar com motivo. Esta ação não manda mensagem ao cliente.',
            ($mensagem['status'] ?? null) === RascunhoDoGerente::NO_CARTAO => 'Aprovar para guardar o rascunho, deixar para depois ou recusar com motivo. Nada sai da empresa: quem aplica é você.',
            ($mensagem['status'] ?? null) !== 'pronto' => 'Conferir: a mensagem não ficou pronta. Deixe para depois ou recuse com motivo.',
            ! ($mensagem['na_lista'] ?? false) => 'Aprovar ou recusar. Esta ação ainda não manda mensagem ao cliente: o contato é com você.',
            ! $envioLigado => 'Aprovar ou editar o texto. Com o envio desligado, aprovar só registra: nada vai para o cliente.',
            default => 'Aprovar ou editar o texto. Aprovada, '.$sai,
        };

        return ['chave' => 'para_decidir', 'rotulo' => 'Para decidir', 'detalhe' => null, 'proximo' => $proximo, 'valor' => null, 'precisa_de_voce' => true];
    }

    /**
     * O próximo passo de um recado ainda sem decisão. `envio_ligado` é a chave do tipo da pessoa.
     *
     * @param  array<string, mixed>  $mensagem
     */
    private function proximoDoRecado(array $mensagem, string $sai): string
    {
        $rotulo = ChaveDeEnvio::ROTULO_DAS_PESSOAS[(string) $mensagem['para']] ?? 'esta pessoa';

        return match (true) {
            ($mensagem['status'] ?? null) === MensagemAPessoaAcao::ESCOLHER => 'Escolher para quem vai a mensagem. Depois, aprovar ou editar o texto.',
            ($mensagem['status'] ?? null) !== 'pronto' => 'Conferir: a mensagem não ficou pronta. Deixe para depois ou recuse com motivo.',
            ! ($mensagem['envio_ligado'] ?? false) => 'Aprovar ou editar o texto. Com o envio a '.$rotulo.' desligado, aprovar só registra: nada sai.',
            default => 'Aprovar ou editar o texto. Aprovada, '.$sai,
        };
    }

    private function emPausa(int $businessId): bool
    {
        return $this->pausas[$businessId] ??= Politica::emPausa($businessId);
    }

    /**
     * @param  iterable<Tarefa>  $tarefas  da mesma empresa
     * @return array<int, array{chave: string, rotulo: string, detalhe: ?string, proximo: string, valor: ?float, precisa_de_voce: bool}>
     */
    public function estados(int $businessId, iterable $tarefas): array
    {
        $lista = [];
        foreach ($tarefas as $t) {
            if ((int) $t->business_id === $businessId) {
                $lista[] = $t;
            }
        }
        $pagos = $this->recebidoDepoisDoEnvio($businessId, $lista);
        $envioLigado = $this->chave->ligado($businessId);

        $saida = [];
        foreach ($lista as $t) {
            $saida[(int) $t->id] = $this->estado($t, $envioLigado, $pagos[(int) $t->id] ?? 0.0);
        }

        return $saida;
    }

    /** @return array{chave: string, rotulo: string, detalhe: ?string, proximo: string, valor: ?float, precisa_de_voce: bool} */
    private function estado(Tarefa $t, bool $envioLigado, float $pago): array
    {
        $e = static function (string $chave, string $rotulo, ?string $detalhe = null, ?string $proximo = null, ?float $valor = null): array {
            $proximo ??= self::NADA_A_FAZER;

            return compact('chave', 'rotulo', 'detalhe', 'proximo', 'valor') + ['precisa_de_voce' => self::precisaDeVoce($chave, $proximo)];
        };
        $explicacao = (array) $t->explicacao;

        if ($t->status === Tarefa::PARQUEADA) {
            return $e('parqueada', 'Deixada para depois', null, 'Volta a aparecer daqui a uma semana se ainda fizer sentido.');
        }
        if ($t->status === Tarefa::RECUSADA) {
            $recusa = (array) ($explicacao['recusa'] ?? []);
            $ate = $recusa['silencia_ate'] ?? null;
            $quem = $t->acao_tipo === MensagemAPessoaAcao::ACAO ? 'Esta pessoa' : 'Este cliente';
            // O efeito do motivo do não (onda C) é o próximo passo: o dono vê o que a recusa mudou.
            $efeito = isset($recusa['efeitos'][0]) && is_string($recusa['efeitos'][0]) ? $recusa['efeitos'][0] : null;

            return $e('recusada', 'Recusada', $t->motivo, match (true) {
                $ate !== null && isset($recusa['memoria_id']) => $quem.' fica sem nada do motor até '.CarbonImmutable::parse((string) $ate)->format('d/m/Y').' (já falei com ele).',
                $ate !== null => $quem.' fica sem esta ação até '.CarbonImmutable::parse((string) $ate)->format('d/m/Y').'.',
                $efeito !== null && ($recusa['tipo'] ?? null) !== 'outro' => $efeito,
                default => 'O motivo fica guardado para o motor aprender.',
            });
        }
        if ($t->status !== Tarefa::APROVADA) {
            return $e((string) $t->status, ucfirst((string) $t->status));
        }

        $exec = ExecutorDeAcoes::json($t->getAttribute('execucao'));
        $status = (string) ($exec['status'] ?? '');
        $motivo = isset($exec['motivo']) ? (string) $exec['motivo'] : null;
        $acao = $this->executor->acao((string) $t->acao_tipo);
        $aoCliente = $acao !== null && $acao->chegaAoCliente();
        $porRegra = match (true) {
            isset($explicacao['aprovada_por_degrau']) => ' Feita pelo motor: você deixou este tipo em "Faz e me avisa".',
            isset($explicacao['aprovada_por_regra']) => ' Aprovada pela sua regra de envio.',
            default => '',
        };

        if ($t->getAttribute('executada_em') === null) {
            $ate = $t->desfazer_ate;
            if ($ate !== null && $ate->isFuture()) {
                $hora = $ate->copy()->setTimezone('America/Sao_Paulo')->format('H:i');

                return $e('na_janela', 'Aprovada: dá para desfazer', 'Você pode desfazer até as '.$hora.'.', 'Mudou de ideia? Toque em Desfazer até as '.$hora.'. '.match (true) {
                    self::soAvisa($t) !== null => self::DECIDA_NA_TELA,
                    $this->emPausa((int) $t->business_id) => 'Depois disso ela espera você tirar o motor da pausa.',
                    default => 'Depois disso a ação segue sozinha.',
                });
            }
        }
        if ($acao !== null && $t->getAttribute('executada_em') === null && $this->emPausa((int) $t->business_id)) {
            return $e('em_pausa', 'Em pausa', 'O motor está em pausa na sua empresa.', 'Segue sozinha quando você tirar a pausa no topo da tela.');
        }
        if ($acao instanceof AcaoAPessoa) {
            return $this->estadoDoRecado($t, $exec, $e);
        }
        if ($t->getAttribute('executada_em') === null) {
            if ($status === 'aguardando_horario') {
                return $e('parado', 'Parado', 'Fora do horário comercial.', 'Sai sozinha no próximo horário comercial (seg a sex, 8h às 18h).');
            }
            if ($acao === null) {
                return $e('feito', 'Aprovada', null, self::soAvisa($t) !== null ? self::DECIDA_NA_TELA : 'É com você: esta ação não manda nada sozinha.');
            }
            if ($acao instanceof AprovarPagamentoAcao) {
                return $e('na_fila', 'Aprovada', null, 'O título é aprovado no Financeiro na próxima rodada. Nada é pago nem sai do banco.');
            }
            if (! $aoCliente) {
                return $e('na_fila', 'Aprovada', null, 'O rascunho é criado na próxima rodada (a cada 15 minutos).');
            }
            if (! $envioLigado) {
                return $e('parado', 'Parado', 'O envio ao cliente está desligado na sua empresa.', 'Ligue o envio ao cliente no topo da tela para a mensagem sair. Enquanto isso, nada vai para o cliente.');
            }
            if (! $this->chave->acaoNaListaDaEmpresa((string) $t->acao_tipo, (int) $t->business_id)) {
                return $e('parado', 'Parado', 'Esta ação ainda não manda mensagem ao cliente.', 'Nada vai para o cliente. Faça o contato como sempre.');
            }

            return $e('na_fila', 'Aprovada, na fila', trim('A mensagem sai na próxima rodada (a cada 15 minutos, em horário comercial).'.$porRegra), null);
        }

        if ($status === 'enviada' && $pago <= 0 && ($exec['entrega'] ?? null) === ExecutorDeAcoes::NA_FILA) {
            return $e('na_fila', 'Na fila do WhatsApp', 'A mensagem está na fila e ainda não saiu.'.$porRegra, 'Nada a fazer. Se não sair, o motivo aparece aqui.');
        }

        return match ($status) {
            'enviada' => $pago > 0
                ? $e('resolvido', 'Resolvido: entrou '.self::rs($pago), 'O cliente pagou depois da mensagem.'.$porRegra, 'Nada a fazer.', round($pago, 2))
                : $e('esperando', 'Esperando o cliente', 'Mensagem enviada'.self::quando($exec).'.'.$porRegra, $this->proximoEsperando($t)),
            'rascunho_criado' => ! empty($exec['recados'])
                ? $e('feito', 'Feito', 'Rascunho de compra criado. O pedido de cotação ao fornecedor virou um cartão para você aprovar.', 'Confira o rascunho em Compras e o cartão do fornecedor no topo da lista.')
                : $e('feito', 'Feito', 'Rascunho de compra criado.', 'Confira o rascunho em Compras antes de mandar ao fornecedor.'),
            RascunhoDoGerente::REGISTRADO => $e('feito', 'Feito', $motivo ?? 'Rascunho guardado.', match ((string) $t->acao_tipo) {
                ListaDeLigacaoAcao::ACAO => 'Passe a lista à equipe de vendas. Nada foi mandado a cliente.',
                default => 'Se concordar, mude o preço na tela de origem: o motor não muda nada.',
            }),
            'bloqueada_limite' => $e('parado', 'Parado', $motivo ?? 'O cliente já recebeu mensagem do motor há pouco.', 'Nada saiu. O motor propõe de novo depois, se ainda fizer sentido.'),
            'dispensada', 'sem_destinatario' => $e('parado', 'Parado', $motivo ?? 'Não havia o que mandar.', 'Nada saiu.'),
            'preparada_sem_envio' => $e('parado', 'Parado', $motivo ?? 'O envio estava desligado.', 'Nada saiu. A mensagem ficou guardada na tarefa.'),
            ExecutorDeAcoes::AGUARDA_APROVACAO => $e('parado', 'Parado', $motivo ?? 'A mensagem mudou depois da aprovação.', 'Nada saiu. O motor propõe de novo se ainda fizer sentido.'),
            'parada_regra_desligada' => $e('parado', 'Parado', $motivo, 'Nada saiu.'),
            AprovarPagamentoAcao::APROVADO => $e('feito', 'Feito', $motivo, 'O pagamento segue no Financeiro: nada foi pago.'),
            AprovarPagamentoAcao::NAO_APROVADO => $e('parado', 'Parado', $motivo, 'Aprove o título no Financeiro.'),
            'nao_enviada', 'sem_canal' => $e('parado', 'Parado', 'Não saiu: '.(FalhaDoEnvio::emPalavras($motivo) ?? 'falha no envio').'.', 'Faça o contato como sempre.'),
            default => $e('feito', 'Feito', $motivo, null),
        };
    }

    /**
     * Estado de um recado aprovado (fornecedor, funcionário ou parceiro).
     *
     * @param  array<string, mixed>  $exec
     * @param  \Closure(string, string, ?string=, ?string=, ?float=): array{chave: string, rotulo: string, detalhe: ?string, proximo: string, valor: ?float, precisa_de_voce: bool}  $e
     * @return array{chave: string, rotulo: string, detalhe: ?string, proximo: string, valor: ?float, precisa_de_voce: bool}
     */
    private function estadoDoRecado(Tarefa $t, array $exec, \Closure $e): array
    {
        $status = (string) ($exec['status'] ?? '');
        $motivo = isset($exec['motivo']) ? (string) $exec['motivo'] : null;
        $tipo = (string) (ExecutorDeAcoes::json($t->getAttribute('preparado'))['destinatario']['tipo'] ?? ((array) $t->explicacao)['destinatario']['tipo'] ?? '');
        $rotulo = ChaveDeEnvio::ROTULO_DAS_PESSOAS[$tipo] ?? 'esta pessoa';
        $retransmite = (string) $t->acao_tipo === RetransmitirNfeAcao::ACAO && RetransmitirNfeAcao::ligadaNaEmpresa((int) $t->business_id);

        if ($t->getAttribute('executada_em') === null && $retransmite && $status !== 'aguardando_horario') {
            // Etapa 5: com a chave, o sim retransmite a nota (ou, se o cadastro não mudou, vai o recado ao contador).
            return $e('na_fila', 'Aprovada, na fila', 'Na próxima rodada a nota sai de novo pelo NfeBrasil; se a causa da recusa ainda não mudou, vai o recado ao contador.', null);
        }
        if ($t->getAttribute('executada_em') === null) {
            if ($status === 'aguardando_horario') {
                return $e('parado', 'Parado', 'Fora do horário comercial.', 'Sai sozinha no próximo horário comercial (seg a sex, 8h às 18h).');
            }
            if (! $this->chave->estadoParaPessoa((int) $t->business_id, $tipo)['ligado']) {
                return $e('parado', 'Parado', 'O envio a '.$rotulo.' está desligado.', 'Ligue o envio a '.$rotulo.' no topo da tela para a mensagem sair. Enquanto isso, nada sai.');
            }

            return $e('na_fila', 'Aprovada, na fila', 'A mensagem sai na próxima rodada (a cada 15 minutos, em horário comercial).', null);
        }

        if ($status === 'enviada' && ($exec['entrega'] ?? null) === ExecutorDeAcoes::NA_FILA) {
            return $e('na_fila', 'Na fila do WhatsApp', 'A mensagem está na fila e ainda não saiu.', 'Nada a fazer. Se não sair, o motivo aparece aqui.');
        }

        return match ($status) {
            RetransmitirNfeAcao::NA_FILA, 'retransmitindo' => $e('na_fila', 'Retransmitindo', $motivo, 'A nota sai de novo pelo NfeBrasil em instantes.'),
            RetransmitirNfeAcao::RETRANSMITIDA => $e('feito', 'Nota retransmitida', $motivo, 'Nada a fazer.'),
            RetransmitirNfeAcao::RECUSADA_DE_NOVO, RetransmitirNfeAcao::NAO_RETRANSMITIDA => $e('parado', 'Parado', $motivo, 'Confira a nota no Fiscal.'),
            'enviada' => $e('feito', 'Mensagem enviada', 'Mensagem enviada'.self::quando($exec).'.', 'Nada a fazer. Se a pessoa responder, a resposta chega no WhatsApp da empresa.'),
            'preparada_sem_envio' => $e('parado', 'Parado', $motivo ?? 'O envio estava desligado.', 'Nada saiu. A mensagem ficou guardada na tarefa.'),
            ExecutorDeAcoes::AGUARDA_APROVACAO => $e('parado', 'Parado', $motivo ?? 'A mensagem mudou depois da aprovação.', 'Nada saiu. Peça de novo na conversa se ainda precisar.'),
            'nao_enviada', 'sem_canal' => $e('parado', 'Parado', 'Não saiu: '.(FalhaDoEnvio::emPalavras($motivo) ?? 'falha no envio').'.', 'Faça o contato como sempre.'),
            default => $e('parado', 'Parado', $motivo ?? 'Não havia o que mandar.', 'Nada saiu.'),
        };
    }

    /**
     * Quanto entrou de pagamento nos títulos de cada mensagem enviada, do dia do envio em diante.
     *
     * @param  list<Tarefa>  $tarefas
     * @return array<int, float> tarefa_id => R$
     */
    private function recebidoDepoisDoEnvio(int $businessId, array $tarefas): array
    {
        $porTitulo = [];
        foreach ($tarefas as $t) {
            if ($t->status !== Tarefa::APROVADA || $t->getAttribute('executada_em') === null) {
                continue;
            }
            if ((ExecutorDeAcoes::json($t->getAttribute('execucao'))['status'] ?? null) !== 'enviada') {
                continue;
            }
            $desde = CarbonImmutable::parse((string) $t->getAttribute('executada_em'))->toDateString();
            foreach ((array) (ExecutorDeAcoes::json($t->getAttribute('preparado'))['campos']['titulos'] ?? []) as $x) {
                $id = (int) ($x['id'] ?? 0);
                if ($id > 0) {
                    $porTitulo[$id][] = ['tarefa' => (int) $t->id, 'desde' => $desde, 'valor' => (float) ($x['valor_aberto'] ?? 0)];
                }
            }
        }
        if ($porTitulo === [] || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        $q = DB::table('fin_titulo_baixas as b')
            ->where('b.business_id', $businessId)
            ->whereIn('b.titulo_id', array_keys($porTitulo));
        if (Schema::hasColumn('fin_titulo_baixas', 'estorno_de_id')) {
            $q->leftJoin('fin_titulo_baixas as e', static function (JoinClause $j): void {
                $j->on('e.estorno_de_id', '=', 'b.id')->on('e.business_id', '=', 'b.business_id');
            })
                ->whereNull('b.estorno_de_id')
                ->whereNull('e.id');
        }
        if (Schema::hasColumn('fin_titulo_baixas', 'meio_pagamento')) {
            // A perda quita sem o cliente pagar: não conta como pagamento.
            TituloBaixa::semPerda($q, 'b.meio_pagamento');
        }
        $baixas = $q->get(['b.titulo_id', 'b.valor_baixa', 'b.data_baixa']);

        $saida = [];
        foreach ($porTitulo as $tituloId => $usos) {
            foreach ($usos as $u) {
                $soma = 0.0;
                foreach ($baixas as $b) {
                    if ((int) $b->titulo_id === $tituloId && CarbonImmutable::parse((string) $b->data_baixa)->toDateString() >= $u['desde']) {
                        $soma += (float) $b->valor_baixa;
                    }
                }
                $entrou = $u['valor'] > 0 ? min($u['valor'], $soma) : $soma;
                if ($entrou > 0) {
                    $saida[$u['tarefa']] = round(($saida[$u['tarefa']] ?? 0.0) + $entrou, 2);
                }
            }
        }

        return $saida;
    }

    /** Frase do cartão que só avisa (a decisão é na tela do módulo dono), ou null. */
    private static function soAvisa(Tarefa $t): ?string
    {
        $frase = ((array) $t->explicacao)['so_avisa'] ?? null;

        return is_string($frase) && $frase !== '' ? $frase : null;
    }

    /**
     * Quando o próximo passo é do dono. "Parado" com algo para ele fazer (ligar o envio, fazer o
     * contato, conferir o rascunho), ou ação que não manda nada sozinha. Esperando, na fila,
     * resolvido, parqueada e recusada: o motor acompanha.
     */
    private static function precisaDeVoce(string $chave, string $proximo): bool
    {
        if (in_array($chave, ['esperando', 'na_fila', 'na_janela', 'em_pausa', 'resolvido', 'parqueada', 'recusada'], true)) {
            return false;
        }

        return preg_match('/(?:^|\s)(?:Ligue|Faça|Confira)\s|^É com você/u', $proximo) === 1;
    }

    /**
     * "Esperar o cliente até dd/mm/aaaa": o dia em que o motor confere no banco se entrou
     * pagamento (data da proposta + janela de medição da fonte daquela ação).
     */
    private function proximoEsperando(Tarefa $t): string
    {
        $resposta = ' Se o cliente responder antes, a resposta é lida e vira tarefa se precisar de você.';
        $janela = $this->janelaDaAcao((string) $t->acao_tipo);
        if ($janela === null) {
            return 'Esperar o cliente. Se entrar pagamento, o cartão mostra aqui.'.$resposta;
        }
        $ate = CarbonImmutable::parse($t->ciclo_data->toDateString())->addDays($janela);
        if ($ate->lessThan(CarbonImmutable::now('America/Sao_Paulo')->startOfDay())) {
            return 'Nada a fazer: o motor confere na próxima rodada se entrou pagamento.'.$resposta;
        }

        return 'Esperar o cliente até '.$ate->format('d/m/Y').': nesse dia o motor confere no banco se entrou pagamento.'.$resposta;
    }

    private function janelaDaAcao(string $acaoTipo): ?int
    {
        if ($this->janelas === null) {
            $this->janelas = [];
            foreach ($this->fontes->todas() as $fonte) {
                $this->janelas[$fonte->acaoTipo()] = max(1, $fonte->janelaDias());
            }
        }

        return $this->janelas[$acaoTipo] ?? null;
    }

    /** @param  array<string, mixed>  $exec */
    private static function quando(array $exec): string
    {
        $em = (string) ($exec['em'] ?? '');

        return $em !== '' ? ' em '.CarbonImmutable::parse($em)->setTimezone('America/Sao_Paulo')->format('d/m \à\s H\hi') : '';
    }

    private static function rs(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
