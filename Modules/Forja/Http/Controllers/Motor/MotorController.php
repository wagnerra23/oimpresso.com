<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Contracts\Atendimento\CanalDoUsuarioWhatsapp;
use App\Contracts\Motor\HistoricoDaConversa;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\DegrauMudanca;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoAPessoa;
use Modules\Forja\Services\Motor\Acoes\AcaoDeCobranca;
use Modules\Forja\Services\Motor\Acoes\AprovarPagamentoAcao;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Forja\Services\Motor\Acoes\RascunhoDoGerente;
use Modules\Forja\Services\Motor\Acoes\RetransmitirNfeAcao;
use Modules\Forja\Services\Motor\CartaoDoTitulo;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\ResponsaveisDoMotor;
use Modules\Forja\Services\Motor\Celular\LinkDoCelular;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\ConversaLimiteExcedido;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Gerente\RotinasDoDono;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;
use Modules\Forja\Services\Motor\Memoria\MotivoDoNao;
use Modules\Forja\Services\Motor\PainelDoDono;
use Modules\Forja\Services\Motor\Recados\DestinatariosDaEmpresa;
use Modules\Forja\Services\Motor\Recados\RecadoPedidoPeloDono;
use Modules\Forja\Services\Motor\RegraDeEnvioDoDono;
use Modules\Forja\Services\Motor\RegrasDoDono;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Modules\Forja\Services\Motor\ResultadoDaSemana;
use Modules\Forja\Services\Motor\SugestoesDoDono;

/**
 * Tela do dono: as tarefas que o motor propôs hoje, com a conta de cada uma, e os
 * três botões (aprovar, parquear, recusar com motivo). ADR 0496, 0497 e 0498.
 *
 * No topo, o resumo da manhã do dia (montado por regra às 06:00); abrir a tela pelo
 * dono marca o resumo como lido. As propostas vêm numa lista só, por nota, e a tela
 * filtra por objetivo com as contagens de `objetivos`.
 *
 * Tier 0 (ADR 0093): a empresa é SEMPRE `session('user.business_id')`, e toda
 * consulta repete o filtro `business_id` além do escopo global dos models.
 * Quem decide é o dono da empresa (papel `Admin#<empresa>`) ou o superadmin.
 * Casos do grupo de controle nunca aparecem aqui — é o que mantém a medição honesta.
 *
 * Cartão de ação que fala com o cliente mostra a mensagem exata (canal, destinatário com o
 * celular mascarado, texto e hash). O dono pode editar o texto; valor e destinatário vêm do
 * banco. Aprovar manda o hash do que ele viu (sozinho ou em lote); se a mensagem mudou, nada é
 * aprovado. O dono liga e desliga o envio da empresa (`envio`), cuida das regras por cliente
 * (`nao_cobrar`, `tom`) e da regra de envio sem perguntar (ADR 0498).
 *
 * "Pergunte ao motor" (`conversar`): o dono pergunta em texto livre e o motor responde
 * por regra com os números da empresa, citando as fontes. A conversa nunca muda
 * configuração nem decide tarefa; a pergunta é dado, não instrução. A única regra que ela
 * cria é "não cobrar o João", dita pelo dono.
 *
 * Recado a fornecedor, funcionário ou parceiro (`mensagem_a_pessoa`, onda B parte 3): o mesmo cartão,
 * com "para quem" (tipo e nome), o texto livre para editar e, quando a conversa achou mais de uma
 * pessoa, a escolha (`destinatario`) antes de aprovar. Cada tipo tem a sua chave de envio na empresa
 * (`envioPessoas`), separada da do cliente e desligada até o dono ligar.
 *
 * Cartão dentro do título (`cartaoDoTitulo`): o mesmo cartão, em JSON, para um título a receber
 * da Visão Unificada do financeiro. Só leitura; as decisões continuam em `decidir`.
 * Cartões na tela do trabalho (`cartoesDoTrabalho`, onda D): o mesmo cartão, pelos ids que a gaveta da
 * venda, a ficha da OS ou o orçamento da gráfica acharam pelo contrato `CartoesDoTrabalho`.
 * O dono não precisa saber pedir: `sugestoes` traz até 4 perguntas prontas montadas por regra
 * com os dados da empresa ({@see SugestoesDoDono}); a resposta pode trazer botões (`acoes`) que
 * só levam ao cartão, a outra pergunta ou à conferência. Cada cartão traz o próximo passo
 * (`estado.proximo`) e se precisa do dono (`estado.precisa_de_voce`), para o filtro
 * "Só o que precisa de mim".
 *
 * Onda B do gerente de gabinete: aprovar ação que sai da empresa abre a janela de desfazer
 * (`desfazer`, com `desfazer`/`desfazerLote`); `degraus` diz quanto o motor faz sozinho em cada
 * tipo de tarefa (o dono sobe ou desce em `salvarDegrau`; o motor só sugere); `semana` é o
 * resultado da semana passada em uma linha, contra o grupo de controle.
 * Gerente (onda B): `trabalhos` são as tarefas do próprio gerente (trabalhando, precisa de você,
 * parado, feito) e `rotinas` os lembretes, rotinas e vigias que o dono pediu na conversa
 * ({@see GerenteController} pausa, apaga, marca feito). Decidir um cartão faz a tarefa dona dele
 * andar na hora ({@see TrabalhosDoGerente::aposDecisao}).
 */
class MotorController extends Controller
{
    protected const GUARDADA_NA_PAUSA = 'O motor está em pausa: fica guardado e segue quando você tirar a pausa.';

    public function index(Request $request): Response
    {
        return Inertia::render('Forja/Motor/Index', $this->dadosDaTela($request));
    }

    /**
     * Tudo que a tela do dono mostra. Uma montagem só para /forja/motor e para a tela única da Jana.
     * Quem não é dono recebe 403 daqui: nada disto vai para o navegador de outra pessoa.
     *
     * @return array<string, mixed>
     */
    public function dadosDaTela(Request $request): array
    {
        $businessId = $this->empresaDoDono($request);
        $chave = app(ChaveDeEnvio::class);
        $envioLigado = $chave->ligado($businessId);
        $estadoDoCartao = app(EstadoDoCartao::class);

        $propostas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            // Recado e orçamento pedidos pelo dono não têm nota (não são aposta do motor): vêm primeiro, para ele achar.
            ->orderByRaw('CASE WHEN acao_tipo IN (?, ?) THEN 0 ELSE 1 END', [MensagemAPessoaAcao::ACAO, OrcamentoPelaConversaAcao::ACAO])
            ->orderByDesc('pontuacao')
            ->orderBy('id')
            ->limit(50)
            ->get();
        // UC-JUNICA-86: com quem está cada uma (o dono segue vendo tudo; a Jana separa o que é da equipe).
        $comQuem = app(ResponsaveisDoMotor::class)->comQuemEsta($businessId, $propostas, now());
        $propostas = $propostas
            ->map(function (Tarefa $t) use ($businessId, $estadoDoCartao, $envioLigado, $comQuem): array {
                $mensagem = $this->mensagemDoCartao($businessId, $t);

                return $this->cartao($t, $mensagem, $estadoDoCartao->estadoDaProposta($t, $mensagem, $envioLigado))
                    + ['codigo' => $this->codigoDoCartao($businessId, $t, $mensagem), 'comQuem' => $comQuem[(int) $t->id] ?? null];
            })
            ->values();

        $decididasTarefas = self::decididasDaSemana($businessId);
        $estados = $estadoDoCartao->estados($businessId, $decididasTarefas);
        $decididas = $decididasTarefas
            ->map(fn (Tarefa $t) => $this->cartao($t, $this->mensagemRegistrada($t), $estados[(int) $t->id] ?? null))
            ->values();

        $ultimoSinal = Sinal::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'inadimplencia_total')
            ->orderByDesc('ciclo_data')
            ->first();
        $faturamento = Sinal::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'faturamento_30d')
            ->orderByDesc('ciclo_data')
            ->value('valor');

        $resultados = Resultado::query()->where('business_id', $businessId);
        $tratadoMedido = (clone $resultados)->where('grupo', Tarefa::GRUPO_TRATADO)->where('contou_para_peso', true);
        $controleMedido = (clone $resultados)->where('grupo', Tarefa::GRUPO_CONTROLE);

        $painel = app(PainelDoDono::class);
        $user = $request->user();
        $abertoPeloDono = $user !== null && method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId);

        return [
            'resumo'     => $painel->resumoDoDia($businessId, $abertoPeloDono),
            'objetivos'  => $painel->objetivos($businessId),
            'propostas'  => $propostas,
            'decididas'  => $decididas,
            'caixa'      => [
                'ciclo_data'    => $ultimoSinal?->ciclo_data?->toDateString(),
                'inadimplencia' => $ultimoSinal?->valor,
                'clientes'      => $ultimoSinal?->dados['clientes'] ?? null,
                'desvio'        => $ultimoSinal?->dados['desvio'] ?? null,
                'faturamento30' => $faturamento !== null ? (float) $faturamento : null,
            ],
            'aprendizado' => [
                'tratado'  => ['medidas' => (clone $tratadoMedido)->count(), 'sucessos' => (clone $tratadoMedido)->where('sucesso', true)->count(), 'recuperado' => round((float) (clone $tratadoMedido)->sum('rs_recuperado'), 2)],
                'controle' => ['medidas' => (clone $controleMedido)->count(), 'sucessos' => (clone $controleMedido)->where('sucesso', true)->count(), 'recuperado' => round((float) (clone $controleMedido)->sum('rs_recuperado'), 2)],
            ],
            'emPausa'       => Politica::emPausa($businessId),
            'envioLigado'   => $envioLigado,
            'envio'         => $this->envioParaTela($businessId, $chave),
            'envioPessoas'  => $this->envioPessoasParaTela($businessId, $chave),
            'regrasCliente' => app(RegrasDoDono::class)->lista($businessId),
            'regrasEnvio'   => app(RegraDeEnvioDoDono::class)->lista($businessId),
            'motivosRecusa' => array_map(fn (string $k, string $v) => ['chave' => $k, 'rotulo' => $v], array_keys(DecisaoDoDono::MOTIVOS), DecisaoDoDono::MOTIVOS),
            'conversa'      => $this->conversaRecente($businessId, (int) $request->user()->id),
            'sugestoes'     => app(SugestoesDoDono::class)->sugestoes($businessId),
            'relatorio'     => RelatorioMensal::paraTela(RelatorioMensal::ultimo($businessId)),
            'avisoCelular'  => $this->avisoParaTela($businessId, (int) $request->user()->id),
            'desfazer'      => $this->janelasDeDesfazer($businessId),
            // Decisão [W] 2026-12-14: valores de título que o financeiro mudou, à espera do dono.
            'valoresParaConfirmar' => $abertoPeloDono ? app(\Modules\Financeiro\Services\ValorDoTituloPeloDono::class)->abertas($businessId) : [],
            'degraus'       => app(DegrausDeConfianca::class)->paraTela($businessId),
            // ADR 0506: quem responde por cada área, só para o dono (o responsável não configura).
            'responsaveis'  => $abertoPeloDono ? app(ResponsaveisDoMotor::class)->paraTela($businessId, (int) $user->id) : null,
            'semana'        => app(ResultadoDaSemana::class)->calcular($businessId, CarbonImmutable::now('America/Sao_Paulo')),
            'trabalhos'     => app(TrabalhosDoGerente::class)->lista($businessId, CarbonImmutable::now()),
            'rotinas'       => app(RotinasDoDono::class)->lista($businessId, CarbonImmutable::now()),
            // Onda C: o que o gerente sabe do dono (MemoriaController muda).
            'memoria'       => app(MemoriaDoDono::class)->paraTela($businessId),
            'jeito'         => app(JeitoDoDono::class)->paraTela($businessId, (int) $request->user()->id),
            // Onda C: e-mail e agenda do dono (null para quem não é o dono)
            'emailEAgenda'  => app(\Modules\Forja\Services\Motor\EmailEAgenda\ConexaoDoDono::class)->paraTela($businessId, (int) $request->user()->id),
            // A agenda de hoje: a tela única mostra em Tarefas (UC-JUNICA-22). null sem agenda conectada.
            'agenda'        => app(\Modules\Forja\Services\Motor\EmailEAgenda\AgendaDoDono::class)->paraTela($businessId, \Carbon\CarbonImmutable::now()),
        ];
    }

    /**
     * As decididas dos últimos 7 dias, a última em cima. As deixadas para depois têm limite próprio: no
     * mesmo limite das aprovadas e recusadas, um dia de muitas decisões tirava a adiada da vista
     * (UC-JUNICA-96).
     *
     * Com `$de`, só o que essa pessoa decidiu nas ações dadas (a parte de quem responde por uma área).
     *
     * @param  array{user_id: int, acoes: list<string>}|null  $de
     * @return \Illuminate\Support\Collection<int, Tarefa>
     */
    protected static function decididasDaSemana(int $businessId, ?array $de = null): \Illuminate\Support\Collection
    {
        $dosStatus = static fn (array $status, int $limite) => Tarefa::query()
            ->where('business_id', $businessId)
            ->when($de !== null, fn ($q) => $q->where('decidida_por', $de['user_id'])->whereIn('acao_tipo', $de['acoes']))
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('status', $status)
            ->where('decidida_em', '>=', now()->subDays(7))
            ->orderByDesc('decidida_em')
            ->orderByDesc('id')
            ->limit($limite)
            ->get();

        return $dosStatus([Tarefa::APROVADA, Tarefa::RECUSADA], 20)
            ->concat($dosStatus([Tarefa::PARQUEADA], 50))
            ->sortBy([['decidida_em', 'desc'], ['id', 'desc']])
            ->values();
    }

    /**
     * Aprovações que ainda dá para desfazer, agrupadas: um lote vira um grupo só (desfaz inteiro).
     * Serve as duas telas do dono: esta e a do celular ({@see CelularController::tela}).
     *
     * @return list<array{lote: ?string, ate: string, tarefas: list<array{id: int, titulo: string, cliente: ?string}>}>
     */
    protected function janelasDeDesfazer(int $businessId): array
    {
        if (! DecisaoDoDono::janelaInstalada()) {
            return [];
        }
        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::APROVADA)
            ->whereNull('executada_em')
            ->whereNotNull('desfazer_ate')
            ->where('desfazer_ate', '>', now())
            ->orderBy('desfazer_ate')
            ->orderBy('id')
            ->limit(DecisaoDoDono::LIMITE_LOTE * 2)
            ->get(['id', 'titulo', 'explicacao', 'desfazer_ate', 'lote_id']);

        $grupos = [];
        foreach ($tarefas as $t) {
            $chave = $t->lote_id !== null ? 'lote:'.$t->lote_id : 'tarefa:'.$t->id;
            $grupos[$chave] ??= ['lote' => $t->lote_id, 'ate' => (string) $t->desfazer_ate?->toIso8601String(), 'tarefas' => []];
            $grupos[$chave]['tarefas'][] = ['id' => (int) $t->id, 'titulo' => (string) $t->titulo, 'cliente' => ((array) $t->explicacao)['cliente'] ?? null];
            if ((string) $t->desfazer_ate?->toIso8601String() < $grupos[$chave]['ate']) {
                $grupos[$chave]['ate'] = (string) $t->desfazer_ate?->toIso8601String();
            }
        }

        return array_values($grupos);
    }

    /**
     * O cartão vivo do motor que envolve um título a receber, para a Visão Unificada do
     * financeiro mostrar dentro do título (CartaoDoTitulo). Mesma checagem de dono da tela:
     * quem não é dono recebe 403 e o financeiro esconde o cartão. Título de outra empresa: 404.
     * `situacao`: `cartao` (proposta ou decidida, no formato do CartaoProposta), `suspeito`
     * (a conferência segura a cobrança; vai o motivo, sem cartão) ou `vazio`.
     */
    public function cartaoDoTitulo(Request $request, int $titulo, CartaoDoTitulo $servico): JsonResponse
    {
        // O dono, ou quem responde pelo financeiro (ADR 0506): é o cartão de cobrança do título.
        $businessId = $this->empresaDaArea($request, 'financeiro');
        $achado = $servico->procurar($businessId, $titulo, CarbonImmutable::now('America/Sao_Paulo')->startOfDay());
        abort_if($achado === null, 404, 'Título não encontrado.');

        $t = $achado['tarefa'];
        if ($t !== null && ! app(ResponsaveisDoMotor::class)->podeDecidir($businessId, $request->user(), $t)) {
            $t = null; // tarefa de outra área: o cartão não vai para quem não decide
        }
        $cartao = $t !== null ? $this->cartaoParaFora($businessId, $t) : null;

        return response()->json([
            'titulo_id'      => $achado['titulo_id'],
            'situacao'       => $achado['suspeito'] !== [] ? 'suspeito' : ($cartao !== null ? 'cartao' : 'vazio'),
            'cartao'         => $cartao,
            'outros_titulos' => $achado['outros_titulos'],
            'suspeito'       => $achado['suspeito'] !== [] ? [
                'motivos' => $achado['suspeito'],
                'href'    => '/forja/motor/conferencia',
            ] : null,
            'envio_ligado'   => app(ChaveDeEnvio::class)->ligado($businessId),
            'motivos_recusa' => self::motivosDeRecusa(),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** Quantos cartões uma tela do trabalho pede de uma vez. */
    public const LIMITE_CARTOES_DO_TRABALHO = 10;

    /**
     * Os cartões completos que uma tela do trabalho (a gaveta da venda e do orçamento, a ficha da OS, o
     * orçamento da gráfica) mostra para o dono decidir ali mesmo, com a mensagem exata e o hash, no mesmo
     * formato do cartão no título (onda D · UC-MOTOR-300..310). A tela já sabe QUAIS cartões são do
     * trabalho pelo contrato `App\Contracts\Motor\CartoesDoTrabalho`; aqui ela pede os ids e recebe o que
     * precisa para decidir pelo `decidir` de sempre.
     *
     * Mesma checagem de dono da tela (403 para os outros). Id de outra empresa, do grupo de controle,
     * expirado ou inexistente simplesmente não volta (nem confirma que existe). A ordem é a dos ids.
     */
    public function cartoesDoTrabalho(Request $request): JsonResponse
    {
        $businessId = $this->empresaDeQuemDecide($request);
        $responsaveis = app(ResponsaveisDoMotor::class);
        $dados = $request->validate([
            'ids'   => ['required', 'array', 'min:1', 'max:'.self::LIMITE_CARTOES_DO_TRABALHO],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $dados['ids'])));

        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('status', [Tarefa::PROPOSTA, Tarefa::APROVADA, Tarefa::PARQUEADA, Tarefa::RECUSADA])
            ->whereIn('id', $ids)
            ->get()
            ->filter(static fn (Tarefa $t): bool => (int) $t->business_id === $businessId)
            // O responsável só recebe os cartões da área dele (ADR 0506); os outros não voltam.
            ->filter(fn (Tarefa $t): bool => $responsaveis->podeDecidir($businessId, $request->user(), $t))
            ->keyBy(static fn (Tarefa $t): int => (int) $t->id);

        $cartoes = [];
        foreach ($ids as $id) {
            if (isset($tarefas[$id])) {
                $cartoes[] = $this->cartaoParaFora($businessId, $tarefas[$id]);
            }
        }

        return response()->json([
            'cartoes'        => $cartoes,
            'envio_ligado'   => app(ChaveDeEnvio::class)->ligado($businessId),
            'motivos_recusa' => self::motivosDeRecusa(),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * O cartão para uma tela de fora do motor: a proposta com a mensagem montada agora (o hash que o
     * dono aprova), ou a decidida com o texto guardado e em que pé está.
     *
     * @return array<string, mixed>
     */
    private function cartaoParaFora(int $businessId, Tarefa $t): array
    {
        if ($t->status === Tarefa::PROPOSTA) {
            return $this->cartao($t, $this->mensagemDoCartao($businessId, $t), [
                'chave'   => 'proposta',
                'rotulo'  => 'Esperando a sua decisão',
                'detalhe' => null,
                'proximo' => 'Nada vai para o cliente sem a sua aprovação.',
                'valor'   => null,
            ]);
        }
        $estados = app(EstadoDoCartao::class)->estados($businessId, [$t]);

        return $this->cartao($t, $this->mensagemRegistrada($t), $estados[(int) $t->id] ?? null);
    }

    /**
     * O que a Jana mostra a quem responde por uma área (ADR 0506, UC-JUNICA-85): só os cartões
     * para decidir das áreas dele, com o mesmo cartão e a mesma mensagem exata que o dono veria.
     * O dono e quem não responde por nada recebem `null`; sem o Jana Pro ninguém responde.
     * Empresa da sessão (Tier 0): nenhum cartão de outra empresa entra.
     *
     * @return array{areas: list<string>, propostas: list<array<string, mixed>>, decididas: list<array<string, mixed>>, motivosRecusa: list<array{chave: string, rotulo: string}>, envioLigado: bool, emPausa: bool}|null
     */
    public function dadosDoResponsavel(Request $request): ?array
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        $responsaveis = app(ResponsaveisDoMotor::class);
        if ($businessId <= 0 || $user === null || $responsaveis->ehDono($businessId, $user)) {
            return null;
        }
        $areas = $responsaveis->areasDe($businessId, (int) $user->getAuthIdentifier());
        if ($areas === []) {
            return null;
        }

        $envioLigado = app(ChaveDeEnvio::class)->ligado($businessId);
        $estadoDoCartao = app(EstadoDoCartao::class);
        $propostas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('acao_tipo', ResponsaveisDoMotor::acoesDas($areas))
            ->orderByDesc('pontuacao')
            ->orderBy('id')
            ->limit(50)
            ->get()
            // A mesma trava das rotas de decidir: o que não passa nela não aparece.
            ->filter(fn (Tarefa $t): bool => $responsaveis->podeDecidir($businessId, $user, $t))
            ->map(function (Tarefa $t) use ($businessId, $estadoDoCartao, $envioLigado): array {
                $mensagem = $this->mensagemDoCartao($businessId, $t);

                return $this->cartao($t, $mensagem, $estadoDoCartao->estadoDaProposta($t, $mensagem, $envioLigado))
                    + ['codigo' => $this->codigoDoCartao($businessId, $t, $mensagem)];
            })
            ->values()
            ->all();

        // O que ela mesma decidiu ou adiou na semana, para a lista de assuntos (UC-JUNICA-94).
        $dela = self::decididasDaSemana($businessId, ['user_id' => (int) $user->getAuthIdentifier(), 'acoes' => ResponsaveisDoMotor::acoesDas($areas)]);
        $estados = $estadoDoCartao->estados($businessId, $dela);

        return [
            'areas'          => array_map(static fn (string $a): string => ResponsaveisDoMotor::ROTULOS[$a], $areas),
            'propostas'      => $propostas,
            'decididas'      => $dela->map(fn (Tarefa $t): array => $this->cartao($t, $this->mensagemRegistrada($t), $estados[(int) $t->id] ?? null))->values()->all(),
            'motivosRecusa'  => self::motivosDeRecusa(),
            'envioLigado'    => $envioLigado,
            'emPausa'        => Politica::emPausa($businessId),
        ];
    }

    /** @return list<array{chave: string, rotulo: string}> */
    private static function motivosDeRecusa(): array
    {
        return array_map(fn (string $k, string $v) => ['chave' => $k, 'rotulo' => $v], array_keys(DecisaoDoDono::MOTIVOS), DecisaoDoDono::MOTIVOS);
    }

    /**
     * Pergunta do dono ao motor. Responde em JSON, por regra; nunca decide nem muda nada.
     * Até 500 caracteres; até 30 perguntas por hora por usuário.
     */
    public function conversar(Request $request, ConversaComDono $conversa): JsonResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'pergunta' => ['required', 'string', 'max:'.ConversaComDono::LIMITE_CARACTERES],
        ]);

        try {
            $troca = $conversa->conversar($businessId, (int) $request->user()->id, (string) $dados['pergunta']);
        } catch (ConversaLimiteExcedido $e) {
            return response()->json(['message' => $e->getMessage()], 429, ['Retry-After' => (string) max(1, $e->segundos)]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['pergunta' => [$e->getMessage()]]], 422);
        }

        return response()->json($troca);
    }

    /**
     * As últimas 10 trocas da conversa da pessoa com a Jana (uma só, UC-MOTOR-417), da mais antiga
     * para a mais nova. Os botões (`acoes`) são refeitos das fontes com o estado de agora (proposta ainda aberta, decidida na
     * semana); os botões próprios de uma resposta (ex.: "Montar cobrança") só vêm na hora.
     *
     * @return list<array<string, mixed>>
     */
    private function conversaRecente(int $businessId, int $userId): array
    {
        $trocas = app(HistoricoDaConversa::class)->ultimas($businessId, $userId, 10);
        $acoes = app(ConversaComDono::class)->acoesDasFontes($businessId, array_column($trocas, 'fontes'));

        return array_map(fn (array $troca, int $i): array => $troca + [
            'acoes'        => $acoes[$i] ?? [],
        ], $trocas, array_keys($trocas));
    }

    public function decidir(Request $request, int $tarefa, DecisaoDoDono $decisao): RedirectResponse
    {
        $businessId = $this->empresaDeQuemDecide($request);
        $aprovador = $this->aprovadorDaTarefa($request, $businessId, $tarefa);
        $dados = $request->validate([
            'decisao'        => ['required', 'in:aprovar,parquear,recusar'],
            'motivo'         => ['nullable', 'string', 'max:500'],
            'motivo_tipo'    => ['nullable', 'string', 'in:'.implode(',', array_keys(DecisaoDoDono::MOTIVOS))],
            'preparado_hash' => ['nullable', 'string', 'size:64'],
            'mensagem'       => ['nullable', 'string', 'max:'.MensagemDoDono::LIMITE_CARACTERES],
        ]);

        try {
            $t = $decisao->decidir(
                $businessId,
                $tarefa,
                $dados['decisao'],
                (int) $request->user()->id,
                $dados['motivo'] ?? null,
                $dados['preparado_hash'] ?? null,
                $dados['mensagem'] ?? null,
                $dados['motivo_tipo'] ?? null,
                aprovador: $aprovador,
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['decisao' => $e->getMessage(), 'tarefa' => (string) $tarefa]);
        }
        $this->tarefaDoGerenteAnda($businessId, [(int) $t->id]);
        if ($dados['decisao'] === 'aprovar' && (string) $t->acao_tipo === OrcamentoPelaConversaAcao::ACAO) {
            return back()->with('status', $this->orcamentoGravadoNoSim($businessId, $t, (int) $request->user()->id));
        }

        return back()->with('status', ['success' => 1, 'msg' => match ($dados['decisao']) {
            'aprovar'  => $this->textoDaAprovacao($businessId, $t),
            'parquear' => 'Parqueada. Volta a aparecer daqui a uma semana se ainda fizer sentido.',
            default    => MotivoDoNao::textoDaRecusa($t), // o que o motivo do não mudou (onda C)
        }]);
    }

    /**
     * Aprova várias de uma vez: cada item é conferido sozinho, como no cartão (o hash do que o
     * dono viu). Um que falha não derruba os outros; a tela mostra quais não foram.
     */
    public function lote(Request $request, DecisaoDoDono $decisao): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'itens'                  => ['required', 'array', 'min:1', 'max:'.DecisaoDoDono::LIMITE_LOTE],
            'itens.*.tarefa'         => ['required', 'integer', 'min:1'],
            'itens.*.preparado_hash' => ['nullable', 'string', 'size:64'],
            'itens.*.mensagem'       => ['nullable', 'string', 'max:'.MensagemDoDono::LIMITE_CARACTERES],
        ]);

        try {
            $r = $decisao->aprovarLote($businessId, array_values($dados['itens']), (int) $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['lote' => $e->getMessage()]);
        }

        $this->tarefaDoGerenteAnda($businessId, $r['aprovadas']);
        $n = count($r['aprovadas']);
        $msg = $n === 1 ? '1 aprovada.' : $n.' aprovadas.';
        if ($n > 0 && Politica::emPausa($businessId)) {
            $msg .= ' '.self::GUARDADA_NA_PAUSA;
        } elseif ($n > 0 && app(ChaveDeEnvio::class)->ligado($businessId)) {
            $msg .= ' As mensagens saem na próxima rodada, em horário comercial.';
            if (DecisaoDoDono::minutosParaDesfazer() > 0) {
                $msg .= ' Dá para desfazer o lote inteiro nos próximos '.DecisaoDoDono::minutosParaDesfazer().' minutos.';
            }
        } elseif ($n > 0) {
            $msg .= ' O envio está desligado na sua empresa: nada vai para o cliente.';
        }
        $resposta = back()->with('status', ['success' => $n > 0 ? 1 : 0, 'msg' => $r['falhas'] === [] ? $msg : $msg.' '.count($r['falhas']).' não foram: veja o motivo em cada uma.']);
        if ($r['falhas'] !== []) {
            $resposta = $resposta->withErrors(['lote' => implode("\n", array_map(fn (array $f) => 'Tarefa #'.$f['tarefa'].': '.$f['erro'], $r['falhas']))]);
        }

        return $resposta;
    }

    /** Desfaz uma aprovação ainda na janela (onda B). Fora da janela: recusado, com o motivo. */
    public function desfazer(Request $request, int $tarefa, DecisaoDoDono $decisao): RedirectResponse
    {
        $businessId = $this->empresaDeQuemDecide($request);
        $this->aprovadorDaTarefa($request, $businessId, $tarefa);
        try {
            $decisao->desfazer($businessId, $tarefa, (int) $request->user()->id);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['desfazer' => $e->getMessage(), 'tarefa' => (string) $tarefa]);
        }

        return back()->with('status', ['success' => 1, 'msg' => self::textoDoDesfeito(null)]);
    }

    /** "Você deixou para depois": traz de volta, agora, um cartão parqueado (UC-JUNICA-43). */
    public function trazerDeVolta(Request $request, int $tarefa, DecisaoDoDono $decisao): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        try {
            $decisao->trazerDeVolta($businessId, $tarefa, (int) $request->user()->id);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['trazer' => $e->getMessage(), 'tarefa' => (string) $tarefa]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Trouxe de volta. O cartão está esperando você decidir.']);
    }

    /** "Agora não" numa sugestão da Jana (UC-JUNICA-72): some para esta pessoa por uma semana. */
    public function agoraNaoSugestao(Request $request, string $chave, \Modules\Forja\Services\Motor\Gerente\SugestoesDoGerente $sugestoes): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        try {
            $sugestoes->agoraNao($businessId, (int) $request->user()->id, $chave);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['sugestao' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Tudo bem. A Jana não sugere isso de novo por uma semana.']);
    }

    /** Abriu um artefato na tela única da Jana (UC-JUNICA-54): deixa de ser novo. Outra empresa = 404. */
    public function artefatoAberto(Request $request, int $trabalho, \Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono $artefatos): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        abort_unless(\Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono::ligada($businessId), 404);
        abort_unless($artefatos->marcarAberto($businessId, $trabalho, \Carbon\CarbonImmutable::now()), 404);

        return back();
    }

    /** Corrigiu um artefato na tela única (UC-JUNICA-60): salva como versão nova. Outra empresa ou chave desligada = 404. */
    public function artefatoCorrigir(Request $request, int $trabalho, \Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono $artefatos): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        abort_unless(\Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono::corrigirLigada($businessId), 404);
        try {
            $numero = $artefatos->corrigir($businessId, $trabalho, (int) $request->user()->id, [
                'frase'   => $request->input('frase'),
                'tabelas' => $request->input('tabelas', []),
            ], \Carbon\CarbonImmutable::now());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['artefato' => $e->getMessage()]);
        }
        abort_if($numero === null, 404);

        return back()->with('status', ['success' => 1, 'msg' => $numero === 0 ? 'Nada mudou.' : "Salvei como versão {$numero}. A anterior continua em Versões."]);
    }

    /** Pediu uma mudança num artefato (UC-JUNICA-61): vira tarefa da Jana. Outra empresa, chave desligada ou IA fora = 404. */
    public function artefatoMudanca(Request $request, int $trabalho, \Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente $trabalhos): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        abort_unless(\Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono::mudancaLigada($businessId) && \Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\IaDoTrabalhador::ligada(), 404);
        $artefato = \Modules\Forja\Entities\Motor\Trabalho::query()->where('business_id', $businessId)->whereKey($trabalho)
            ->whereIn('tipo', \Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono::TIPOS)->where('estado', \Modules\Forja\Entities\Motor\Trabalho::FEITO)->first();
        abort_if($artefato === null, 404);
        $pedido = trim((string) $request->input('pedido', ''));
        if (mb_strlen($pedido) < 3 || mb_strlen($pedido) > 500) {
            return back()->withErrors(['mudanca' => 'Escreva o que mudar, em até 500 letras.']);
        }
        $r = $trabalhos->criarMudancaDeArtefato($businessId, (int) $request->user()->id, (int) $artefato->id, (string) $artefato->titulo, $pedido);

        return back()->with('status', ['success' => 1, 'msg' => $r['status'] === 'ja_existe'
            ? 'Já estou mudando este arquivo. Aviso quando ficar pronto.'
            : 'Vou mudar o arquivo e aviso quando ficar pronto.']);
    }

    /** Desfaz a aprovação em lote inteira, enquanto todos os cartões dela estão na janela. */
    public function desfazerLote(Request $request, string $lote, DecisaoDoDono $decisao): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        try {
            $ids = $decisao->desfazerLote($businessId, $lote, (int) $request->user()->id);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['desfazer' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => self::textoDoDesfeito(count($ids))]);
    }

    /** A frase de sucesso do desfazer, igual no computador e no celular. `null` = um cartão sozinho. */
    protected static function textoDoDesfeito(?int $doLote): string
    {
        if ($doLote === null) {
            return 'Desfeito. O cartão voltou para você decidir; nada saiu.';
        }

        return ($doLote === 1 ? 'Desfeito: 1 cartão voltou' : 'Desfeito: '.$doLote.' cartões voltaram').' para você decidir. Nada saiu.';
    }

    /**
     * O dono muda o degrau de confiança de um tipo de tarefa (onda B). Só o dono sobe o degrau;
     * o motor nunca sobe sozinho. "Faz e me avisa" em ação que manda mensagem continua presa à
     * chave de envio da empresa (ADR 0497) e aos limites de "Mandar sem me perguntar".
     */
    public function salvarDegrau(Request $request, DegrausDeConfianca $degraus): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'acao'   => ['required', 'string', 'max:40', 'in:'.implode(',', $degraus->tipos())],
            'degrau' => ['required', 'string', 'in:'.implode(',', Degrau::ORDEM)],
        ]);

        try {
            $degraus->mudar($businessId, $dados['acao'], $dados['degrau'], (int) $request->user()->id, DegrauMudanca::TELA);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['degrau' => $e->getMessage(), 'acao' => $dados['acao']]);
        }

        return back()->with('status', ['success' => 1, 'msg' => '"'.DegrausDeConfianca::rotulo($dados['acao']).'" agora: '.Degrau::ROTULOS[$dados['degrau']].'.']);
    }

    /** "Agora não" na sugestão de subir o degrau: ela some até juntar novas aprovações. */
    public function dispensarSugestaoDegrau(Request $request, DegrausDeConfianca $degraus): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate(['acao' => ['required', 'string', 'max:40', 'in:'.implode(',', $degraus->tipos())]]);
        try {
            $degraus->dispensarSugestao($businessId, $dados['acao'], (int) $request->user()->id);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['degrau' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Combinado. O motor só sugere de novo depois de mais aprovações.']);
    }

    /**
     * Pausa geral do motor na empresa. Em pausa nada novo é sugerido e nada sai, nem o já aprovado
     * (quem segura é o ExecutorDeAcoes e a RegraDeEnvioDoDono); tirar a pausa faz tudo seguir.
     */
    public function pausa(Request $request): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $pausado = (bool) $request->validate(['pausado' => ['required', 'boolean']])['pausado'];

        Politica::query()->updateOrCreate(['business_id' => $businessId], ['ligado' => ! $pausado]);
        Log::info('forja.motor.pausa.alterada', ['business_id' => $businessId, 'user_id' => (int) $request->user()->id, 'pausado' => $pausado]);

        return back()->with('status', ['success' => 1, 'msg' => $pausado
            ? 'Motor em pausa. Nada sai, nem o que você já aprovou, até você tirar a pausa.'
            : 'Motor de volta. O que estava aprovado segue na próxima rodada.']);
    }

    /** Liga ou desliga o envio de mensagens ao cliente da empresa (chave da empresa, ADR 0497). */
    public function envio(Request $request, ChaveDeEnvio $chave): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate(['ligado' => ['required', 'boolean']]);
        $ligado = (bool) $dados['ligado'];

        Politica::query()->updateOrCreate(['business_id' => $businessId], ['envio_cliente' => $ligado]);
        Log::info('forja.motor.envio.alterado', ['business_id' => $businessId, 'user_id' => (int) $request->user()->id, 'ligado' => $ligado]);

        if (! $ligado) {
            $msg = 'Envio desligado. Nada mais vai para o cliente; o que você aprovar fica só registrado.';
        } elseif (! $chave->sistemaLigado()) {
            $msg = 'Ligado na sua empresa, mas o envio está desligado no sistema: por enquanto nada vai para o cliente.';
        } else {
            $msg = 'Envio ligado. A mensagem que você aprovar sai para o cliente, em '.$this->horarioEmPalavras().', no máximo 1 por cliente a cada '.ExecutorDeAcoes::intervaloHoras().' h.';
        }

        return back()->with('status', ['success' => 1, 'msg' => $msg]);
    }

    /**
     * Liga ou desliga o envio de recados a fornecedores, funcionários ou parceiros (uma chave por
     * tipo na política da empresa, separada da do cliente; desligada até o dono ligar).
     */
    public function envioPessoas(Request $request, ChaveDeEnvio $chave): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'tipo'   => ['required', 'string', 'in:'.implode(',', array_keys(ChaveDeEnvio::COLUNA_DA_PESSOA))],
            'ligado' => ['required', 'boolean'],
        ]);
        $tipo = (string) $dados['tipo'];
        $ligado = (bool) $dados['ligado'];
        $rotulo = ChaveDeEnvio::ROTULO_DAS_PESSOAS[$tipo];

        Politica::query()->updateOrCreate(['business_id' => $businessId], [ChaveDeEnvio::COLUNA_DA_PESSOA[$tipo] => $ligado]);
        Log::info('forja.motor.envio_pessoas.alterado', ['business_id' => $businessId, 'user_id' => (int) $request->user()->id, 'tipo' => $tipo, 'ligado' => $ligado]);

        if (! $ligado) {
            $msg = 'Envio a '.$rotulo.' desligado. O que você aprovar fica só registrado.';
        } elseif (! $chave->sistemaPessoasLigado()) {
            $msg = 'Ligado na sua empresa, mas o envio a '.$rotulo.' está desligado no sistema: por enquanto nada sai.';
        } else {
            $msg = 'Envio a '.$rotulo.' ligado. A mensagem que você aprovar sai pelo WhatsApp da empresa, em '.$this->horarioEmPalavras().'.';
        }

        return back()->with('status', ['success' => 1, 'msg' => $msg]);
    }

    /**
     * O dono escolhe no cartão para quem vai o recado, quando a conversa achou mais de uma pessoa.
     * A pessoa precisa ser uma das opções do cartão e continuar no cadastro da empresa.
     */
    public function escolherDestinatario(Request $request, int $tarefa, RecadoPedidoPeloDono $recados): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'tipo'      => ['required', 'string', 'in:'.implode(',', DestinatariosDaEmpresa::TIPOS)],
            'pessoa_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $t = $recados->escolher($businessId, $tarefa, (string) $dados['tipo'], (int) $dados['pessoa_id']);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['decisao' => $e->getMessage(), 'tarefa' => (string) $tarefa]);
        }

        $nome = (string) (((array) $t->explicacao)['destinatario']['nome'] ?? '');

        return back()->with('status', ['success' => 1, 'msg' => 'Pronto: a mensagem vai para '.$nome.'. Confira o texto e aprove no cartão.']);
    }

    /**
     * O recado aprovado não saiu: "Usar outro contato" no registro da conversa devolve à fila um cartão
     * novo para outra pessoa das opções (UC-JUNICA-79). Nada é aprovado nem enviado aqui.
     */
    public function outroContato(Request $request, int $tarefa, RecadoPedidoPeloDono $recados): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        try {
            $t = $recados->outroContato($businessId, $tarefa, \Carbon\CarbonImmutable::now());
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['decisao' => $e->getMessage(), 'tarefa' => (string) $tarefa]);
        }
        Log::info('forja.motor.recado.outro_contato', ['business_id' => $businessId, 'user_id' => (int) $request->user()->id, 'tarefa_id' => $tarefa, 'nova_id' => (int) $t->id]);
        $nome = (string) (((array) $t->explicacao)['destinatario']['nome'] ?? '');

        return back()->with('status', ['success' => 1, 'msg' => 'Voltou para a sua fila: a mensagem vai para '.$nome.'. Confira o texto e aprove.']);
    }

    /**
     * "Avisos no meu WhatsApp" (US-FORJA-014): liga ou desliga, na política da empresa
     * (`resumo_whatsapp`, false por padrão), e guarda a hora do resumo da manhã (`hora_resumo`).
     * Ligar já separa o celular do dono dos números de cliente (fora da caixa e do robô) e diz na
     * hora o que falta, como "o celular do dono precisa ser diferente do número do canal".
     */
    public function avisoCelular(Request $request): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'ligado' => ['required', 'boolean'],
            'hora'   => ['nullable', 'string', 'in:'.implode(',', AvisoAoDonoNoCelular::horariosDoResumo())],
        ]);
        $ligado = (bool) $dados['ligado'];
        $campos = ['resumo_whatsapp' => $ligado];
        if (isset($dados['hora']) && $dados['hora'] !== '') {
            $campos['hora_resumo'] = (string) $dados['hora'];
        }

        Politica::query()->updateOrCreate(['business_id' => $businessId], $campos);
        Log::info('forja.motor.aviso_celular.alterado', ['business_id' => $businessId, 'user_id' => (int) $request->user()->id, 'ligado' => $ligado, 'hora' => $campos['hora_resumo'] ?? null]);

        if (! $ligado) {
            return back()->with('status', ['success' => 1, 'msg' => 'Avisos no WhatsApp desligados.']);
        }
        if (! AvisoAoDonoNoCelular::sistemaLigado()) {
            return back()->with('status', ['success' => 1, 'msg' => 'Ligado na sua empresa, mas os avisos no WhatsApp estão desligados no sistema: por enquanto nada é mandado.']);
        }
        $dono = app(DonoDaEmpresa::class)->doNegocio($businessId);
        $canal = $dono !== null ? app(CanalDoUsuarioWhatsapp::class)->reservar($businessId, $dono) : ['pronto' => false, 'motivo' => 'nao_e_o_dono'];
        if (! $canal['pronto']) {
            return back()->withErrors(['aviso_celular' => 'Ligado, mas nada vai sair ainda: '.self::motivoDoCanal($canal['motivo']).'.']);
        }
        $guardada = Politica::query()->where('business_id', $businessId)->value('hora_resumo');
        $hora = AvisoAoDonoNoCelular::horaDoResumo(is_string($guardada) ? $guardada : null);

        return back()->with('status', ['success' => 1, 'msg' => 'Avisos no WhatsApp ligados. O resumo chega às '.$hora.' e, das 9h às 22h, um aviso a cada 3 horas só quando surgir algo urgente.']);
    }

    /**
     * O dono confirma o celular que a tela já mostrou (US-FORJA-014): nada de formulário. Só o próprio
     * dono confirma o celular dele; o canal guarda no cadastro só quando ainda não há celular que
     * sirva e reserva o número como interno da empresa.
     */
    public function confirmarCelular(Request $request): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate(['celular' => ['required', 'string', 'max:30']]);
        $userId = (int) $request->user()->id;
        $dono = app(DonoDaEmpresa::class)->doNegocio($businessId);
        if ($dono === null || $dono !== $userId) {
            return back()->withErrors(['aviso_celular' => 'Só o dono cadastrado na empresa confirma o celular dele.']);
        }

        $r = app(CanalDoUsuarioWhatsapp::class)->confirmarCelular($businessId, $userId, (string) $dados['celular']);
        Log::info('forja.motor.aviso_celular.celular_confirmado', ['business_id' => $businessId, 'user_id' => $userId, 'pronto' => $r['pronto'], 'motivo' => $r['motivo']]);
        if (! $r['pronto']) {
            return back()->withErrors(['aviso_celular' => 'Nada vai sair ainda: '.self::motivoDoCanal($r['motivo']).'.']);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Celular confirmado. Os avisos do motor chegam nele pelo WhatsApp da empresa.']);
    }

    /** Celular para mostrar ao dono: (48) 99999-1234 quando é do Brasil; senão, como veio. */
    public static function celularParaTela(string $numero): string
    {
        $d = preg_replace('/\D+/', '', $numero) ?? '';
        if (strlen($d) === 13 && str_starts_with($d, '55')) {
            $d = substr($d, 2);
        }
        if (strlen($d) === 11) {
            return '('.substr($d, 0, 2).') '.substr($d, 2, 5).'-'.substr($d, 7);
        }

        return trim($numero);
    }

    /** O que falta para o aviso sair, em palavras para o dono. */
    public static function motivoDoCanal(?string $motivo): string
    {
        return match ($motivo) {
            'mesmo_numero_do_canal' => 'o celular do dono precisa ser diferente do número do canal',
            'sem_celular'           => 'confirme o seu celular aqui embaixo',
            'celular_invalido'      => 'esse número não parece um celular; confira os dígitos com o DDD',
            'sem_canal'             => 'conecte um número de WhatsApp da empresa como canal de saída padrão',
            'nao_e_o_dono'          => 'o aviso vai só para o dono cadastrado na empresa',
            'so_log'                => 'o WhatsApp não está ativo nesta instalação',
            default                 => 'o canal de WhatsApp não está pronto',
        };
    }

    /** @return array<string, mixed> */
    private function avisoParaTela(int $businessId, int $quemVe): array
    {
        $politica = Politica::query()->where('business_id', $businessId)->first(['resumo_whatsapp', 'hora_resumo']);
        $ligado = (bool) ($politica?->resumo_whatsapp ?? false);
        $canal = null;
        $celular = null;
        if ($ligado) {
            $dono = app(DonoDaEmpresa::class)->doNegocio($businessId);
            $contrato = app(CanalDoUsuarioWhatsapp::class);
            $situacao = $dono !== null ? $contrato->situacao($businessId, $dono) : ['pronto' => false, 'motivo' => 'nao_e_o_dono'];
            $canal = $situacao['pronto'] ? null : self::motivoDoCanal($situacao['motivo']);
            // Falta o celular: a tela já traz o que o sistema conhece do dono; ele só confirma.
            if ($dono !== null && in_array($situacao['motivo'], ['sem_celular', 'mesmo_numero_do_canal'], true)) {
                $sugerido = $contrato->celularSugerido($businessId, $dono);
                $celular = [
                    'valor'     => $sugerido,
                    'tela'      => $sugerido !== null ? self::celularParaTela($sugerido) : null,
                    'confirma'  => $dono === $quemVe,
                ];
            }
        }

        return [
            'empresa'   => $ligado,
            'sistema'   => AvisoAoDonoNoCelular::sistemaLigado(),
            'horas'     => LinkDoCelular::horas(),
            'hora'      => AvisoAoDonoNoCelular::horaDoResumo($politica?->hora_resumo),
            'horarios'  => AvisoAoDonoNoCelular::horariosDoResumo(),
            'problema'  => $canal,
            'celular'   => $celular,
        ];
    }

    /** Regra do dono para um cliente: não cobrar, ou o tom da mensagem (padrão = sem regra de tom). */
    public function salvarRegraCliente(Request $request, RegrasDoDono $regras): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'contato_id' => ['required', 'integer', 'min:1'],
            'tipo'       => ['required', 'in:nao_cobrar,tom'],
            'valor'      => ['nullable', 'in:formal,amigavel,padrao'],
        ]);

        try {
            if ($dados['tipo'] === 'tom' && ($dados['valor'] ?? 'padrao') === 'padrao') {
                $regras->tirarTom($businessId, (int) $dados['contato_id']);
                $msg = 'Tom padrão para este cliente.';
            } else {
                $regras->salvar($businessId, (int) $dados['contato_id'], $dados['tipo'], $dados['valor'] ?? null, (int) $request->user()->id);
                $msg = $dados['tipo'] === 'tom'
                    ? 'Tom guardado. As próximas mensagens a este cliente saem assim; confira o texto antes de aprovar.'
                    : 'Pronto: o motor não propõe nem manda cobrança a este cliente.';
            }
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['regra' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => $msg]);
    }

    public function removerRegraCliente(Request $request, int $regra, RegrasDoDono $regras): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $regras->remover($businessId, $regra); // outra empresa = 404 (regra não encontrada)

        return back()->with('status', ['success' => 1, 'msg' => 'Regra removida.']);
    }

    /**
     * Regra de envio sem perguntar, dentro dos limites do dono (ADR 0498). Desde a onda B é o
     * degrau "faz e me avisa" do tipo, com os limites. Desligar = volta a "eu aprovo cada um".
     */
    public function salvarRegraEnvio(Request $request, RegraDeEnvioDoDono $regraDeEnvio): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'acao'              => ['required', 'string', 'in:'.implode(',', ChaveDeEnvio::acoesDaLista())],
            'limite_valor'      => ['required', 'numeric', 'min:0.01', 'max:'.RegraDeEnvioDoDono::LIMITE_MAXIMO],
            'min_titulos_pagos' => ['required', 'integer', 'min:'.RegraDeEnvioDoDono::minimoTitulosPagos(), 'max:100'],
            'ativo'             => ['required', 'boolean'],
        ]);

        try {
            $regra = $regraDeEnvio->salvar($businessId, $dados['acao'], (float) $dados['limite_valor'], (int) $dados['min_titulos_pagos'], (bool) $dados['ativo'], (int) $request->user()->id);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['regra_envio' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => $regra->degrau === Degrau::AVISA
            ? 'Regra ligada. O motor manda sozinho só o que cabe nos seus limites; o resto continua esperando você.'
            : 'Regra desligada. Toda mensagem volta a esperar a sua aprovação.']);
    }

    /**
     * Depois da decisão: a tarefa do gerente dona do cartão anda na hora, e reposição aprovada vira
     * tarefa. Falha aqui não desfaz a decisão (a rodada de 15 min recupera).
     *
     * @param  list<int>  $tarefaIds
     */
    private function tarefaDoGerenteAnda(int $businessId, array $tarefaIds): void
    {
        try {
            app(TrabalhosDoGerente::class)->aposDecisao($businessId, $tarefaIds, CarbonImmutable::now());
        } catch (\Throwable $e) {
            Log::warning('forja.motor.gerente.apos_decisao_falhou', ['business_id' => $businessId, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * Quem responde por cada área (ADR 0506). Só o dono vê e muda; `user_id` vazio devolve a área ao dono.
     */
    public function responsaveis(Request $request, ResponsaveisDoMotor $responsaveis): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'area'    => ['required', 'string', 'in:'.implode(',', array_keys(ResponsaveisDoMotor::ROTULOS))],
            'user_id' => ['nullable', 'integer', 'min:1'],
        ]);
        try {
            $responsaveis->definir($businessId, $dados['area'], isset($dados['user_id']) ? (int) $dados['user_id'] : null, (int) $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['responsavel' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => isset($dados['user_id'])
            ? ResponsaveisDoMotor::ROTULOS[$dados['area']].': as tarefas dessa área vão para a pessoa escolhida. Você continua vendo tudo.'
            : ResponsaveisDoMotor::ROTULOS[$dados['area']].': as tarefas dessa área voltam para você.']);
    }

    /**
     * "Decidir eu mesmo" (UC-JUNICA-86): o dono tira da pessoa da área uma tarefa que ainda espera
     * decisão. Ela some da lista e do aviso dessa pessoa, e o caminho de decidir dela passa a dar 403.
     * Só o dono; tarefa de outra empresa ou já decidida não muda nada. Pegar de novo não muda a hora.
     */
    public function pegar(Request $request, int $tarefa): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        Tarefa::query()
            ->where('business_id', $businessId)
            ->where('id', $tarefa)
            ->where('status', Tarefa::PROPOSTA)
            ->whereNull('com_o_dono_em')
            ->update(['com_o_dono_em' => now()]);

        return back();
    }

    /** Empresa da sessão, para o dono ou para quem responde por alguma área (ADR 0506). */
    private function empresaDeQuemDecide(Request $request): int
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(app(ResponsaveisDoMotor::class)->veCartoes($businessId, $request->user()), 403, 'Só o dono da empresa, ou quem ele escolheu para a área, decide as tarefas do motor.');

        return $businessId;
    }

    /** Empresa da sessão, para o dono ou para quem responde por esta área. */
    private function empresaDaArea(Request $request, string $area): int
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $responsaveis = app(ResponsaveisDoMotor::class);
        $user = $request->user();
        $pode = $responsaveis->ehDono($businessId, $user)
            || ($user !== null && in_array($area, $responsaveis->areasDe($businessId, (int) $user->getAuthIdentifier()), true));
        abort_unless($pode, 403, 'Só o dono da empresa, ou quem ele escolheu para a área, decide as tarefas do motor.');

        return $businessId;
    }

    /**
     * Confere que quem pede decide esta tarefa e diz em que papel: o dono, ou o responsável da área.
     * Tarefa que não existe nesta empresa segue para o serviço, que responde como sempre.
     */
    private function aprovadorDaTarefa(Request $request, int $businessId, int $tarefaId): string
    {
        $responsaveis = app(ResponsaveisDoMotor::class);
        if ($responsaveis->ehDono($businessId, $request->user())) {
            return DecisaoDoDono::APROVADOR_DONO;
        }
        $t = Tarefa::query()->where('business_id', $businessId)->find($tarefaId);
        abort_if($t !== null && ! $responsaveis->podeDecidir($businessId, $request->user(), $t), 403, 'Esta tarefa é de outra área.');

        return DecisaoDoDono::APROVADOR_RESPONSAVEL;
    }

    /** Empresa da sessão, e só para o dono dela (ou superadmin). */
    private function empresaDoDono(Request $request): int
    {
        abort_unless($this->podeDecidir($request), 403, 'Só o dono da empresa decide as tarefas do motor.');

        return (int) $request->session()->get('user.business_id');
    }

    /** É o dono da empresa da sessão (ou superadmin)? Uma regra só para abrir a tela e para decidir. */
    public function podeDecidir(Request $request): bool
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        if ($businessId <= 0 || $user === null) {
            return false;
        }

        return (method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId)) || $user->can('superadmin');
    }

    /**
     * @param  array<string, mixed>|null  $mensagem
     * @param  array<string, mixed>|null  $estado
     * @return array<string, mixed>
     */
    protected function cartao(Tarefa $t, ?array $mensagem = null, ?array $estado = null): array
    {
        $e = (array) $t->explicacao;

        return [
            'id'          => $t->id,
            'titulo'      => $t->titulo,
            'objetivo'    => $t->objetivo,
            'acao'        => $t->acao_tipo,
            'cliente'     => $e['cliente'] ?? null,
            'cliente_id'  => isset($e['cliente_id']) ? (int) $e['cliente_id'] : null,
            'rs_em_jogo'  => $t->rs_em_jogo,
            'chance'      => $t->chance,
            'urgencia'    => $t->urgencia,
            'minutos'     => $t->minutos_dono,
            'pontuacao'   => $t->pontuacao,
            'aviso'       => $t->aviso,
            'status'      => $t->status,
            'motivo'      => $t->motivo,
            'ciclo_data'  => $t->ciclo_data?->toDateString(),
            // Quando o cartão chegou: a lista de assuntos da Jana é por ordem de chegada (UC-JUNICA-95).
            'chegou_em'   => $t->created_at?->toIso8601String(),
            'decidida_em' => $t->decidida_em?->toIso8601String(),
            'desfazer_ate' => $t->desfazer_ate?->isFuture() === true ? $t->desfazer_ate->toIso8601String() : null,
            'lote_id'     => $t->lote_id,
            'conta'       => $e['conta'] ?? null,
            'mensagem'    => $mensagem,
            'estado'      => $estado,
            // Envio aprovado que não saiu, para a conversa da Jana (UC-JUNICA-79). Null quando saiu ou não foi.
            'falha_envio' => app(\Modules\Forja\Services\Motor\FalhaDoEnvio::class)->para((int) $t->business_id, $t),
            // Recado que voltou à fila com outro contato: o id da tarefa que não saiu.
            'reabre'      => isset($e['reabre_tarefa']) ? (int) $e['reabre_tarefa'] : null,
            // Onda E: a tela do módulo dono onde o dono faz o que o cartão propõe (null = sem tela).
            'tela'        => \Modules\Forja\Services\Motor\TelaDoCartao::para((string) $t->acao_tipo, $e),
            'ligadas'     => \Modules\Forja\Services\Motor\TelaDoCartao::ligadas($e),
            'detalhe'     => [
                'quantidade'        => $e['quantidade'] ?? null,
                'maior_atraso_dias' => $e['maior_atraso_dias'] ?? null,
                'faixa'             => $e['faixa'] ?? null,
                'fonte_chance'      => $e['fonte_chance'] ?? null,
                'historico'         => $e['historico'] ?? null,
            ],
        ];
    }

    /**
     * O código curto do cartão para o WhatsApp do dono ("Responda ABC4 no WhatsApp para aprovar"), preso
     * ao texto que esta tela mostra (o hash da mensagem, quando há). Null quando os avisos no WhatsApp
     * estão desligados na empresa ou o código não pôde ser montado: a tela segue sem ele.
     *
     * @param  array<string, mixed>|null  $mensagem  o que {@see mensagemDoCartao} devolveu
     * @return array{codigo: string, so_link: bool, expira_em: string}|null
     */
    protected function codigoDoCartao(int $businessId, Tarefa $t, ?array $mensagem): ?array
    {
        if (! \Modules\Forja\Services\Motor\Celular\CodigoDoCartao::ligado()) {
            return null;
        }
        if (($mensagem['status'] ?? null) === 'erro') {
            return null; // a mensagem não montou: sem texto visto, sem código
        }
        $hash = isset($mensagem['hash']) && is_string($mensagem['hash']) && $mensagem['hash'] !== '' ? $mensagem['hash'] : null;
        try {
            return app(\Modules\Forja\Services\Motor\Celular\CodigoDoCartao::class)->paraCartao($businessId, $t, $hash);
        } catch (\Throwable $ex) {
            Log::warning('forja.motor.cartao.codigo_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $ex->getMessage()]);

            return null;
        }
    }

    /**
     * A mensagem exata que sairia, montada agora com os dados do banco (proposta de ação ao
     * cliente). Celular só com os 4 últimos dígitos. Ação interna = null.
     *
     * @return array<string, mixed>|null
     */
    protected function mensagemDoCartao(int $businessId, Tarefa $t): ?array
    {
        $acao = app(ExecutorDeAcoes::class)->acao((string) $t->acao_tipo);
        if ($acao instanceof RascunhoDoGerente || $acao instanceof OrcamentoPelaConversaAcao) {
            return $this->rascunhoDoCartao($businessId, $t, $acao);
        }
        if (! ExecutorDeAcoes::mandaMensagem($acao)) {
            return null;
        }
        if ($acao instanceof AcaoAPessoa) {
            return $this->mensagemDoRecado($businessId, $t, $acao);
        }
        try {
            $p = $acao->preparar($businessId, $t);
        } catch (\Throwable $ex) {
            Log::warning('forja.motor.cartao.preparar_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $ex->getMessage()]);

            return ['status' => 'erro', 'motivo' => 'Não deu para montar a mensagem agora. Tente abrir a tela de novo.'];
        }
        if (($p['status'] ?? null) !== 'pronto') {
            return ['status' => (string) ($p['status'] ?? 'dispensada'), 'motivo' => $p['motivo'] ?? null];
        }
        $chave = app(ChaveDeEnvio::class);
        $texto = (string) $p['mensagem'];

        return [
            'status'       => 'pronto',
            'canal'        => 'WhatsApp',
            'destinatario' => self::destinatario((array) ($p['destinatario'] ?? [])),
            'texto'        => $texto,
            'hash'         => (string) $p['hash'],
            'marca_link'   => str_contains($texto, AcaoDeCobranca::MARCA_LINK) ? AcaoDeCobranca::MARCA_LINK : null,
            'valores'      => MensagemDoDono::valores($texto),
            'tom'          => (string) ($p['campos']['tom'] ?? 'padrao'),
            'na_lista'     => $chave->acaoNaListaDaEmpresa((string) $t->acao_tipo, $businessId),
            'limite'       => MensagemDoDono::LIMITE_CARACTERES,
            'jeito'        => (array) ($p['jeito'] ?? []),
        ];
    }

    /**
     * O cartão do recado a fornecedor, funcionário ou parceiro: para quem, o texto livre e a chave do
     * tipo; ou a escolha da pessoa, quando a conversa achou mais de uma.
     *
     * @return array<string, mixed>
     */
    private function mensagemDoRecado(int $businessId, Tarefa $t, AcaoAPessoa $acao): array
    {
        $chave = app(ChaveDeEnvio::class);
        try {
            $p = $acao->preparar($businessId, $t);
        } catch (\Throwable $ex) {
            Log::warning('forja.motor.cartao.preparar_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $ex->getMessage()]);

            return ['status' => 'erro', 'motivo' => 'Não deu para montar a mensagem agora. Tente abrir a tela de novo.', 'para' => null];
        }
        $status = (string) ($p['status'] ?? 'dispensada');
        if ($status === MensagemAPessoaAcao::ESCOLHER) {
            return ['status' => $status, 'motivo' => $p['motivo'] ?? null, 'para' => null, 'candidatos' => $p['candidatos'] ?? [], 'livre' => true];
        }
        $tipo = (string) ($p['destinatario']['tipo'] ?? (((array) $t->explicacao)['destinatario']['tipo'] ?? ''));
        if ($status !== 'pronto') {
            return ['status' => $status, 'motivo' => $p['motivo'] ?? null, 'para' => $tipo !== '' ? $tipo : null, 'livre' => true];
        }

        // Recado pedido na conversa: texto todo do dono. Recado que nasce de uma fonte (onda D): os
        // valores e as datas vêm do sistema e não mudam na edição.
        $livre = (bool) ($p['texto_livre'] ?? true);
        $papel = (string) ($p['destinatario']['papel'] ?? '');
        // Recado que já teve mais de uma pessoa possível: as opções seguem no cartão, para o dono trocar
        // o contato antes de aprovar (UC-MOTOR-464). Só as que continuam no cadastro desta empresa.
        $exp = (array) $t->explicacao;
        $candidatos = app(DestinatariosDaEmpresa::class)->confirmar($businessId, (array) ($exp['candidatos'] ?? []));

        return [
            'status'       => 'pronto',
            'canal'        => 'WhatsApp',
            'destinatario' => self::destinatario((array) ($p['destinatario'] ?? [])),
            'texto'        => (string) $p['mensagem'],
            'hash'         => (string) $p['hash'],
            'marca_link'   => null,
            'valores'      => $livre ? [] : MensagemDoDono::valores((string) $p['mensagem']),
            'tom'          => 'padrao',
            'na_lista'     => true, // recado não tem lista de ações: vale a chave do tipo
            'limite'       => MensagemDoDono::LIMITE_CARACTERES,
            'para'         => $tipo,
            'para_rotulo'  => $papel !== '' ? $papel : (DestinatariosDaEmpresa::ROTULOS[$tipo] ?? $tipo),
            'envio_ligado' => $chave->pessoaLigada($businessId, $tipo),
            'livre'        => $livre,
            'redigido_por' => (string) ($p['campos']['redigido_por'] ?? 'regra'),
            'jeito'        => (array) ($p['jeito'] ?? []),
            'candidatos'   => count($candidatos) > 1 ? $candidatos : [],
            // Quem está no cartão agora, para a escolha "Quem recebe" marcar a pessoa certa (UC-JUNICA-46).
            'escolhido'    => isset($exp['destinatario']['tipo'], $exp['destinatario']['id']) ? $exp['destinatario']['tipo'].':'.(int) $exp['destinatario']['id'] : null,
        ];
    }

    /**
     * O rascunho interno da onda D (proposta de preço, lista de ligação), exato, só para ler: nada sai
     * da empresa e o texto não se edita. O hash vai na aprovação para prender o que o dono viu.
     *
     * @return array<string, mixed>
     */
    private function rascunhoDoCartao(int $businessId, Tarefa $t, RascunhoDoGerente|OrcamentoPelaConversaAcao $acao): array
    {
        try {
            $p = $acao->preparar($businessId, $t);
        } catch (\Throwable $ex) {
            Log::warning('forja.motor.cartao.preparar_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $ex->getMessage()]);

            return ['status' => 'erro', 'motivo' => 'Não deu para montar o rascunho agora. Tente abrir a tela de novo.'];
        }
        if (($p['status'] ?? null) !== 'pronto') {
            return ['status' => (string) ($p['status'] ?? 'dispensada'), 'motivo' => $p['motivo'] ?? null];
        }

        return [
            'status'   => RascunhoDoGerente::NO_CARTAO,
            // Orçamento pela conversa (etapa 7): o cartão diz onde fica; o sim grava, nada sai da empresa.
            'canal'    => $acao instanceof OrcamentoPelaConversaAcao ? 'Orçamento em rascunho na Comunicação Visual' : 'Rascunho interno',
            'texto'    => (string) $p['mensagem'],
            'hash'     => (string) $p['hash'],
            'na_lista' => false,
            'livre'    => false,
        ];
    }

    /**
     * O que ficou guardado na tarefa decidida: o texto que saiu (ou que sairia).
     *
     * @return array<string, mixed>|null
     */
    protected function mensagemRegistrada(Tarefa $t): ?array
    {
        $p = ExecutorDeAcoes::json($t->getAttribute('preparado'));
        if (($p['status'] ?? null) !== 'pronto' || ! isset($p['mensagem'])) {
            return null;
        }

        if (($p['canal'] ?? null) === RascunhoDoGerente::CANAL) {
            return ['status' => 'registro', 'canal' => 'Rascunho interno', 'texto' => (string) $p['mensagem'], 'editada' => false, 'para' => null, 'para_rotulo' => null];
        }

        return [
            'status'       => 'registro',
            'canal'        => 'WhatsApp',
            'destinatario' => self::destinatario((array) ($p['destinatario'] ?? [])),
            'texto'        => (string) $p['mensagem'],
            'editada'      => (bool) ($p['editada_pelo_dono'] ?? false),
            'para'         => isset($p['destinatario']['tipo']) ? (string) $p['destinatario']['tipo'] : null,
            'para_rotulo'  => isset($p['destinatario']['tipo']) ? (DestinatariosDaEmpresa::ROTULOS[(string) $p['destinatario']['tipo']] ?? null) : null,
        ];
    }

    /** @param  array<string, mixed>  $d */
    private static function destinatario(array $d): array
    {
        $final = (string) ($d['celular_final'] ?? '');

        return [
            'nome'    => (string) ($d['nome'] ?? ''),
            'celular' => $final !== '' ? '(••) •••••-'.$final : null,
        ];
    }

    /** O que aconteceu ao aprovar, sem prometer envio que não vai acontecer. */
    /**
     * Orçamento pela conversa (etapa 7 da tela única): o sim grava na hora, sem esperar a rodada.
     * O executor confere recibo, pausa e o hash do que o dono viu; preço mudado = nada gravado.
     *
     * @return array{success: int, msg: string}
     */
    private function orcamentoGravadoNoSim(int $businessId, Tarefa $t, int $userId): array
    {
        try {
            $r = app(\Modules\Forja\Services\Motor\Orcamentos\OrcamentoPedidoPeloDono::class)->gravarAposSim($businessId, $t, $userId);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.orcamento_conversa.gravar_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $e->getMessage()]);

            return ['success' => 0, 'msg' => 'Aprovada, mas não deu para gravar o orçamento agora: ele é gravado na próxima rodada. Nada foi enviado ao cliente.'];
        }
        $ok = ($r['status'] ?? null) === OrcamentoPelaConversaAcao::GRAVADO;

        return ['success' => $ok ? 1 : 0, 'msg' => (string) ($r['motivo'] ?? ($ok ? 'Orçamento gravado.' : 'Nada foi gravado.'))];
    }

    protected function textoDaAprovacao(int $businessId, Tarefa $t): string
    {
        $acao = app(ExecutorDeAcoes::class)->acao((string) $t->acao_tipo);
        if ($acao === null) {
            return 'Aprovada. Esta ação não manda nada sozinha: é com você.';
        }
        if (Politica::emPausa($businessId)) {
            return 'Aprovada. '.self::GUARDADA_NA_PAUSA;
        }
        if ($acao instanceof RascunhoDoGerente) {
            return 'Aprovada. O rascunho fica guardado na próxima rodada. Nada sai da empresa e nenhum preço muda sozinho.';
        }
        if ($acao instanceof AcaoAPessoa) {
            $tipo = (string) (ExecutorDeAcoes::json($t->getAttribute('preparado'))['destinatario']['tipo'] ?? (((array) $t->explicacao)['destinatario']['tipo'] ?? ''));
            if ($tipo === '' && ! $acao instanceof MensagemAPessoaAcao) {
                // Recado da onda D ainda não preparado: o destinatário sai do preparar de agora.
                try {
                    $prep = $acao->preparar($businessId, $t);
                    if (($prep['canal'] ?? null) === RetransmitirNfeAcao::CANAL) {
                        return 'Aprovada. '.RetransmitirNfeAcao::NO_SIM; // etapa 5: o sim retransmite a nota
                    }
                    $tipo = (string) ($prep['destinatario']['tipo'] ?? '');
                } catch (\Throwable) {
                    $tipo = '';
                }
            }
            $estado = app(ChaveDeEnvio::class)->estadoParaPessoa($businessId, $tipo);

            return $estado['ligado']
                ? 'Aprovada. A mensagem sai na próxima rodada, em '.$this->horarioEmPalavras().'.'
                : 'Aprovada. '.$estado['motivo'].' Nada sai até ligar.';
        }
        if ($acao instanceof AprovarPagamentoAcao) {
            return AprovarPagamentoAcao::ligadaNaEmpresa($businessId)
                ? 'Aprovada. O título é aprovado no Financeiro na próxima rodada. Nada é pago nem sai do banco.'
                : 'Aprovada. '.AprovarPagamentoAcao::DESLIGADA;
        }
        if (! $acao->chegaAoCliente()) {
            return 'Aprovada. O rascunho é criado na próxima rodada.';
        }
        $chave = app(ChaveDeEnvio::class);
        if (! $chave->acaoNaListaDaEmpresa((string) $t->acao_tipo, $businessId)) {
            return 'Aprovada. Esta ação ainda não manda mensagem ao cliente: nada vai para ele.';
        }
        if (! $chave->ligado($businessId)) {
            return 'Aprovada. O envio ao cliente está desligado na sua empresa: nada vai para ele até você ligar.';
        }

        // Marcada para depois: a hora escolhida passa do teto da janela de desfazer.
        if ($t->desfazer_ate !== null && $t->decidida_em !== null
            && $t->desfazer_ate->greaterThan($t->decidida_em->copy()->addMinutes(DecisaoDoDono::DESFAZER_MAXIMO))) {
            return 'Aprovada. A mensagem sai '.self::quandoSai($t->desfazer_ate).', no horário de envio ('.$this->horarioEmPalavras().'). Dá para desfazer até lá.';
        }
        $texto = 'Aprovada. A mensagem sai na próxima rodada, em '.$this->horarioEmPalavras().'.';
        if ($t->desfazer_ate !== null) {
            $texto .= ' Dá para desfazer até as '.$t->desfazer_ate->copy()->setTimezone('America/Sao_Paulo')->format('H:i').'.';
        }

        return $texto;
    }

    /** "hoje às 15:00", "amanhã às 09:00" ou "sex, 18/12 às 09:00" (Brasília). */
    public static function quandoSai(\Carbon\CarbonInterface $quando): string
    {
        $local = $quando->copy()->setTimezone('America/Sao_Paulo');
        $hoje = \Illuminate\Support\Carbon::now('America/Sao_Paulo')->startOfDay();
        $hora = $local->format('H:i');
        if ($local->isSameDay($hoje)) {
            return 'hoje às '.$hora;
        }
        if ($local->isSameDay($hoje->copy()->addDay())) {
            return 'amanhã às '.$hora;
        }
        $dias = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];

        return $dias[(int) $local->dayOfWeekIso].', '.$local->format('d/m').' às '.$hora;
    }

    /** @return array<string, mixed> */
    private function envioParaTela(int $businessId, ChaveDeEnvio $chave): array
    {
        return [
            'ligado'           => $chave->ligado($businessId),
            'sistema'          => $chave->sistemaLigado(),
            'empresa'          => $chave->empresaLigada($businessId),
            'acoes'            => array_map(fn (string $a) => ['acao' => $a, 'rotulo' => RelatorioMensal::ROTULOS[$a] ?? $a], ChaveDeEnvio::acoesDaLista()),
            'horario'          => $this->horarioEmPalavras(),
            'intervalo_horas'  => ExecutorDeAcoes::intervaloHoras(),
            'controle_percent' => (int) config('projectmgmt.motor.controle_percent', 10),
            'por_regra'        => RegraDeEnvioDoDono::chaveDeEmergenciaLigada(),
            'min_titulos'      => RegraDeEnvioDoDono::minimoTitulosPagos(),
        ];
    }

    /**
     * As chaves do envio a fornecedores, funcionários e parceiros (onda B), para a tela.
     *
     * @return array{sistema: bool, tipos: list<array{tipo: string, rotulo: string, ligado: bool}>}
     */
    private function envioPessoasParaTela(int $businessId, ChaveDeEnvio $chave): array
    {
        $tipos = [];
        foreach (ChaveDeEnvio::ROTULO_DAS_PESSOAS as $tipo => $rotulo) {
            $tipos[] = ['tipo' => $tipo, 'rotulo' => $rotulo, 'ligado' => $chave->pessoaLigadaNaEmpresa($businessId, $tipo)];
        }

        return ['sistema' => $chave->sistemaPessoasLigado(), 'tipos' => $tipos];
    }

    /** "segunda a sexta, das 08:00 às 18:00", de `projectmgmt.motor.envio_horario`. */
    private function horarioEmPalavras(): string
    {
        $cfg = (array) config('projectmgmt.motor.envio_horario', []);
        $dias = array_map('intval', (array) ($cfg['dias'] ?? [1, 2, 3, 4, 5]));
        $nomes = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];
        sort($dias);
        $faixa = $dias === [1, 2, 3, 4, 5] ? 'segunda a sexta' : implode(', ', array_map(fn (int $d) => $nomes[$d] ?? (string) $d, $dias));

        return $faixa.', das '.($cfg['de'] ?? '08:00').' às '.($cfg['ate'] ?? '18:00');
    }
}
