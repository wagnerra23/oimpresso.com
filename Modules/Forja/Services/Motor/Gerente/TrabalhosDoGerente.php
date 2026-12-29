<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Jobs\Motor\MudarArtefatoJob;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;
use Modules\Forja\Services\Motor\Gerente\Receitas\AvisoReceita;
use Modules\Forja\Services\Motor\Gerente\Receitas\CobrarVencidosReceita;
use Modules\Forja\Services\Motor\Gerente\Receitas\MudarArtefatoReceita;
use Modules\Forja\Services\Motor\Gerente\Receitas\ReceitaDeTrabalho;
use Modules\Forja\Services\Motor\Gerente\Receitas\ReporEstoqueReceita;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhoLongoReceita;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongos;

/**
 * As tarefas do próprio gerente (US-FORJA-014, onda B): trabalho de vários passos que o gerente
 * toca sozinho e que para no dono quando precisa dele.
 *
 * Nasce de quatro lugares:
 * - pedido do dono na conversa ("cobra todos os vencidos acima de 30 dias") — {@see criarCobrancaDeVencidos};
 * - cartão aprovado que vira trabalho de vários passos (repor estoque) — {@see aposDecisao};
 * - disparo de lembrete, rotina ou vigia — {@see criarAviso}.
 * - pedido de trabalho longo ("levanta os clientes que pararam de comprar há 90 dias"), que roda
 *   num job na fila (onda C, US-FORJA-017) — {@see \Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongos::criar}.
 *
 * Estados: trabalhando, precisa de você, parado (com motivo), feito (com resultado), sempre
 * derivados dos passos ({@see Passos::andamento}). O que sai da empresa é cartão de aprovação
 * ({@see Tarefa}) que o dono decide na lista de sempre: aqui não existe fluxo paralelo de
 * aprovação e nada é enviado.
 *
 * Toda consulta filtra `business_id` explícito (roda no CLI, sem sessão).
 */
class TrabalhosDoGerente
{
    /** Tipos cujo passo do dono espera cartões: anda sozinho quando o dono decide nos cartões. */
    private const TIPOS_DE_CARTAO = [CobrarVencidosReceita::TIPO, TrabalhoLongoReceita::TIPO];

    /** @var array<string, ReceitaDeTrabalho> */
    private array $receitas = [];

    public function __construct(CobrarVencidosReceita $cobrar, ReporEstoqueReceita $repor, AvisoReceita $aviso, TrabalhoLongoReceita $longo, MudarArtefatoReceita $mudar)
    {
        foreach ([$cobrar, $repor, $aviso, $longo, $mudar] as $r) {
            $this->receitas[$r->tipo()] = $r;
        }
    }

    /**
     * "Cobra todos os vencidos acima de N dias". Já existe uma aberta com o mesmo corte → devolve
     * a que existe (o dono não ganha cartões em dobro).
     *
     * @return array{status: 'criado'|'ja_existe', trabalho: Trabalho}
     */
    public function criarCobrancaDeVencidos(int $businessId, int $userId, string $pedido, int $dias, CarbonImmutable $hoje): array
    {
        self::exigirEmpresa($businessId);
        $dias = max(0, $dias);
        $aberto = Trabalho::query()->where('business_id', $businessId)->where('tipo', CobrarVencidosReceita::TIPO)
            ->whereIn('estado', Trabalho::ABERTOS)->orderByDesc('id')->get()
            ->first(static fn (Trabalho $t): bool => (int) (($t->dados ?? [])['dias'] ?? -1) === $dias && ! self::paradoPeloDono($t));
        if ($aberto !== null) {
            return ['status' => 'ja_existe', 'trabalho' => $aberto];
        }

        $passos = CobrarVencidosReceita::passosIniciais($dias);
        $t = Trabalho::query()->create([
            'business_id'  => $businessId,
            'user_id'      => $userId,
            'chave'        => 'conversa:'.(string) Str::uuid(),
            'origem'       => Trabalho::ORIGEM_CONVERSA,
            'origem_id'    => null,
            'tipo'         => CobrarVencidosReceita::TIPO,
            'titulo'       => CobrarVencidosReceita::titulo($dias),
            'pedido'       => mb_substr($pedido, 0, 1000),
            'estado'       => Trabalho::TRABALHANDO,
            'proxima_acao' => '',
            'passos'       => $passos,
            'dados'        => ['dias' => $dias],
        ]);

        return ['status' => 'criado', 'trabalho' => $this->avancar($t, $hoje)];
    }

    /**
     * "Pedir uma mudança" num artefato (UC-JUNICA-61): vira tarefa da Jana e vai para a fila do motor,
     * que muda o arquivo e salva a versão nova. Já tem uma mudança aberta neste arquivo → devolve a que
     * existe. O artefato tem de ser desta empresa (quem chama confere).
     *
     * @return array{status: 'criado'|'ja_existe', trabalho: Trabalho}
     */
    public function criarMudancaDeArtefato(int $businessId, int $userId, int $artefatoId, string $titulo, string $pedido): array
    {
        self::exigirEmpresa($businessId);
        $aberta = Trabalho::query()->where('business_id', $businessId)->where('tipo', MudarArtefatoReceita::TIPO)
            ->whereIn('estado', [Trabalho::TRABALHANDO, Trabalho::PRECISA_DE_VOCE])->orderByDesc('id')->get()
            ->first(static fn (Trabalho $t): bool => (int) (($t->dados ?? [])['artefato_id'] ?? 0) === $artefatoId);
        if ($aberta !== null) {
            return ['status' => 'ja_existe', 'trabalho' => $aberta];
        }

        $t = Trabalho::query()->create([
            'business_id'  => $businessId,
            'user_id'      => $userId,
            'chave'        => 'conversa:'.(string) Str::uuid(),
            'origem'       => Trabalho::ORIGEM_CONVERSA,
            'origem_id'    => null,
            'tipo'         => MudarArtefatoReceita::TIPO,
            'titulo'       => mb_substr('Mudar o arquivo: '.$titulo, 0, 200),
            'pedido'       => mb_substr($pedido, 0, 1000),
            'estado'       => Trabalho::TRABALHANDO,
            'proxima_acao' => 'O gerente vai entender o pedido.',
            'passos'       => MudarArtefatoReceita::passosIniciais(),
            'dados'        => ['artefato_id' => $artefatoId],
        ]);
        MudarArtefatoJob::dispatch($businessId, (int) $t->id)
            ->onQueue((string) config('projectmgmt.motor.trabalho_longo_fila', 'forja-motor'));

        return ['status' => 'criado', 'trabalho' => $t->refresh()];
    }

    /**
     * Aviso de lembrete, rotina ou vigia. Idempotente pela chave (o mesmo disparo não vira dois
     * avisos) e fecha o aviso anterior da mesma rotina que ninguém marcou.
     */
    public function criarAviso(int $businessId, ?int $userId, int $rotinaId, string $chave, string $titulo, ?string $pedido, string $oQueAvisou, string $paraODono, CarbonImmutable $agora): Trabalho
    {
        self::exigirEmpresa($businessId);
        $existente = Trabalho::query()->where('business_id', $businessId)->where('chave', $chave)->first();
        if ($existente !== null) {
            return $existente;
        }
        foreach (Trabalho::query()->where('business_id', $businessId)->where('tipo', AvisoReceita::TIPO)->where('origem', Trabalho::ORIGEM_ROTINA)->where('origem_id', $rotinaId)->whereIn('estado', Trabalho::ABERTOS)->get() as $anterior) {
            $passos = (array) $anterior->passos;
            $i = Passos::atual($passos);
            if ($i !== null) {
                $this->salvar($anterior, Passos::encerrar($passos, $i, 'Veio um aviso novo desta rotina.', $agora), $agora);
            }
        }

        $passos = AvisoReceita::passosIniciais($oQueAvisou, $paraODono, $agora);
        $t = Trabalho::query()->create([
            'business_id'  => $businessId,
            'user_id'      => $userId,
            'chave'        => mb_substr($chave, 0, 120),
            'origem'       => Trabalho::ORIGEM_ROTINA,
            'origem_id'    => $rotinaId,
            'tipo'         => AvisoReceita::TIPO,
            'titulo'       => mb_substr($titulo, 0, 200),
            'pedido'       => $pedido !== null ? mb_substr($pedido, 0, 1000) : null,
            'estado'       => Trabalho::PRECISA_DE_VOCE,
            'proxima_acao' => '',
            'passos'       => $passos,
            'dados'        => null,
        ]);
        $this->salvar($t, $passos, $agora);

        return $t;
    }

    /**
     * Depois que o dono decide cartões (um ou em lote): cartão de reposição aprovado vira trabalho,
     * e o trabalho dono de cada cartão anda na hora (o passo "aprovar" não espera a rodada).
     *
     * @param  list<int>  $tarefaIds
     */
    public function aposDecisao(int $businessId, array $tarefaIds, CarbonImmutable $hoje): void
    {
        if ($businessId <= 0 || $tarefaIds === []) {
            return;
        }
        $trabalhos = [];
        foreach (Tarefa::query()->where('business_id', $businessId)->whereIn('id', $tarefaIds)->get() as $cartao) {
            if ($cartao->status === Tarefa::APROVADA && $cartao->acao_tipo === EstoqueMinimoFonte::ACAO) {
                $this->doCartaoAprovado($cartao, $hoje);
            }
            $id = (int) (((array) $cartao->explicacao)['trabalho_id'] ?? 0);
            if ($id > 0) {
                $trabalhos[$id] = true;
            }
        }
        foreach (Trabalho::query()->where('business_id', $businessId)->whereIn('id', array_keys($trabalhos) ?: [0])->whereIn('estado', Trabalho::ABERTOS)->get() as $t) {
            $this->avancar($t, $hoje);
        }
    }

    /** Cartão de reposição aprovado → trabalho (idempotente pela chave `cartao:ID`). */
    public function doCartaoAprovado(Tarefa $cartao, CarbonImmutable $hoje): ?Trabalho
    {
        $businessId = (int) $cartao->business_id;
        if ($businessId <= 0 || $cartao->status !== Tarefa::APROVADA || $cartao->acao_tipo !== EstoqueMinimoFonte::ACAO) {
            return null;
        }
        $chave = 'cartao:'.(int) $cartao->id;
        $existente = Trabalho::query()->where('business_id', $businessId)->where('chave', $chave)->first();
        if ($existente !== null) {
            return $existente;
        }
        $quando = $cartao->decidida_em !== null ? CarbonImmutable::parse((string) $cartao->decidida_em) : $hoje;
        $t = Trabalho::query()->create([
            'business_id'  => $businessId,
            'user_id'      => $cartao->decidida_por !== null ? (int) $cartao->decidida_por : null,
            'chave'        => $chave,
            'origem'       => Trabalho::ORIGEM_CARTAO,
            'origem_id'    => (int) $cartao->id,
            'tipo'         => ReporEstoqueReceita::TIPO,
            'titulo'       => mb_substr((string) preg_replace('/,\s*R\$.*$/u', '', (string) $cartao->titulo), 0, 200),
            'pedido'       => null,
            'estado'       => Trabalho::TRABALHANDO,
            'proxima_acao' => '',
            'passos'       => ReporEstoqueReceita::passosIniciais($cartao, $quando),
            'dados'        => null,
        ]);

        return $this->avancar($t, $hoje);
    }

    /**
     * Cartões de reposição aprovados nos últimos dias que ainda não viraram trabalho (aprovados
     * por regra, ou antes desta versão). Roda na rodada do gerente.
     */
    public function recuperarCartoesAprovados(int $businessId, CarbonImmutable $hoje): int
    {
        $hoje = Agenda::noFusoDoApp($hoje);
        $dias = max(1, (int) config('projectmgmt.motor.gerente_acompanhar_dias', 14));
        $n = 0;
        $cartoes = Tarefa::query()->where('business_id', $businessId)->where('acao_tipo', EstoqueMinimoFonte::ACAO)
            ->where('status', Tarefa::APROVADA)->where('decidida_em', '>=', $hoje->subDays($dias)->startOfDay())->get();
        foreach ($cartoes as $cartao) {
            if (! Trabalho::query()->where('business_id', $businessId)->where('chave', 'cartao:'.(int) $cartao->id)->exists()) {
                $this->doCartaoAprovado($cartao, $hoje);
                $n++;
            }
        }

        return $n;
    }

    /** Toca o passo atual pela receita e grava o estado que sai dos passos. */
    public function avancar(Trabalho $t, CarbonImmutable $hoje): Trabalho
    {
        if ($t->estado === Trabalho::FEITO || self::paradoPeloDono($t) || self::assumidoPeloDono($t)) {
            return $t;
        }
        $receita = $this->receitas[(string) $t->tipo] ?? null;
        if ($receita === null) {
            return $t;
        }

        // Um passo por volta; segue enquanto anda (o gerente faz em sequência o que é dele).
        $passos = (array) $t->passos;
        for ($volta = 0; $volta <= count($passos); $volta++) {
            $antes = Passos::atual($passos);
            $passos = $receita->avancar($t, $passos, $hoje);
            $depois = Passos::atual($passos);
            if ($depois === null || $depois === $antes) {
                break;
            }
        }

        return $this->salvar($t, $passos, $hoje);
    }

    /** @return int quantos trabalhos abertos andaram */
    public function avancarAbertos(int $businessId, CarbonImmutable $hoje): int
    {
        $n = 0;
        foreach (Trabalho::query()->where('business_id', $businessId)->whereIn('estado', Trabalho::ABERTOS)->orderBy('id')->get() as $t) {
            $antes = [$t->estado, $t->proxima_acao, $t->motivo];
            $this->avancar($t, $hoje);
            if ($antes !== [$t->estado, $t->proxima_acao, $t->motivo]) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * O dono diz que fez o passo dele. Passo que espera cartões não anda por aqui: decide-se nos
     * cartões (o passo anda sozinho depois).
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function marcarFeito(int $businessId, int $trabalhoId, int $userId, CarbonImmutable $hoje): array
    {
        $t = $this->daEmpresa($businessId, $trabalhoId);
        if ($t === null) {
            return ['ok' => false, 'mensagem' => 'Tarefa não encontrada.'];
        }
        $passos = (array) $t->passos;
        $i = Passos::atual($passos);
        if ($i === null || ($passos[$i]['quem'] ?? null) !== Passos::DONO || self::paradoPeloDono($t)) {
            return ['ok' => false, 'mensagem' => 'Esta tarefa não espera nada de você agora.'];
        }
        if (((array) ($passos[$i]['cartoes'] ?? [])) !== [] && in_array($t->tipo, self::TIPOS_DE_CARTAO, true)) {
            return ['ok' => false, 'mensagem' => 'Decida nos cartões: o passo anda sozinho quando nenhum cartão espera mais.'];
        }
        $passos = Passos::feito($passos, $i, 'Feito por você.', null, $hoje);
        $dados = (array) ($t->dados ?? []);
        $dados['feito_por'] = $userId;
        $t->dados = $dados;
        $this->salvar($t, $passos, $hoje);
        $this->avancar($t, $hoje);

        return ['ok' => true, 'mensagem' => $t->estado === Trabalho::FEITO ? 'Tarefa concluída.' : 'Passo marcado como feito.'];
    }

    /**
     * O dono para a tarefa: o gerente não mexe mais nela até ele retomar. Cartões já montados
     * continuam na lista para ele decidir (ou recusar).
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function parar(int $businessId, int $trabalhoId, int $userId, CarbonImmutable $hoje): array
    {
        $t = $this->daEmpresa($businessId, $trabalhoId);
        if ($t === null || $t->estado === Trabalho::FEITO || TrabalhosLongos::cancelado($t)) {
            return ['ok' => false, 'mensagem' => 'Tarefa não encontrada, já concluída ou cancelada.'];
        }
        $dados = (array) ($t->dados ?? []);
        $dados['parado_pelo_dono'] = $userId;
        $t->dados = $dados;
        $t->estado = Trabalho::PARADO;
        $t->motivo = 'Você parou esta tarefa.';
        $t->proxima_acao = 'Retomar quando quiser. Cartões já montados seguem na lista.';
        $t->save();

        return ['ok' => true, 'mensagem' => 'Tarefa parada.'];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function retomar(int $businessId, int $trabalhoId, CarbonImmutable $hoje): array
    {
        $t = $this->daEmpresa($businessId, $trabalhoId);
        if ($t === null || ! self::paradoPeloDono($t)) {
            return ['ok' => false, 'mensagem' => 'Esta tarefa não está parada por você.'];
        }
        $dados = (array) ($t->dados ?? []);
        unset($dados['parado_pelo_dono']);
        $t->dados = $dados;
        $this->salvar($t, (array) $t->passos, $hoje);
        $this->avancar($t, $hoje);

        return ['ok' => true, 'mensagem' => 'Tarefa retomada.'];
    }

    /**
     * O dono orienta a Jana numa tarefa aberta: a orientação entra nos passos, antes do que falta,
     * como "Você orientou: …" (UC-MOTOR-470). Só registra: não envia nada e não muda o estado.
     * Trabalho longo não aceita: o job na fila regrava os passos e a orientação se perderia.
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function orientar(int $businessId, int $trabalhoId, string $texto, CarbonImmutable $agora): array
    {
        $t = $this->daEmpresa($businessId, $trabalhoId);
        $texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
        if ($t === null || ! self::podeMexer($t)) {
            return ['ok' => false, 'mensagem' => 'Esta tarefa não aceita orientação agora.'];
        }
        if ($texto === '') {
            return ['ok' => false, 'mensagem' => 'Escreva a orientação.'];
        }
        $passos = (array) $t->passos;
        $i = Passos::atual($passos) ?? count($passos);
        $n = count(array_filter($passos, static fn (array $p): bool => str_starts_with((string) ($p['chave'] ?? ''), 'orientacao:'))) + 1;
        $nota = Passos::feito([Passos::novo('orientacao:'.$n, 'Você orientou: '.mb_substr($texto, 0, 300), Passos::DONO)], 0, null, null, $agora)[0];
        array_splice($passos, $i, 0, [$nota]);
        $this->salvar($t, $passos, $agora);

        return ['ok' => true, 'mensagem' => 'Anotado.'];
    }

    /**
     * O dono assume a tarefa: os passos que faltam passam a ser dele e o gerente não toca mais nela
     * até ele devolver (UC-MOTOR-471). Quem fazia cada passo fica guardado para a devolução.
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function assumir(int $businessId, int $trabalhoId, int $userId, CarbonImmutable $agora): array
    {
        $t = $this->daEmpresa($businessId, $trabalhoId);
        if ($t === null || ! self::podeMexer($t) || self::paradoPeloDono($t) || self::assumidoPeloDono($t)) {
            return ['ok' => false, 'mensagem' => 'Esta tarefa não pode ser assumida agora.'];
        }
        $passos = (array) $t->passos;
        foreach ($passos as $k => $p) {
            if (($p['estado'] ?? Passos::A_FAZER) !== Passos::FEITO) {
                $passos[$k]['quem_antes'] = (string) ($p['quem'] ?? Passos::GERENTE);
                $passos[$k]['quem'] = Passos::DONO;
            }
        }
        $dados = (array) ($t->dados ?? []);
        $dados['assumido_pelo_dono'] = $userId;
        $t->dados = $dados;
        $this->salvar($t, $passos, $agora);

        return ['ok' => true, 'mensagem' => 'Agora a tarefa está com você. A Jana espera.'];
    }

    /** Devolve à Jana a tarefa assumida: cada passo volta a quem fazia e o gerente segue. @return array{ok: bool, mensagem: string} */
    public function devolver(int $businessId, int $trabalhoId, CarbonImmutable $agora): array
    {
        $t = $this->daEmpresa($businessId, $trabalhoId);
        if ($t === null || ! self::assumidoPeloDono($t)) {
            return ['ok' => false, 'mensagem' => 'Esta tarefa não está com você.'];
        }
        $passos = (array) $t->passos;
        foreach ($passos as $k => $p) {
            if (array_key_exists('quem_antes', $p)) {
                if (($p['estado'] ?? Passos::A_FAZER) !== Passos::FEITO) {
                    $passos[$k]['quem'] = (string) $p['quem_antes'];
                }
                unset($passos[$k]['quem_antes']);
            }
        }
        $dados = (array) ($t->dados ?? []);
        unset($dados['assumido_pelo_dono']);
        $t->dados = $dados;
        $this->salvar($t, $passos, $agora);
        $this->avancar($t, $agora);

        return ['ok' => true, 'mensagem' => 'A tarefa voltou para a Jana.'];
    }

    /**
     * Para a tela: abertas primeiro (precisa de você, trabalhando, parado) e as feitas dos últimos
     * `gerente_feito_dias`.
     *
     * @return list<array<string, mixed>>
     */
    public function lista(int $businessId, CarbonImmutable $hoje): array
    {
        return $this->daTela($businessId, $hoje)->map(fn (Trabalho $t): array => $this->paraTela($t))->all();
    }

    /**
     * As tarefas que a tela mostra, já na ordem dos estados ({@see Trabalho::ESTADOS}) e, dentro
     * de cada estado, a que mudou por último primeiro. Usada pela seção de /forja/motor e pela
     * página Tarefas ({@see PaginaDasTarefas}).
     *
     * @return Collection<int, Trabalho>
     */
    public function daTela(int $businessId, CarbonImmutable $hoje): Collection
    {
        if ($businessId <= 0) {
            return new Collection;
        }
        $hoje = Agenda::noFusoDoApp($hoje);
        $diasFeito = self::diasDoFeito();
        $ordem = array_flip(Trabalho::ESTADOS);

        return Trabalho::query()->where('business_id', $businessId)
            // O artefato montado pela conversa (UC-JUNICA-66) nasce feito: é de Artefatos, não de Tarefas.
            ->where('tipo', '!=', ArtefatosDoDono::TIPO_CONVERSA)
            ->where(static function ($q) use ($hoje, $diasFeito): void {
                $q->whereIn('estado', Trabalho::ABERTOS)
                    ->orWhere(static fn ($q) => $q->where('estado', Trabalho::FEITO)->where('concluido_em', '>=', $hoje->subDays($diasFeito)->startOfDay()));
            })
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(100)->get()
            ->sortBy(static fn (Trabalho $t): int => $ordem[$t->estado] ?? 9, SORT_REGULAR)->values();
    }

    /** Por quantos dias a tarefa feita continua na tela. */
    public static function diasDoFeito(): int
    {
        return max(1, (int) config('projectmgmt.motor.gerente_feito_dias', 7));
    }

    /** @return array<string, mixed> */
    public function paraTela(Trabalho $t): array
    {
        $passos = (array) $t->passos;
        $i = Passos::atual($passos);
        $parado = self::paradoPeloDono($t);
        $doDono = $i !== null && ($passos[$i]['quem'] ?? null) === Passos::DONO;
        $cancelado = TrabalhosLongos::cancelado($t);

        return [
            'id'           => (int) $t->id,
            'tipo'         => (string) $t->tipo,
            'origem'       => (string) $t->origem,
            'titulo'       => (string) $t->titulo,
            'pedido'       => $t->pedido,
            'estado'       => (string) $t->estado,
            'motivo'       => $t->motivo,
            'resultado'    => $t->resultado,
            'proxima_acao' => (string) $t->proxima_acao,
            'passos'       => array_map(static fn (array $p): array => [
                'texto'     => (string) ($p['texto'] ?? ''),
                'quem'      => (string) ($p['quem'] ?? Passos::GERENTE),
                'estado'    => (string) ($p['estado'] ?? Passos::A_FAZER),
                'detalhe'   => $p['detalhe'] ?? null,
                'resultado' => $p['resultado'] ?? null,
                'motivo'    => $p['motivo'] ?? null,
                'cartoes'   => array_map('intval', (array) ($p['cartoes'] ?? [])),
            ], $passos),
            'pode_marcar_feito' => $doDono && ! $parado && ! (in_array($t->tipo, self::TIPOS_DE_CARTAO, true) && ((array) ($passos[$i]['cartoes'] ?? [])) !== []),
            'pode_parar'        => ! $parado && ! $cancelado && $t->estado !== Trabalho::FEITO,
            'pode_retomar'      => $parado,
            'pode_orientar'     => self::podeMexer($t),
            'pode_assumir'      => self::podeMexer($t) && ! $parado && ! self::assumidoPeloDono($t),
            'pode_devolver'     => self::assumidoPeloDono($t),
            'trabalho_longo'    => TrabalhosLongos::paraTela($t),
            'artefato_id'       => self::artefatoDe($t),
            'criado_em'         => $t->created_at?->toIso8601String(),
            'atualizado_em'     => $t->updated_at?->toIso8601String(),
        ];
    }

    /**
     * O arquivo de Artefatos que esta tarefa deixou, para o aviso "Terminei" abrir (charter da tela
     * única, Etapa 6; UC-JUNICA-68): o próprio trabalho longo feito com resultado, ou o arquivo que o
     * pedido de mudança mudou. `null` enquanto não terminou ou quando não deixou arquivo. O trabalho já
     * é da empresa da sessão; quem abre confere de novo (`artefatoAberto`, 404 fora dela).
     */
    public static function artefatoDe(Trabalho $t): ?int
    {
        if ($t->estado !== Trabalho::FEITO) {
            return null;
        }
        $dados = (array) ($t->dados ?? []);
        if ($t->tipo === TrabalhoLongoReceita::TIPO) {
            return is_array($dados['relatorio'] ?? null) ? (int) $t->id : null;
        }
        if ($t->tipo === MudarArtefatoReceita::TIPO) {
            $id = (int) ($dados['artefato_id'] ?? 0);

            return $id > 0 ? $id : null;
        }

        return null;
    }

    public function quantosPrecisamDeVoce(int $businessId): int
    {
        return Trabalho::query()->where('business_id', $businessId)->where('estado', Trabalho::PRECISA_DE_VOCE)->count();
    }

    public static function paradoPeloDono(Trabalho $t): bool
    {
        return isset(((array) ($t->dados ?? []))['parado_pelo_dono']);
    }

    public static function assumidoPeloDono(Trabalho $t): bool
    {
        return isset(((array) ($t->dados ?? []))['assumido_pelo_dono']);
    }

    /** Aberta, não cancelada e fora do trabalho longo (o job regrava os passos). */
    private static function podeMexer(Trabalho $t): bool
    {
        return $t->estado !== Trabalho::FEITO && ! TrabalhosLongos::cancelado($t) && $t->tipo !== TrabalhoLongoReceita::TIPO;
    }

    /**
     * Grava os passos e o estado que sai deles (também usado pelo trabalhador do trabalho longo).
     *
     * @param  list<array<string, mixed>>  $passos
     */
    public function salvar(Trabalho $t, array $passos, CarbonImmutable $hoje): Trabalho
    {
        $a = Passos::andamento($passos);
        $t->passos = $passos;
        if (! self::paradoPeloDono($t)) {
            $t->estado = $a['estado'];
            $t->motivo = $a['motivo'] !== null ? mb_substr($a['motivo'], 0, 300) : null;
            $t->proxima_acao = mb_substr($a['proxima_acao'], 0, 300);
        }
        $t->resultado = $a['resultado'];
        if ($a['estado'] === Trabalho::FEITO && $t->concluido_em === null) {
            $t->concluido_em = Agenda::noFusoDoApp($hoje);
        }
        $t->save();

        return $t;
    }

    private function daEmpresa(int $businessId, int $id): ?Trabalho
    {
        return $businessId > 0 ? Trabalho::query()->where('business_id', $businessId)->whereKey($id)->first() : null;
    }

    private static function exigirEmpresa(int $businessId): void
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório nas tarefas do gerente.');
        }
    }
}
