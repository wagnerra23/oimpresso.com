<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Mcp\Negocio;

use App\Contracts\Motor\ConversaDoMotor;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resumo;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Fontes\OsAtrasadaFonte;
use Modules\Forja\Services\Motor\PainelDoDono;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * Leitura do motor de decisão para as tools de negócio do MCP (US-COPI-152). SÓ LÊ.
 *
 * Reaproveita o que a tela do dono (/forja/motor) já monta, sem refazer consulta:
 *  - o cartão e a mensagem exata vêm de `MotorController::cartao()` / `mensagemDoCartao()`, pelo
 *    adaptador {@see MontagemDaTelaDoMotor}. Esta classe NÃO herda as ações da tela (decidir,
 *    lote, envio, regras): composição, não herança;
 *  - o estado de cada cartão e o "precisa de mim" vêm de `EstadoDoCartao`;
 *  - o resumo é o que o `ResumoDaManha` gravou às 06:00 (lido, nunca remontado nem marcado lido);
 *  - a conversa é `ConversaComDono::responder()` (não grava a troca);
 *  - títulos vencidos = `TitulosVencidosColetor`; OS atrasadas = `OsAtrasadaFonte::candidatas()`
 *    com um `ContextoDoCiclo` só em memória (os sinais que a fonte registra não vão ao banco).
 *
 * O que esta classe NUNCA faz: decidir/aprovar tarefa, mandar mensagem, mudar política ou regra,
 * gravar conversa, marcar resumo como lido. Quem decide é o dono, no cartão dentro do oimpresso.
 *
 * Tier 0 (ADR 0093/0453): `business_id` vem do chamador (a tool tira do usuário do token) e entra
 * em TODA consulta, além de rodar com a empresa no contexto (`ContextoEmpresa::comEmpresa`).
 * Grupo de controle nunca aparece (mantém a medição honesta, como na tela).
 */
final class LeitorDoMotor
{
    private ?MontagemDaTelaDoMotor $tela = null;

    public const ESTADOS = ['propostas', 'decididas', 'todas'];

    public const LIMITE_CARTOES = 50;

    /** Decididas que a tela mostra: as dos últimos 7 dias. */
    public const DIAS_DECIDIDAS = 7;

    /**
     * Intenções da conversa que CRIAM algo (proposta de cobrança, regra "não cobrar"). Fora do MCP.
     * Fonte única com o chat da Jana (UC-MOTOR-179): o contrato do núcleo.
     */
    public const INTENCOES_QUE_CRIAM = ConversaDoMotor::INTENCOES_QUE_CRIAM;

    /** Sinais da empresa que o resumo mostra, na ordem. */
    private const SINAIS = ['inadimplencia_total', 'vendas_mes', 'faturamento_30d', 'furo_caixa_30d'];

    /**
     * Resumo do dono: o resumo da manhã gravado pelo motor (com os números e a comparação com a
     * mesma época), as propostas esperando por objetivo e os sinais do caixa.
     *
     * @return array<string, mixed>
     */
    public function resumo(int $businessId, CarbonImmutable $hoje): array
    {
        return $this->naEmpresa($businessId, function () use ($businessId, $hoje): array {
            $resumo = Resumo::query()
                ->where('business_id', $businessId)
                ->whereDate('data', '<=', $hoje->toDateString())
                ->orderByDesc('data')
                ->orderByDesc('id')
                ->first();

            $propostas = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('status', Tarefa::PROPOSTA)
                ->where('grupo', Tarefa::GRUPO_TRATADO);

            $caixa = [];
            foreach (self::SINAIS as $tipo) {
                $s = Sinal::query()
                    ->where('business_id', $businessId)
                    ->where('tipo', $tipo)
                    ->where('chave', 'empresa')
                    ->orderByDesc('ciclo_data')
                    ->orderByDesc('id')
                    ->first();
                $caixa[$tipo] = $s === null ? null : [
                    'valor'     => round((float) $s->valor, 2),
                    'medido_em' => $s->ciclo_data->toDateString(),
                ];
            }

            $deHoje = $resumo !== null && $resumo->data->toDateString() === $hoje->toDateString();

            return [
                'data_de_hoje' => $hoje->toDateString(),
                'resumo'       => $resumo === null ? null : [
                    'data'         => $resumo->data->toDateString(),
                    'de_hoje'      => $deHoje,
                    'texto'        => $resumo->texto,
                    'numeros'      => (array) ($resumo->numeros ?? []),
                    'redigido_por' => $resumo->redigido_por,
                    'tarefas'      => array_map(
                        static fn (array $t): array => $t + ['link' => DonoDoNegocioMcp::linkDoCartao((int) ($t['id'] ?? 0))],
                        array_values(array_filter((array) $resumo->tarefas, 'is_array')),
                    ),
                ],
                'aviso'        => $deHoje ? null : ($resumo === null
                    ? 'O motor ainda não montou nenhum resumo para a sua empresa.'
                    : 'O resumo de hoje ainda não foi montado (o motor monta de manhã); este é o último, de '.$resumo->data->format('d/m/Y').'.'),
                'esperando_voce' => [
                    'propostas'  => (clone $propostas)->count(),
                    'rs_em_jogo' => round((float) (clone $propostas)->sum('rs_em_jogo'), 2),
                ],
                'objetivos'    => app(PainelDoDono::class)->objetivos($businessId),
                'caixa'        => $caixa,
                'envio_ligado' => app(ChaveDeEnvio::class)->ligado($businessId),
                'link'         => DonoDoNegocioMcp::link('/forja/motor'),
            ];
        });
    }

    /**
     * Cartões de decisão. `propostas` = esperando o dono (como a tela, pela nota);
     * `decididas` = dos últimos 7 dias; `todas` = as duas listas.
     *
     * `encontrados` = quantos cartões da janela lida (até o limite) passam no filtro;
     * `propostas_esperando` = todas as propostas abertas da empresa, sem limite.
     *
     * @return array{encontrados: int, propostas_esperando: int, cartoes: list<array<string, mixed>>}
     */
    public function cartoes(int $businessId, string $estado, bool $soPrecisaDeMim, int $limite): array
    {
        $estado = in_array($estado, self::ESTADOS, true) ? $estado : 'propostas';
        $limite = max(1, min(self::LIMITE_CARTOES, $limite));

        return $this->naEmpresa($businessId, function () use ($businessId, $estado, $soPrecisaDeMim, $limite): array {
            $cartoes = [];
            if ($estado !== 'decididas') {
                foreach ($this->propostas($businessId, $limite) as $c) {
                    $cartoes[] = $c;
                }
            }
            if ($estado !== 'propostas') {
                foreach ($this->decididas($businessId, $limite) as $c) {
                    $cartoes[] = $c;
                }
            }
            if ($soPrecisaDeMim) {
                $cartoes = array_values(array_filter(
                    $cartoes,
                    static fn (array $c): bool => (bool) ($c['estado']['precisa_de_voce'] ?? false),
                ));
            }

            $lista = [];
            foreach (array_slice($cartoes, 0, $limite) as $c) {
                $lista[] = self::paraLista($c);
            }

            $esperando = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('status', Tarefa::PROPOSTA)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->count();

            return ['encontrados' => count($cartoes), 'propostas_esperando' => $esperando, 'cartoes' => $lista];
        });
    }

    /**
     * Um cartão, com a mensagem EXATA que sairia (ou a que saiu). Null = não existe na empresa
     * (de outra empresa ou do grupo de controle também dá null: nem a existência vaza).
     *
     * @return array<string, mixed>|null
     */
    public function cartaoDetalhe(int $businessId, int $tarefaId): ?array
    {
        if ($tarefaId <= 0) {
            return null;
        }

        return $this->naEmpresa($businessId, function () use ($businessId, $tarefaId): ?array {
            $t = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->whereKey($tarefaId)
                ->first();
            if ($t === null) {
                return null;
            }

            if ($t->status === Tarefa::PROPOSTA) {
                $mensagem = $this->tela()->montarMensagem($businessId, $t);
                $estado = app(EstadoDoCartao::class)->estadoDaProposta($t, $mensagem, app(ChaveDeEnvio::class)->ligado($businessId));
            } else {
                $mensagem = self::mensagemGuardada($t);
                $estado = app(EstadoDoCartao::class)->estados($businessId, [$t])[(int) $t->id] ?? null;
            }

            $c = $this->tela()->montarCartao($t, $mensagem, $estado);
            $msg = $c['mensagem'] ?? null;
            if (is_array($msg)) {
                unset($msg['hash']); // o hash serve para aprovar; aprovar é só no cartão do oimpresso
                $c['mensagem'] = $msg;
            }

            return $c + [
                'link'  => DonoDoNegocioMcp::linkDoCartao((int) $t->id),
                'aviso' => 'Decidir (aprovar, editar, parquear, recusar) é só no cartão dentro do oimpresso, pelo link.',
            ];
        });
    }

    /**
     * Pergunta ao motor. Responde pela mesma regra da tela, sem gravar a troca. Pedido que CRIA algo
     * ("cobra o João", "não cobrar o João") não é atendido por aqui: aponta para a tela.
     *
     * @return array{resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>, atendida: bool}
     */
    public function perguntar(int $businessId, int $userId, string $pergunta, CarbonImmutable $hoje): array
    {
        $conversa = app(ConversaComDono::class);
        $pergunta = trim($pergunta);

        if (in_array($conversa->intencao($pergunta), self::INTENCOES_QUE_CRIAM, true)) {
            return [
                'resposta'     => 'Pelo Claude eu só leio: não monto cobrança nem crio a regra de não cobrar. '
                    .'Peça isso em "Pergunte ao motor", na tela do motor no oimpresso; lá você confere a mensagem exata antes de aprovar.',
                'fontes'       => [],
                'redigido_por' => 'regra',
                'acoes'        => [['tipo' => 'abrir', 'rotulo' => 'Abrir o motor no oimpresso', 'link' => DonoDoNegocioMcp::link('/forja/motor')]],
                'atendida'     => false,
            ];
        }

        $r = $this->naEmpresa($businessId, fn (): array => $conversa->responder($businessId, $pergunta, $hoje, $userId > 0 ? $userId : null));

        $acoes = [];
        foreach ($r['acoes'] as $a) {
            $tipo = (string) ($a['tipo'] ?? '');
            if ($tipo === 'ver_cartao' && (int) ($a['tarefa'] ?? 0) > 0) {
                $acoes[] = ['tipo' => 'ver_cartao', 'rotulo' => (string) ($a['rotulo'] ?? 'Ver o cartão'), 'tarefa' => (int) $a['tarefa'], 'link' => DonoDoNegocioMcp::linkDoCartao((int) $a['tarefa'])];
            } elseif ($tipo === 'abrir' && is_string($a['href'] ?? null) && preg_match('#^/forja/motor(/|$)#', (string) $a['href']) === 1) {
                $acoes[] = ['tipo' => 'abrir', 'rotulo' => (string) ($a['rotulo'] ?? 'Abrir'), 'link' => DonoDoNegocioMcp::link((string) $a['href'])];
            } elseif ($tipo === 'perguntar') {
                // "Montar cobrança de X" cria proposta: por aqui vira link para a tela, não pergunta.
                $acoes[] = ['tipo' => 'abrir', 'rotulo' => (string) ($a['rotulo'] ?? 'Abrir o motor'), 'link' => DonoDoNegocioMcp::link('/forja/motor')];
            }
        }

        return [
            'resposta'     => $r['resposta'],
            'fontes'       => $r['fontes'],
            'redigido_por' => $r['redigido_por'],
            'acoes'        => $acoes,
            'atendida'     => true,
        ];
    }

    /**
     * Títulos a receber vencidos, por cliente (maiores primeiro), com o que o motor já propôs.
     *
     * @return array<string, mixed>
     */
    public function titulosVencidos(int $businessId, CarbonImmutable $hoje, int $limite): array
    {
        $limite = max(1, min(self::LIMITE_CARTOES, $limite));

        return $this->naEmpresa($businessId, function () use ($businessId, $hoje, $limite): array {
            $grupos = app(TitulosVencidosColetor::class)->coletar($businessId, $hoje);
            usort($grupos, static fn (array $a, array $b): int => [$b['total'], $a['chave']] <=> [$a['total'], $b['chave']]);
            $top = array_slice($grupos, 0, $limite);

            $vivas = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->where('status', Tarefa::PROPOSTA)
                ->whereIn('chave', array_column($top, 'chave'))
                ->orderByDesc('pontuacao')
                ->orderBy('id')
                ->get()
                ->unique('chave')
                ->keyBy('chave');
            $bloqueados = app(ConferenciaDeCobrancas::class)->idsBloqueados($businessId, $hoje);

            $clientes = [];
            foreach ($top as $g) {
                $viva = $vivas->get($g['chave']);
                $situacao = match (true) {
                    $viva !== null                                          => 'cobrança proposta, esperando você',
                    $g['cliente_id'] === null                               => 'sem cadastro de cliente',
                    RegrasDoDono::naoCobrar($businessId, $g['cliente_id'])  => 'você tem a regra de não cobrar este cliente',
                    array_intersect_key($g['titulos'], $bloqueados) !== []  => 'tem título na conferência: confira antes de cobrar',
                    default                                                 => 'sem cobrança proposta',
                };
                $clientes[] = [
                    'cliente'           => $g['cliente'],
                    'cliente_id'        => $g['cliente_id'],
                    'total'             => round((float) $g['total'], 2),
                    'quantidade'        => $g['quantidade'],
                    'maior_atraso_dias' => $g['maior_atraso_dias'],
                    'situacao'          => $situacao,
                    'cartao'            => $viva === null ? null : ['id' => (int) $viva->id, 'link' => DonoDoNegocioMcp::linkDoCartao((int) $viva->id)],
                ];
            }

            return [
                'data'          => $hoje->toDateString(),
                'total_vencido' => round(array_sum(array_column($grupos, 'total')), 2),
                'clientes_com_vencido' => count($grupos),
                'titulos'       => array_sum(array_column($grupos, 'quantidade')),
                'clientes'      => $clientes,
                'link_conferencia' => DonoDoNegocioMcp::link(ConversaComDono::HREF_CONFERENCIA),
            ];
        });
    }

    /**
     * OS atrasadas ou vencendo hoje (o mesmo Quadro da Produção que o motor lê), com valor, cliente
     * e o cartão de aviso ao cliente quando o motor já propôs.
     *
     * @return array<string, mixed>
     */
    public function osAtrasadas(int $businessId, CarbonImmutable $hoje, int $limite): array
    {
        $limite = max(1, min(self::LIMITE_CARTOES, $limite));

        return $this->naEmpresa($businessId, function () use ($businessId, $hoje, $limite): array {
            $politica = Politica::query()->where('business_id', $businessId)->first();
            // Contexto SÓ em memória: os sinais que a fonte registra aqui não são gravados (quem grava é o ciclo).
            $ctx = new ContextoDoCiclo($businessId, $hoje, (array) config('projectmgmt.motor', []), $politica, 0.0);
            $candidatas = app(OsAtrasadaFonte::class)->candidatas($ctx);

            $chaves = array_map(static fn ($c): string => $c->chave, $candidatas);
            $vivas = $chaves === [] ? collect() : Tarefa::query()
                ->where('business_id', $businessId)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->where('status', Tarefa::PROPOSTA)
                ->where('acao_tipo', OsAtrasadaFonte::ACAO)
                ->whereIn('chave', $chaves)
                ->orderBy('id')
                ->get()
                ->keyBy('chave');

            $lista = [];
            foreach ($candidatas as $c) {
                $e = $c->explicacao;
                $viva = $vivas->get($c->chave);
                $lista[] = [
                    'numero'      => (string) ($e['numero'] ?? ''),
                    'cliente'     => (string) ($e['cliente'] ?? ''),
                    'prazo'       => (string) ($e['prazo'] ?? ''),
                    'situacao'    => (string) ($e['atraso'] ?? ''),
                    'dias_atraso' => (int) ($e['dias_atraso'] ?? 0),
                    'etapa'       => $e['etapa'] ?? null,
                    'valor'       => round($c->rsEmJogo, 2),
                    'cartao'      => $viva === null ? null : ['id' => (int) $viva->id, 'link' => DonoDoNegocioMcp::linkDoCartao((int) $viva->id)],
                ];
            }
            usort($lista, static fn (array $a, array $b): int => [$b['dias_atraso'], $b['valor']] <=> [$a['dias_atraso'], $a['valor']]);

            return [
                'data'       => $hoje->toDateString(),
                'atrasadas'  => count(array_filter($lista, static fn (array $o): bool => $o['situacao'] === 'atrasada')),
                'vence_hoje' => count(array_filter($lista, static fn (array $o): bool => $o['situacao'] === 'vence hoje')),
                'valor'      => round(array_sum(array_column($lista, 'valor')), 2),
                'os'         => array_slice($lista, 0, $limite),
            ];
        });
    }

    // ---------------------------------------------------------------- apoio

    /** @return list<array<string, mixed>> */
    private function propostas(int $businessId, int $limite): array
    {
        $envioLigado = app(ChaveDeEnvio::class)->ligado($businessId);
        $estadoDoCartao = app(EstadoDoCartao::class);

        $saida = [];
        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->orderByDesc('pontuacao')
            ->orderBy('id')
            ->limit($limite)
            ->get();
        foreach ($tarefas as $t) {
            $mensagem = $this->tela()->montarMensagem($businessId, $t);
            $saida[] = $this->tela()->montarCartao($t, $mensagem, $estadoDoCartao->estadoDaProposta($t, $mensagem, $envioLigado));
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    private function decididas(int $businessId, int $limite): array
    {
        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('status', [Tarefa::APROVADA, Tarefa::PARQUEADA, Tarefa::RECUSADA])
            ->where('decidida_em', '>=', now()->subDays(self::DIAS_DECIDIDAS))
            ->orderByDesc('decidida_em')
            ->limit($limite)
            ->get();
        $estados = app(EstadoDoCartao::class)->estados($businessId, $tarefas);

        $saida = [];
        foreach ($tarefas as $t) {
            $saida[] = $this->tela()->montarCartao($t, self::mensagemGuardada($t), $estados[(int) $t->id] ?? null);
        }

        return $saida;
    }

    /**
     * O cartão em poucas linhas para a lista: por que está ali (a conta da nota), valor, chance,
     * o próximo passo e o link. O texto da mensagem fica no detalhe (`motor-cartao`).
     *
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    private static function paraLista(array $c): array
    {
        $estado = is_array($c['estado'] ?? null) ? $c['estado'] : [];
        $mensagem = is_array($c['mensagem'] ?? null) ? $c['mensagem'] : null;
        $detalhe = is_array($c['detalhe'] ?? null) ? $c['detalhe'] : [];

        return [
            'id'              => $c['id'],
            'titulo'          => $c['titulo'],
            'objetivo'        => $c['objetivo'],
            'acao'            => $c['acao'],
            'cliente'         => $c['cliente'],
            'valor'           => $c['rs_em_jogo'],
            'chance'          => $c['chance'],
            'nota'            => $c['pontuacao'],
            'minutos_seus'    => $c['minutos'],
            'por_que'         => array_filter([
                'conta'        => $c['conta'] ?? null,
                'fonte_chance' => $detalhe['fonte_chance'] ?? null,
                'quantidade'   => $detalhe['quantidade'] ?? null,
                'maior_atraso_dias' => $detalhe['maior_atraso_dias'] ?? null,
            ], static fn ($v): bool => $v !== null),
            'status'          => $c['status'],
            'estado'          => $estado['rotulo'] ?? null,
            'proximo_passo'   => $estado['proximo'] ?? null,
            'precisa_de_voce' => (bool) ($estado['precisa_de_voce'] ?? false),
            'mensagem'        => $mensagem === null ? null : ['status' => $mensagem['status'] ?? null, 'canal' => $mensagem['canal'] ?? null],
            'motivo_recusa'   => $c['motivo'],
            'decidida_em'     => $c['decidida_em'],
            'link'            => DonoDoNegocioMcp::linkDoCartao((int) $c['id']),
        ];
    }

    /**
     * O que ficou guardado na tarefa decidida: o texto que saiu (ou sairia), com o celular mascarado.
     * Mesmo formato do registro que a tela mostra para as decididas.
     *
     * @return array<string, mixed>|null
     */
    private static function mensagemGuardada(Tarefa $t): ?array
    {
        $p = ExecutorDeAcoes::json($t->getAttribute('preparado'));
        if (($p['status'] ?? null) !== 'pronto' || ! isset($p['mensagem'])) {
            return null;
        }
        $d = is_array($p['destinatario'] ?? null) ? $p['destinatario'] : [];
        $final = (string) ($d['celular_final'] ?? '');

        return [
            'status'       => 'registro',
            'canal'        => 'WhatsApp',
            'destinatario' => ['nome' => (string) ($d['nome'] ?? ''), 'celular' => $final !== '' ? '(••) •••••-'.$final : null],
            'texto'        => (string) $p['mensagem'],
            'editada'      => (bool) ($p['editada_pelo_dono'] ?? false),
        ];
    }

    /** As duas montagens da tela do dono (cartão e mensagem exata), e só elas. */
    private function tela(): MontagemDaTelaDoMotor
    {
        return $this->tela ??= new MontagemDaTelaDoMotor();
    }

    /**
     * Roda a leitura com a empresa no contexto (ADR 0453), além do filtro explícito de cada consulta.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    private function naEmpresa(int $businessId, callable $fn): mixed
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório na leitura do motor.');
        }

        return app(ContextoEmpresa::class)->comEmpresa($businessId, $fn);
    }
}
