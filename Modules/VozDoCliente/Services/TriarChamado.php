<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use App\Contracts\Chamados\ConversaDoChamado;
use App\Contracts\Tarefas\EsqueceQuemPediu;
use App\Scopes\ScopeByBusiness;
use App\Support\Privacy\PiiRedactor;
use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\CorrecaoNoAr;
use Modules\Jana\Services\TaskRegistry\EsperaDoDono;
use Modules\Jana\Services\TaskRegistry\RegrasDaTarefa;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;

/**
 * O caminho do chamado: aceitar, perguntar, terminar com resposta, juntar os repetidos, reabrir e
 * acompanhar a tarefa ([W] 2026-12-22).
 *
 * Quem chama já conferiu a permissão e achou o chamado dentro do que a pessoa pode ver; aqui o
 * chamado é relido com trava, para dois cliques não criarem duas tarefas. O texto nunca muda.
 */
final class TriarChamado
{
    /** "Não consigo trabalhar": vai para o começo da Entrada. */
    public const SEVERIDADE_URGENTE = 4;

    /** Projeto das tarefas de chamado; o número é o do chamado. */
    public const PROJETO = EsperaDoDono::PROJETO_CHAMADO;

    /** Motivos de fechamento oferecidos na tela. */
    public const MOTIVOS = [
        'resolvido'       => 'Resolvido',
        'duvida'          => 'Era uma dúvida',
        'duplicado'       => 'Duplicado',
        'nao_vamos_fazer' => 'Não vamos fazer',
        'respondido'      => 'Respondido',
    ];

    /** O que quem relatou lê quando o trabalho termina sem uma resposta escrita. */
    public const RESPOSTA_PADRAO = 'Ficou pronto. Se ainda acontecer, toque em “Ainda não resolveu”.';

    public const RESPOSTA_DO_REPETIDO = 'Já estamos cuidando disso. Quando terminar, a resposta chega aqui.';

    /** De quem se espera a próxima palavra na conversa. */
    public const VEZ_DA_PESSOA = 'pessoa';

    public const VEZ_DA_EQUIPE = 'equipe';

    public function __construct(private readonly TaskCrudService $tarefas) {}

    /**
     * Põe o chamado para andar com o mesmo número: o chamado 12 é a tarefa CHAM-12 (ADR 0507).
     *
     * O clique do superadmin já é a decisão, e o chamado vai para Em andamento; o de outra pessoa
     * espera a decisão dele na Jana (ADR 0368).
     *
     * @param  string|null  $modulo    o módulo certo, quando o relato veio no errado
     * @param  string|null  $dono      login de quem faz, ou `claude`; nulo = quem da equipe pegar primeiro
     */
    public function aceitar(int $chamadoId, string $titulo, User $quem, ?string $modulo = null, ?string $dono = null): string
    {
        return DB::transaction(function () use ($chamadoId, $titulo, $quem, $modulo, $dono): string {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE]);
            if ($chamado->getAttribute('tipo') === 'elogio') {
                throw new DomainException('Elogio não vira trabalho. Responda a quem escreveu.');
            }
            $chamado->modulo_sugerido = $modulo ?: $chamado->modulo_sugerido;

            // Toda a equipe vê a tarefa: ela leva o número do chamado e a tela, nunca o texto, o
            // autor ou a empresa (pessoa identificada, LGPD Art. 7º).
            $tela = $chamado->getAttribute('tela');
            // Quem tria tem permissão própria (`vozdocliente.triar`); o papel na Equipe não entra aqui.
            $tarefa = RegrasDaTarefa::comoSistema(fn (): array => $this->tarefas->create([
                'project'       => self::PROJETO,
                'identifier'    => $this->numero($chamado),
                'title'         => $titulo,
                'description'   => "Chamado {$chamado->id}" . ($tela ? ", na tela {$tela}" : '')
                    . '. O relato está na Entrada (/voz-do-cliente).',
                'type'          => $chamado->getAttribute('tipo') === 'sugestao' ? 'task' : 'bug',
                'status'        => $quem->can('superadmin') ? 'todo' : McpTask::AWAITING_HUMAN,
                'labels'        => ['chamado'],
                'priority'      => (int) $chamado->severidade >= self::SEVERIDADE_URGENTE ? 'p1' : 'p2',
                'owner'         => $dono,
                'author'        => $this->autor($quem),
            ]))['task_id'];
            if ($chamado->modulo_sugerido) {
                // Depois de criar: na criação, `module` com SPEC no git geraria uma US em vez da tarefa.
                RegrasDaTarefa::comoSistema(fn () => $this->tarefas->update($tarefa, ['module' => $chamado->modulo_sugerido], $this->autor($quem)));
            }

            $chamado->status = Sinal::STATUS_TRIADO;
            $chamado->triado_para_us = $tarefa;
            if ($chamado->getAttribute('vez') === self::VEZ_DA_EQUIPE) {
                $chamado->setAttribute('vez', null); // a resposta da pessoa já foi lida
            }
            $this->gravar($chamado, $quem, SinalMovimento::ACEITO, null);

            return $tarefa;
        });
    }

    /**
     * Termina o chamado com a resposta que quem relatou vai ler. O que está em andamento leva a
     * tarefa junto.
     */
    public function fechar(int $chamadoId, string $motivo, string $resposta, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $motivo, $resposta, $quem): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO]);
            $andava = $chamado->status === Sinal::STATUS_TRIADO;
            $this->encerrar(
                $chamado, $quem, $andava && $motivo === 'resolvido' ? SinalMovimento::CONCLUIDO : SinalMovimento::FECHADO,
                self::MOTIVOS[$motivo], $resposta, literalParaTodas: $quem->can('superadmin')
            );
            if ($andava) {
                $this->levarTarefa($chamado, $motivo === 'nao_vamos_fazer' ? 'cancelled' : 'done', $quem, $resposta);
            }
        });
    }

    /** Já existe outro igual: este sai da fila e recebe a mesma resposta quando o outro terminar. */
    public function juntar(int $chamadoId, int $igualA, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $igualA, $quem): void {
            if ($chamadoId === $igualA) {
                throw new DomainException('Escolha outro chamado, não este mesmo.');
            }
            $original = $this->travar($igualA, [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO]);
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO]);
            if ($original->business_id !== $chamado->business_id && ! $quem->can('superadmin')) {
                throw new DomainException('Escolha um chamado da mesma empresa.');
            }
            $andava = $chamado->status === Sinal::STATUS_TRIADO;

            $chamado->status = Sinal::STATUS_FECHADO;
            $chamado->setAttribute('igual_a', $original->id);
            $chamado->setAttribute('vez', null);
            $this->avisar($chamado, self::RESPOSTA_DO_REPETIDO);
            $this->gravar($chamado, $quem, SinalMovimento::FECHADO, self::MOTIVOS['duplicado']);
            // Quem estava junto deste passa a esperar o mesmo original.
            // SUPERADMIN: ids ligados por alguém que já podia ver os dois chamados.
            Sinal::withoutGlobalScope('business_id')->where('igual_a', $chamado->id)->update(['igual_a' => $original->id]);

            if ($andava) {
                $this->levarTarefa($chamado, 'cancelled', $quem, "Igual ao chamado {$original->id}");
            }
        });
    }

    /** Pergunta a quem relatou. O chamado não sai de onde está. */
    public function perguntar(int $chamadoId, string $pergunta, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $pergunta, $quem): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO]);
            if ($chamado->getAttribute('vez') === self::VEZ_DA_PESSOA) {
                throw new DomainException('Já existe uma pergunta esperando resposta neste chamado.');
            }
            $porFora = ! $chamado->user_id;
            if ($porFora && $chamado->getAttribute('canal') !== 'whatsapp') {
                throw new DomainException('Este relato veio sem usuário: não há para quem perguntar.');
            }
            $chamado->setAttribute('vez', self::VEZ_DA_PESSOA);
            $chamado->setAttribute('tem_novidade', ! $porFora);
            $this->gravar($chamado, $quem, SinalMovimento::PERGUNTOU, $pergunta);
            // Por último: se a mensagem não sair, nada do que foi gravado acima fica.
            if ($porFora && ! app(ConversaDoChamado::class)->perguntar((int) $chamado->business_id, $chamadoId, $pergunta)) {
                throw new DomainException('A pergunta não saiu pelo WhatsApp. Confira na conversa se o aviso do chamado está ligado e se o canal está funcionando.');
            }
        });
    }

    /** Quem relatou responde a pergunta da equipe. */
    public function responder(int $chamadoId, string $texto, User $pessoa): void
    {
        DB::transaction(function () use ($chamadoId, $texto, $pessoa): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO]);
            if ($chamado->getAttribute('vez') !== self::VEZ_DA_PESSOA) {
                throw new DomainException('A equipe não está esperando resposta neste chamado.');
            }
            $chamado->setAttribute('vez', self::VEZ_DA_EQUIPE);
            $chamado->setAttribute('tem_novidade', false);
            $this->gravar($chamado, $pessoa, SinalMovimento::RESPONDEU, $texto);
        });
    }

    /** Quem escreve no WhatsApp manda a resposta em pedaços: por este tempo, o que vier junta. */
    private const MINUTOS_DA_RESPOSTA = 10;

    /** O cliente respondeu na conversa do WhatsApp. Falso = a equipe não esperava resposta deste chamado. */
    public function responderPelaConversa(int $businessId, int $chamadoId, string $texto): bool
    {
        return DB::transaction(function () use ($businessId, $chamadoId, $texto): bool {
            // SUPERADMIN: a mensagem chega pela fila, sem sessão; empresa explícita.
            $chamado = Sinal::withoutGlobalScope('business_id')->where('business_id', $businessId)->where('canal', 'whatsapp')
                ->where('status', '!=', Sinal::STATUS_FECHADO)->lockForUpdate()->find($chamadoId);
            if ($chamado === null) {
                return false;
            }
            if ($chamado->getAttribute('vez') !== self::VEZ_DA_PESSOA) {
                // SUPERADMIN: mesma razão, o mesmo chamado.
                $ultimo = SinalMovimento::withoutGlobalScope(ScopeByBusiness::class)->where('sinal_id', $chamadoId)->orderByDesc('id')->first();
                if ($ultimo?->acao !== SinalMovimento::RESPONDEU || $ultimo->created_at?->lt(now()->subMinutes(self::MINUTOS_DA_RESPOSTA))) {
                    return false;
                }
            }
            $chamado->setAttribute('vez', self::VEZ_DA_EQUIPE);
            $this->gravar($chamado, null, SinalMovimento::RESPONDEU, $texto);

            return true;
        });
    }

    /** Quem relatou diz que ainda não resolveu: volta para a Entrada com a explicação. */
    public function voltou(int $chamadoId, string $texto, User $pessoa): void
    {
        DB::transaction(function () use ($chamadoId, $texto, $pessoa): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_FECHADO]);
            if ($chamado->getAttribute('tipo') === 'elogio') {
                throw new DomainException('Elogio respondido não volta para a fila.');
            }
            $this->devolver($chamado);
            $this->gravar($chamado, $pessoa, SinalMovimento::VOLTOU, $texto, soltar: true);
        });
    }

    /**
     * Volta para a Entrada: o que terminou, ou o aceito que ninguém começou (desfazer o aceite).
     * O que já está sendo feito não volta por aqui, para o trabalho não ficar sem dono.
     */
    public function reabrir(int $chamadoId, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $quem): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_FECHADO, Sinal::STATUS_TRIADO]);
            $andava = $chamado->status === Sinal::STATUS_TRIADO;
            $tarefa = $andava ? McpTask::where('task_id', $chamado->triado_para_us)->value('status') : null;
            if ($andava && ! in_array($tarefa, ['todo', 'backlog', McpTask::AWAITING_HUMAN], true)) {
                throw new DomainException('Este chamado já está sendo feito. Conclua ou pergunte a quem está com ele.');
            }

            $solto = $chamado->replicate(['id']);
            $this->devolver($chamado);
            $this->gravar($chamado, $quem, SinalMovimento::REABERTO, null, soltar: true);
            if ($andava) {
                $this->levarTarefa($solto, 'cancelled', $quem, 'Aceite desfeito');
            }
        });
    }

    /**
     * A tarefa mudou de situação e o chamado acompanha: recusada ou cancelada, volta para a Entrada
     * com o motivo; concluída, fecha; retomada depois disso, volta a andar.
     */
    public function acompanhar(string $tarefa, string $situacao, ?string $motivo, ?User $quem): void
    {
        DB::transaction(function () use ($tarefa, $situacao, $motivo, $quem): void {
            // O vínculo vem do histórico, não do código da tarefa: uma CHAM criada por fora não
            // pode mexer no chamado de mesmo número.
            // SUPERADMIN: a mudança vem da Forja ou do MCP, fora da sessão da empresa dona do
            // chamado; o alvo é só o chamado que foi aceito com esta tarefa.
            $id = SinalMovimento::withoutGlobalScope(ScopeByBusiness::class)
                ->where('tarefa', $tarefa)->where('acao', SinalMovimento::ACEITO)->value('sinal_id');
            // SUPERADMIN: mesma razão, o mesmo chamado.
            $chamado = $id ? Sinal::withoutGlobalScope('business_id')->lockForUpdate()->find($id) : null;
            if (! $chamado || ! in_array($chamado->triado_para_us, [null, $tarefa], true)) {
                return; // reaberto e aceito de novo: quem manda é a tarefa nova
            }

            $ligado = $chamado->triado_para_us === $tarefa;
            if ($situacao === 'cancelled' && $ligado && $chamado->status === Sinal::STATUS_TRIADO) {
                $chamado->status = Sinal::STATUS_PENDENTE;
                $this->gravar($chamado, $quem, SinalMovimento::RECUSADO, $motivo, soltar: true);
            } elseif ($situacao === 'done' && $ligado && $chamado->status === Sinal::STATUS_TRIADO) {
                if (CorrecaoNoAr::prDe(McpTask::where('task_id', $tarefa)->first()) !== null) {
                    return; // pronto não é publicado: quem conclui é concluirPublicado(), com a correção no ar
                }
                $this->encerrar($chamado, $quem, SinalMovimento::CONCLUIDO, null, self::RESPOSTA_PADRAO, literalParaTodas: true);
            } elseif (! in_array($situacao, McpTask::CLOSED_STATUSES, true) && $chamado->status !== Sinal::STATUS_TRIADO) {
                $this->devolver($chamado);
                $chamado->status = Sinal::STATUS_TRIADO;
                $chamado->triado_para_us = $tarefa;
                $this->gravar($chamado, $quem, SinalMovimento::RETOMADO, null);
            }
        });
    }

    /**
     * A decisão do dono no canal Chamados da Jana, sobre a tarefa que espera por ele.
     *
     * @param  'aprovar'|'ajuste'|'recusar'  $acao
     */
    public function decidir(int $chamadoId, string $acao, string $texto, User $quem): string
    {
        return DB::transaction(function () use ($chamadoId, $acao, $texto, $quem): string {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_TRIADO]);
            $tarefa = McpTask::where('task_id', $chamado->triado_para_us)->lockForUpdate()->first();
            if (! $tarefa || ! in_array($tarefa->status, ['review', McpTask::AWAITING_HUMAN], true)) {
                throw new DomainException('Este chamado já não espera a sua decisão.');
            }
            $comecar = $tarefa->status === McpTask::AWAITING_HUMAN;

            if ($acao === 'recusar') {
                $this->fechar($chamadoId, 'nao_vamos_fazer', $texto, $quem);

                return "Chamado {$chamadoId} recusado. Quem relatou recebe o motivo.";
            }
            if ($acao === 'aprovar' && ! $comecar) {
                if (CorrecaoNoAr::prDe($tarefa) !== null) {
                    // A tarefa termina agora; o chamado espera, para ninguém ler "ficou pronto" antes da hora.
                    $campos = is_array($tarefa->custom_fields) ? $tarefa->custom_fields : [];
                    $campos['aprovacao'] = ['resposta' => $texto ?: self::RESPOSTA_PADRAO, 'por' => $quem->id];
                    RegrasDaTarefa::comoSistema(fn () => $this->tarefas->update($tarefa->task_id, ['custom_fields' => $campos], $this->autor($quem)));
                    $this->levarTarefa($chamado, 'done', $quem, $texto);

                    return "Chamado {$chamadoId} aprovado. Quem relatou recebe a resposta quando a correção entrar no ar.";
                }
                $this->fechar($chamadoId, 'resolvido', $texto ?: self::RESPOSTA_PADRAO, $quem);

                return "Chamado {$chamadoId} concluído. Quem relatou recebe a resposta.";
            }
            if ($texto !== '') {
                RegrasDaTarefa::comoSistema(fn () => $this->tarefas->comment($tarefa->task_id, $texto, $this->autor($quem)));
            }
            RegrasDaTarefa::comoSistema(fn () => $this->tarefas->update($tarefa->task_id, ['status' => $comecar ? 'todo' : 'doing'], $this->autor($quem)));

            return $comecar ? "Chamado {$chamadoId} liberado para começar." : "Ajuste pedido no chamado {$chamadoId}. Volta aqui quando ficar pronto.";
        });
    }

    /**
     * A correção entrou no ar: conclui o chamado que esperava por ela e envia a resposta aprovada.
     * Quem chama conferiu o que está no ar.
     *
     * @return bool  falso quando o chamado já não esperava (concluído à mão ou tarefa retomada)
     */
    public function concluirPublicado(string $tarefa): bool
    {
        return DB::transaction(function () use ($tarefa): bool {
            // SUPERADMIN: rotina da plataforma, fora da sessão; o alvo é só o chamado desta tarefa.
            $chamado = Sinal::withoutGlobalScope('business_id')->where('triado_para_us', $tarefa)
                ->where('status', Sinal::STATUS_TRIADO)->lockForUpdate()->first();
            $feita = McpTask::where('task_id', $tarefa)->where('status', 'done')->first();
            if (! $chamado || ! $feita) {
                return false;
            }
            $campos = is_array($feita->custom_fields) ? $feita->custom_fields : [];
            $aprovacao = is_array($campos['aprovacao'] ?? null) ? $campos['aprovacao'] : [];
            $quem = isset($aprovacao['por']) ? User::find($aprovacao['por']) : null;
            $this->encerrar($chamado, $quem, SinalMovimento::CONCLUIDO, null, (string) ($aprovacao['resposta'] ?? self::RESPOSTA_PADRAO), literalParaTodas: true);

            return true;
        });
    }

    /**
     * Fecha, avisa quem relatou e leva a mesma resposta aos repetidos.
     *
     * A resposta escrita por quem só cuida da própria empresa não sai dela: nas outras vai o texto
     * padrão (Tier 0, ADR 0093).
     */
    private function encerrar(Sinal $chamado, ?User $quem, string $acao, ?string $motivo, string $resposta, bool $literalParaTodas): void
    {
        $chamado->status = Sinal::STATUS_FECHADO;
        $chamado->setAttribute('vez', null);
        $this->avisar($chamado, $resposta);
        $this->gravar($chamado, $quem, $acao, $motivo);

        // SUPERADMIN: os repetidos podem ser de outras empresas; a ligação foi feita por quem podia
        // ver os dois chamados.
        $repetidos = Sinal::withoutGlobalScope('business_id')
            ->where('igual_a', $chamado->id)->where('status', Sinal::STATUS_FECHADO)->lockForUpdate()->get();
        foreach ($repetidos as $repetido) {
            $mesma = $repetido->business_id === $chamado->business_id;
            $this->avisar($repetido, $mesma || $literalParaTodas ? $resposta : self::RESPOSTA_PADRAO);
            $this->gravar($repetido, $quem, $acao, $motivo);
        }
    }

    private function avisar(Sinal $chamado, string $resposta): void
    {
        $chamado->setAttribute('resposta', mb_substr($resposta, 0, 500));
        $chamado->setAttribute('tem_novidade', $chamado->user_id !== null);
    }

    /** Sem desfecho: a resposta antiga não vale mais e o aviso some. */
    private function devolver(Sinal $chamado): void
    {
        $chamado->status = Sinal::STATUS_PENDENTE;
        foreach (['resposta', 'igual_a', 'vez'] as $coluna) {
            $chamado->setAttribute($coluna, null);
        }
        $chamado->setAttribute('tem_novidade', false);
    }

    /**
     * Leva a tarefa do chamado até o fim pelo caminho que o quadro permite, passo a passo.
     * A que ainda espera decisão só anda pela mão de quem decide (ADR 0368).
     */
    private function levarTarefa(Sinal $chamado, string $destino, User $quem, string $porque): void
    {
        $tarefa = McpTask::where('task_id', $chamado->triado_para_us)->first();
        if (! $tarefa || in_array($tarefa->status, McpTask::CLOSED_STATUSES, true)) {
            return;
        }
        if ($tarefa->status === McpTask::AWAITING_HUMAN && $destino === 'done' && ! $quem->can('superadmin')) {
            throw new DomainException('Este chamado ainda espera a decisão na Jana.');
        }

        $campos = is_array($tarefa->custom_fields) ? $tarefa->custom_fields : [];
        foreach ($this->caminho($tarefa->status, $destino) as $situacao) {
            RegrasDaTarefa::comoSistema(fn () => $this->tarefas->update($tarefa->task_id, match ($situacao) {
                'done' => ['acceptance_ref' => "Chamado {$chamado->id}", 'status' => 'done'],
                'cancelled' => [
                    'custom_fields' => [McpTask::REFUSAL_REASON_KEY => mb_substr($porque, 0, 500)] + $campos,
                    'status' => 'cancelled',
                ],
                default => ['status' => $situacao],
            }, $this->autor($quem)));
        }
    }

    /**
     * O menor caminho entre duas situações na tabela do próprio quadro.
     *
     * @return list<string>
     */
    private function caminho(string $de, string $ate): array
    {
        $fila = [[$de]];
        $vistos = [$de];
        while ($rota = array_shift($fila)) {
            $ultimo = $rota[count($rota) - 1];
            if ($ultimo === $ate) {
                return array_slice($rota, 1);
            }
            foreach (array_diff(McpTask::TRANSITIONS[$ultimo] ?? [], $vistos) as $proximo) {
                $vistos[] = $proximo;
                $fila[] = [...$rota, $proximo];
            }
        }

        throw new DomainException('A tarefa deste chamado não pode terminar daqui.');
    }

    private function autor(User $quem): string
    {
        return strtolower((string) ($quem->username ?? $quem->first_name ?? 'system'));
    }

    /** CHAM-12 na primeira vez; CHAM-12-2 quando o chamado volta e é aceito de novo. */
    private function numero(Sinal $chamado): string
    {
        $base = self::PROJETO . '-' . $chamado->id;
        for ($n = 1; ; $n++) {
            $numero = $n === 1 ? $base : "{$base}-{$n}";
            if (! McpTask::where('task_id', $numero)->exists()) {
                return $numero;
            }
        }
    }

    /** @param  list<string>  $situacoes */
    private function travar(int $id, array $situacoes): Sinal
    {
        // SUPERADMIN: o controller já achou o chamado dentro do que a pessoa pode ver; aqui é o
        // mesmo id, relido com trava.
        $chamado = Sinal::withoutGlobalScope('business_id')->lockForUpdate()->findOrFail($id);
        if (! in_array($chamado->status, $situacoes, true)) {
            throw new DomainException('Este chamado já mudou de situação. Confira a fila e tente de novo.');
        }

        return $chamado;
    }

    /**
     * Quem relatou pediu para apagar os dados dele (LGPD). Some quem foi, e o nome, o e-mail, o telefone e o
     * documento escritos no texto e na conversa; o relato fica, sem dizer de quem é. Não tem volta.
     */
    public function esquecerQuemRelatou(int $chamadoId): void
    {
        DB::transaction(function () use ($chamadoId): void {
            // SUPERADMIN: o pedido vale para o chamado de qualquer empresa; o controller confere quem pede.
            $chamado = Sinal::withoutGlobalScope('business_id')->lockForUpdate()->findOrFail($chamadoId);
            if ($chamado->status !== Sinal::STATUS_FECHADO) {
                throw new DomainException('Conclua o chamado antes: quem relatou ainda espera a resposta.');
            }
            $nome = trim((string) $chamado->autor_nome);
            $limpar = static function (?string $t) use ($nome): ?string {
                if ($t === null) {
                    return null;
                }
                $t = $nome === '' ? $t : (string) preg_replace('/(?<!\pL)' . preg_quote($nome, '/') . '(?!\pL)/iu', '[nome]', $t);

                return strtr(app(PiiRedactor::class)->redact($t), ['[REDACTED:EMAIL]' => '[e-mail]', '[REDACTED:PHONE]' => '[telefone]',
                    '[REDACTED:CPF]' => '[documento]', '[REDACTED:CNPJ]' => '[documento]', '[REDACTED:CEP]' => '[CEP]']);
            };
            foreach (SinalMovimento::withoutGlobalScope(ScopeByBusiness::class)->where('sinal_id', $chamado->id)->get() as $m) {
                $dela = in_array($m->acao, [SinalMovimento::RESPONDEU, SinalMovimento::VOLTOU], true);
                $m->forceFill(['motivo' => $limpar($m->motivo)] + ($dela ? ['user_id' => null, 'autor_nome' => null] : []))->save();
            }
            // O repetido leva a tarefa do original.
            $tarefa = $chamado->triado_para_us ?? Sinal::withoutGlobalScope('business_id')->where('id', $chamado->getAttribute('igual_a'))->value('triado_para_us');
            if ($tarefa !== null) {
                app(EsqueceQuemPediu::class)->daTarefa((string) $tarefa, $chamado->user_id === null ? null : (int) $chamado->user_id, $limpar);
            }
            $chamado->forceFill(['user_id' => null, 'autor_nome' => null, 'texto' => $limpar($chamado->texto), 'resposta' => $limpar($chamado->getAttribute('resposta')), 'tem_novidade' => false])->save();
        });
    }

    private function gravar(Sinal $chamado, ?User $quem, string $acao, ?string $motivo, bool $soltar = false): void
    {
        SinalMovimento::create([
            'business_id' => $chamado->business_id,
            'sinal_id'    => $chamado->id,
            'acao'        => $acao,
            'motivo'      => $motivo === null ? null : mb_substr($motivo, 0, 500),
            'tarefa'      => $chamado->triado_para_us,
            'user_id'     => $quem?->id,
            'autor_nome'  => $quem?->first_name,
        ]);

        if ($soltar) {
            $chamado->triado_para_us = null;
        }
        if (! in_array($acao, [SinalMovimento::RESPONDEU, SinalMovimento::VOLTOU], true)) {
            $chamado->triado_por = $quem?->id;
            $chamado->setAttribute('triado_em', now());
        }
        $chamado->save();
    }
}
