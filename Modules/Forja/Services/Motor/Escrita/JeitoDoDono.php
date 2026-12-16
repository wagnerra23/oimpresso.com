<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Escrita;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

/**
 * O gerente escreve do jeito do dono (US-FORJA-016, onda C; UC-MOTOR-250 a 259).
 *
 * 1. Toda mensagem que o dono aprova (cobrança, lembrete, recado a fornecedor, funcionário ou parceiro)
 *    vira uma linha em `forja_motor_edicoes`, com quanto ele mudou do texto. Quando ele editou, o par
 *    "rascunho do motor" e "texto aprovado" fica guardado, por empresa e tipo de mensagem.
 * 2. Os traços de estilo são tirados POR REGRA desses pares ({@see TracosDeEstilo::observar}). Um traço
 *    só é aprendido com pelo menos {@see self::MINIMO_EDICOES} edições que concordam, entre as últimas
 *    {@see self::JANELA} que mexeram naquele ponto, e com {@see self::CONFIANCA_MINIMA} delas concordando:
 *    edições que discordam não ensinam. Um traço aprendido fica até edições novas discordarem, até o
 *    dono esquecer ou recomeçar.
 * 3. O texto montado por regra já sai com os traços ({@see self::aplicar}); a IA que reescreve o miolo do
 *    recado recebe os traços como instrução de estilo ({@see self::instrucao}) e continua com a checagem
 *    de números. Número, valor, data e o marcador do link nunca mudam: se mudassem, fica o texto da regra.
 * 4. O cartão continua mostrando o texto exato, editável, e a aprovação continua pelo hash do texto
 *    visto. Para isso, um cartão já aprovado é refeito no envio com os traços que valiam na hora da
 *    aprovação (`vigente_de`/`vigente_ate`): aprender com a aprovação seguinte não muda o que ele aprovou.
 *    O cartão ainda a decidir sempre mostra o jeito de agora.
 *
 * Só o dono vê e muda o que foi aprendido (tela "Seu jeito de escrever"). Tudo por empresa.
 */
class JeitoDoDono
{
    public const EDICOES = 'forja_motor_edicoes';

    public const TRACOS = 'forja_motor_jeito_tracos';

    /** Edições que concordam para um traço ser aprendido. */
    public const MINIMO_EDICOES = 3;

    /** Parte das edições olhadas que precisa concordar. */
    public const CONFIANCA_MINIMA = 0.7;

    /** Quantas edições recentes que mexeram num ponto contam para ele. */
    public const JANELA = 10;

    /** Quantos pares recentes de um tipo são relidos a cada aprendizado. */
    public const HISTORICO = 300;

    public const MUDOU = 'mudou';
    public const PERDEU = 'perdeu';
    public const ESQUECIDO = 'esquecido';
    public const RECOMECOU = 'recomecou';

    /** O tipo de mensagem em palavras, para a tela. */
    public const ROTULOS = [
        'cobrar_cliente'                => 'Cobrança',
        'lembrar_antes_vencimento'      => 'Lembrete antes do vencimento',
        'lembrar_orcamento'             => 'Lembrete de orçamento',
        'reativar_cliente'              => 'Cliente parado',
        'avisar_atraso_os'              => 'Aviso de atraso',
        'mensagem_a_pessoa:fornecedor'  => 'Recado a fornecedor',
        'mensagem_a_pessoa:funcionario' => 'Recado a funcionário',
        'mensagem_a_pessoa:parceiro'    => 'Recado a parceiro',
    ];

    public static function instalado(): bool
    {
        return Schema::hasTable(self::TRACOS) && Schema::hasTable(self::EDICOES);
    }

    /** acao_tipo da tarefa; no recado, também o tipo da pessoa (fornecedor, funcionário, parceiro). */
    public static function tipoDaMensagem(string $acaoTipo, ?string $tipoDaPessoa = null): string
    {
        return $acaoTipo === MensagemAPessoaAcao::ACAO && $tipoDaPessoa !== null && $tipoDaPessoa !== ''
            ? $acaoTipo.':'.$tipoDaPessoa
            : $acaoTipo;
    }

    // ── usar o jeito na redação ───────────────────────────────────────────

    /**
     * Os traços que valem para o texto desta tarefa: os de agora, se ela ainda espera o dono; os da hora
     * da aprovação, se já foi decidida (o texto que ele aprovou não muda depois).
     *
     * @return list<array{id: int, traco: string, chave: string, valor: string, edicoes: int, observadas: int, confianca: float}>
     */
    public function tracos(int $businessId, string $tipo, ?Tarefa $tarefa = null): array
    {
        if ($businessId <= 0 || ! self::instalado()) {
            return [];
        }
        $q = DB::table(self::TRACOS)->where('business_id', $businessId)->where('tipo', $tipo);
        $decidida = $tarefa !== null && $tarefa->status !== Tarefa::PROPOSTA ? $tarefa->getRawOriginal('decidida_em') : null;
        if (is_string($decidida) && $decidida !== '') {
            // O que valia antes da aprovação (o traço aprendido NA aprovação fica de fora).
            $q->where('vigente_de', '<', $decidida)
                ->where(fn ($w) => $w->whereNull('vigente_ate')->orWhere('vigente_ate', '>=', $decidida));
        } else {
            $q->whereNull('vigente_ate');
        }

        return $q->orderBy('id')->get()->map(static fn (object $r): array => [
            'id'         => (int) $r->id,
            'traco'      => (string) $r->traco,
            'chave'      => (string) $r->chave,
            'valor'      => (string) $r->valor,
            'edicoes'    => (int) $r->edicoes,
            'observadas' => (int) $r->observadas,
            'confianca'  => (float) $r->confianca,
        ])->values()->all();
    }

    /**
     * O texto montado por regra, do jeito do dono. Nunca lança: qualquer problema, fica o texto da regra.
     * Se algum número, valor, data ou o marcador do link mudasse, também fica o texto da regra.
     *
     * @return array{texto: string, aplicados: list<string>} aplicados = traços que mudaram o texto
     */
    public function aplicar(int $businessId, string $tipo, ?Tarefa $tarefa, string $texto, ?string $nome): array
    {
        try {
            $tracos = $this->tracos($businessId, $tipo, $tarefa);
            if ($tracos === []) {
                return ['texto' => $texto, 'aplicados' => []];
            }
            $r = TracosDeEstilo::aplicar($texto, $tracos, $nome);
            $despedidas = array_map(
                static fn (array $x): string => TracosDeEstilo::comNome($x['valor'], $nome),
                array_values(array_filter($tracos, static fn (array $x): bool => $x['traco'] === TracosDeEstilo::DESPEDIDA)),
            );
            if ($r['aplicados'] === []
                || mb_strlen($r['texto']) > MensagemDoDono::LIMITE_CARACTERES
                || ! TracosDeEstilo::conteudoIntacto($texto, $r['texto'], $despedidas)) {
                return ['texto' => $texto, 'aplicados' => []];
            }

            return $r;
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] jeito do dono não aplicado; fica o texto da regra', ['business_id' => $businessId, 'tipo' => $tipo, 'erro' => $e->getMessage()]);

            return ['texto' => $texto, 'aplicados' => []];
        }
    }

    /**
     * Para o `preparado` da ação: o texto já com o jeito e a lista do que foi ajustado (a linha do cartão).
     *
     * @return array{texto: string, jeito: list<string>}
     */
    public function noJeito(int $businessId, string $tipo, ?Tarefa $tarefa, string $texto, ?string $nome): array
    {
        $r = $this->aplicar($businessId, $tipo, $tarefa, $texto, $nome);
        $rotulos = array_values(array_unique(array_map(static fn (string $t): string => TracosDeEstilo::rotuloNoCartao($t), $r['aplicados'])));

        return ['texto' => $r['texto'], 'jeito' => $rotulos];
    }

    /** O jeito do dono como instrução de estilo para a IA que reescreve ('' = nada aprendido). */
    public function instrucao(int $businessId, string $tipo): string
    {
        try {
            return TracosDeEstilo::instrucao($this->tracos($businessId, $tipo));
        } catch (\Throwable) {
            return '';
        }
    }

    // ── aprender com as aprovações ────────────────────────────────────────

    /**
     * Guarda a aprovação de uma mensagem pelo dono e, se ele editou, aprende de novo os traços do tipo.
     * Chamado pela DecisaoDoDono depois de conferir o hash do texto visto.
     *
     * @param  array<string, mixed>  $base  o `preparado` que o cartão mostrou (status pronto)
     * @param  string|null  $editada  o texto do dono (null = aprovou o texto do sistema)
     */
    public function registrar(int $businessId, Tarefa $tarefa, array $base, ?string $editada, int $userId): void
    {
        if ($businessId <= 0 || ! self::instalado() || ($base['status'] ?? null) !== 'pronto') {
            return;
        }
        $tipo = self::tipoDaMensagem((string) $tarefa->acao_tipo, isset($base['destinatario']['tipo']) ? (string) $base['destinatario']['tipo'] : null);
        $rascunho = MensagemDoDono::normalizar((string) ($base['mensagem'] ?? ''));
        $aprovado = $editada !== null ? MensagemDoDono::normalizar($editada) : $rascunho;
        $editou = $aprovado !== $rascunho;
        $agora = Carbon::now();

        DB::table(self::EDICOES)->insert([
            'business_id' => $businessId,
            'tarefa_id'   => (int) $tarefa->id,
            'tipo'        => $tipo,
            'editou'      => $editou,
            'proporcao'   => $editou ? TracosDeEstilo::proporcao($rascunho, $aprovado) : 0,
            'ajustado'    => ((array) ($base['jeito'] ?? [])) !== [],
            'rascunho'    => $editou ? $rascunho : null,
            'aprovado'    => $editou ? $aprovado : null,
            'nome'        => TracosDeEstilo::primeiroNome(self::nomeDaSaudacao($base)),
            'user_id'     => $userId > 0 ? $userId : null,
            'created_at'  => $agora,
            'updated_at'  => $agora,
        ]);

        if ($editou) {
            $this->reaprender($businessId, $tipo);
        }
    }

    /**
     * O nome com que o texto cumprimenta: no recado, o da saudação (empresa não tem nome de pessoa);
     * no cliente, o do cadastro (a saudação usa o primeiro nome dele).
     *
     * @param  array<string, mixed>  $base
     */
    private static function nomeDaSaudacao(array $base): ?string
    {
        if (isset($base['campos']['saudacao'])) {
            return (string) $base['campos']['saudacao'];
        }

        return isset($base['destinatario']['nome']) ? (string) $base['destinatario']['nome'] : null;
    }

    /**
     * Relê os pares do tipo e acerta os traços aprendidos: novo traço entra, traço que mudou de valor é
     * trocado, traço que as edições recentes desmentem sai. Traço sem edição nova que o desminta fica.
     */
    public function reaprender(int $businessId, string $tipo): void
    {
        if ($businessId <= 0 || ! self::instalado()) {
            return;
        }
        $cortes = $this->cortes($businessId, $tipo);
        $geral = $cortes['*'] ?? 0;
        $corte = static fn (string $chave): int => max($geral, $cortes[$chave] ?? 0);

        $pares = DB::table(self::EDICOES)
            ->where('business_id', $businessId)
            ->where('tipo', $tipo)
            ->where('editou', true)
            ->where('id', '>', $geral)
            ->orderByDesc('id')
            ->limit(self::HISTORICO)
            ->get(['id', 'rascunho', 'aprovado', 'nome']);

        $lidos = [];
        foreach ($pares as $p) {
            $r = (string) $p->rascunho;
            $a = (string) $p->aprovado;
            $nome = $p->nome !== null ? (string) $p->nome : null;
            $lidos[] = [
                'id'     => (int) $p->id,
                'obs'    => TracosDeEstilo::observar($r, $a, $nome),
                'norm_r' => TracosDeEstilo::normalizar($r, $nome),
                'norm_a' => TracosDeEstilo::normalizar($a, $nome),
            ];
        }

        /** @var array<string, array{traco: string, valor: string, edicoes: int, observadas: int, confianca: float, aprendido: bool}> $contas */
        $contas = [];

        // Traços de um valor só: entre as últimas edições que mexeram naquele ponto, o valor que mais aparece.
        foreach (TracosDeEstilo::ESCALARES as $traco) {
            $grupos = [];
            $vistas = 0;
            foreach ($lidos as $l) {
                if ($l['id'] <= $corte($traco) || ! array_key_exists($traco, $l['obs']['escalares'])) {
                    continue;
                }
                $valor = $l['obs']['escalares'][$traco];
                $c = TracosDeEstilo::canonico($valor);
                $grupos[$c] ??= ['valor' => $valor, 'n' => 0]; // o literal da edição mais nova do grupo
                $grupos[$c]['n']++;
                if (++$vistas >= self::JANELA) {
                    break;
                }
            }
            if ($vistas === 0) {
                continue;
            }
            uasort($grupos, static fn (array $x, array $y): int => $y['n'] <=> $x['n']);
            $topo = reset($grupos);
            $contas[$traco] = $this->conta($traco, (string) $topo['valor'], (int) $topo['n'], $vistas);
        }

        // Frases: candidata é a que foi cortada (ou posta) em pelo menos MINIMO_EDICOES pares.
        $candidatas = [];
        foreach ($lidos as $l) {
            foreach ($l['obs']['frases'] as $chave => $f) {
                if ($l['id'] <= $corte($chave)) {
                    continue;
                }
                $candidatas[$chave] ??= ['traco' => $f['traco'], 'frase' => $f['frase'], 'normal' => $f['normal'], 'vezes' => 0];
                $candidatas[$chave]['vezes']++;
            }
        }
        foreach ($candidatas as $chave => $cand) {
            if ($cand['vezes'] < self::MINIMO_EDICOES) {
                continue;
            }
            $concordam = 0;
            $vistas = 0;
            foreach ($lidos as $l) {
                if ($l['id'] <= $corte($chave)) {
                    continue;
                }
                [$noRascunho, $noAprovado] = TracosDeEstilo::presenca($l['norm_r'], $l['norm_a'], $cand['normal']);
                $voto = $cand['traco'] === TracosDeEstilo::CORTA
                    // corta: estava e saiu = concorda; estava e ficou, ou ele pôs de volta = discorda
                    ? match (true) { $noRascunho && ! $noAprovado => true, $noRascunho || $noAprovado => false, default => null }
                    // acrescenta: não estava e ele pôs = concorda; não pôs, ou tirou = discorda
                    : match (true) { ! $noRascunho && $noAprovado => true, ! $noAprovado => false, default => null };
                if ($voto === null) {
                    continue;
                }
                $vistas++;
                $concordam += $voto ? 1 : 0;
                if ($vistas >= self::JANELA) {
                    break;
                }
            }
            if ($vistas > 0) {
                $contas[$chave] = $this->conta($cand['traco'], $cand['frase'], $concordam, $vistas);
            }
        }

        $this->acertar($businessId, $tipo, $contas);
    }

    /** @return array{traco: string, valor: string, edicoes: int, observadas: int, confianca: float, aprendido: bool} */
    private function conta(string $traco, string $valor, int $concordam, int $vistas): array
    {
        $confianca = $vistas > 0 ? round($concordam / $vistas, 3) : 0.0;

        return [
            'traco'      => $traco,
            'valor'      => $valor,
            'edicoes'    => $concordam,
            'observadas' => $vistas,
            'confianca'  => $confianca,
            'aprendido'  => $concordam >= self::MINIMO_EDICOES && $confianca >= self::CONFIANCA_MINIMA,
        ];
    }

    /**
     * Grava o resultado do aprendizado nas linhas de traço, abrindo e fechando a vigência.
     *
     * @param  array<string, array{traco: string, valor: string, edicoes: int, observadas: int, confianca: float, aprendido: bool}>  $contas
     */
    private function acertar(int $businessId, string $tipo, array $contas): void
    {
        $agora = Carbon::now();
        $vigentes = DB::table(self::TRACOS)
            ->where('business_id', $businessId)
            ->where('tipo', $tipo)
            ->whereNull('vigente_ate')
            ->get()
            ->keyBy('chave');

        foreach ($contas as $chave => $c) {
            $atual = $vigentes->get($chave);
            if ($atual !== null) {
                $mesmoValor = TracosDeEstilo::canonico((string) $atual->valor) === TracosDeEstilo::canonico($c['valor']);
                if ($c['aprendido'] && $mesmoValor) {
                    // Mesmo traço: só as contas mudam (o texto, e o hash dos cartões, não).
                    DB::table(self::TRACOS)->where('business_id', $businessId)->where('id', $atual->id)
                        ->update(['edicoes' => $c['edicoes'], 'observadas' => $c['observadas'], 'confianca' => $c['confianca'], 'updated_at' => $agora]);

                    continue;
                }
                $this->fechar($businessId, (int) $atual->id, $c['aprendido'] ? self::MUDOU : self::PERDEU, null, null, $agora);
            }
            if ($c['aprendido']) {
                DB::table(self::TRACOS)->insert([
                    'business_id' => $businessId,
                    'tipo'        => $tipo,
                    'traco'       => $c['traco'],
                    'chave'       => $chave,
                    'valor'       => $c['valor'],
                    'edicoes'     => $c['edicoes'],
                    'observadas'  => $c['observadas'],
                    'confianca'   => $c['confianca'],
                    'vigente_de'  => $agora,
                    'created_at'  => $agora,
                    'updated_at'  => $agora,
                ]);
                Log::info('forja.motor.jeito.aprendido', ['business_id' => $businessId, 'tipo' => $tipo, 'traco' => $c['traco'], 'edicoes' => $c['edicoes']]);
            }
        }
    }

    private function fechar(int $businessId, int $id, string $fim, ?int $corte, ?int $userId, Carbon $agora): void
    {
        DB::table(self::TRACOS)->where('business_id', $businessId)->where('id', $id)->whereNull('vigente_ate')->update([
            'vigente_ate' => $agora,
            'fim'         => $fim,
            'corte_id'    => $corte,
            'mudado_por'  => $userId,
            'updated_at'  => $agora,
        ]);
    }

    /**
     * A última edição antes de cada "esquecer" (por chave) e do último "recomeçar" ('*'): o aprendizado
     * só olha edições depois dela, para o traço esquecido não voltar com as mesmas edições.
     *
     * @return array<string, int>
     */
    private function cortes(int $businessId, string $tipo): array
    {
        $linhas = DB::table(self::TRACOS)
            ->where('business_id', $businessId)
            ->whereIn('fim', [self::ESQUECIDO, self::RECOMECOU])
            ->whereNotNull('corte_id')
            ->where(fn ($w) => $w->where('tipo', $tipo)->orWhere('tipo', '*'))
            ->get(['tipo', 'chave', 'fim', 'corte_id']);
        $saida = [];
        foreach ($linhas as $l) {
            $chave = $l->fim === self::RECOMECOU ? '*' : (string) $l->chave;
            $saida[$chave] = max($saida[$chave] ?? 0, (int) $l->corte_id);
        }

        return $saida;
    }

    private function ultimaEdicao(int $businessId): int
    {
        return (int) DB::table(self::EDICOES)->where('business_id', $businessId)->max('id');
    }

    // ── o dono muda o que foi aprendido ───────────────────────────────────

    /**
     * Esquece um traço: deixa de valer agora e só volta com edições novas que concordem.
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function esquecer(int $businessId, int $tracoId, int $userId): array
    {
        if ($businessId <= 0 || $tracoId <= 0 || ! self::instalado()) {
            return ['ok' => false, 'mensagem' => 'Não achei esse jeito de escrever.'];
        }
        $traco = DB::table(self::TRACOS)->where('business_id', $businessId)->where('id', $tracoId)->whereNull('vigente_ate')->first();
        if ($traco === null || (string) $traco->tipo === '*') {
            return ['ok' => false, 'mensagem' => 'Não achei esse jeito de escrever.'];
        }
        $this->fechar($businessId, (int) $traco->id, self::ESQUECIDO, $this->ultimaEdicao($businessId), $userId, Carbon::now());

        return ['ok' => true, 'mensagem' => 'Esquecido. Os próximos rascunhos saem sem isso: '.TracosDeEstilo::descrever((string) $traco->traco, (string) $traco->valor).'.'];
    }

    /**
     * Recomeça do zero: todo traço deixa de valer e as edições de antes não ensinam mais. As edições
     * continuam guardadas (a medição de quanto ele edita não se perde).
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function recomecar(int $businessId, int $userId): array
    {
        if ($businessId <= 0 || ! self::instalado()) {
            return ['ok' => false, 'mensagem' => 'Não deu para recomeçar agora.'];
        }
        $agora = Carbon::now();
        $corte = $this->ultimaEdicao($businessId);
        DB::transaction(function () use ($businessId, $userId, $agora, $corte): void {
            $ids = DB::table(self::TRACOS)->where('business_id', $businessId)->whereNull('vigente_ate')->where('tipo', '!=', '*')->pluck('id');
            foreach ($ids as $id) {
                $this->fechar($businessId, (int) $id, self::RECOMECOU, $corte, $userId, $agora);
            }
            // A marca do recomeço (vale para todos os tipos), já fechada: nunca é aplicada.
            DB::table(self::TRACOS)->insert([
                'business_id' => $businessId,
                'tipo'        => '*',
                'traco'       => '*',
                'chave'       => '*',
                'valor'       => '',
                'vigente_de'  => $agora,
                'vigente_ate' => $agora,
                'fim'         => self::RECOMECOU,
                'corte_id'    => $corte,
                'mudado_por'  => $userId,
                'created_at'  => $agora,
                'updated_at'  => $agora,
            ]);
        });

        return ['ok' => true, 'mensagem' => 'Recomeçado. O gerente volta a escrever no jeito padrão e aprende de novo com as suas próximas edições.'];
    }

    // ── tela ──────────────────────────────────────────────────────────────

    /**
     * A seção "Seu jeito de escrever": o que foi aprendido em linguagem simples, quantas edições
     * ensinaram cada traço e a tendência de quanto o dono edita. Null para quem não é o dono.
     *
     * @return array{tipos: list<array{tipo: string, rotulo: string, tracos: list<array{id: int, texto: string, edicoes: int, observadas: int, confianca: int}>}>, edicoes: int, aprovacoes: int, tendencia: array{texto: string, suficiente: bool, recente: ?int, anterior: ?int}}|null
     */
    public function paraTela(int $businessId, int $userId): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || ! self::instalado() || ! app(DonoDaEmpresa::class)->confere($businessId, $userId)) {
            return null;
        }
        $linhas = DB::table(self::TRACOS)
            ->where('business_id', $businessId)
            ->whereNull('vigente_ate')
            ->where('tipo', '!=', '*')
            ->orderBy('tipo')
            ->orderBy('id')
            ->get();
        $tipos = [];
        foreach ($linhas as $l) {
            $tipo = (string) $l->tipo;
            $tipos[$tipo] ??= ['tipo' => $tipo, 'rotulo' => self::ROTULOS[$tipo] ?? $tipo, 'tracos' => []];
            $tipos[$tipo]['tracos'][] = [
                'id'         => (int) $l->id,
                'texto'      => TracosDeEstilo::descrever((string) $l->traco, (string) $l->valor),
                'edicoes'    => (int) $l->edicoes,
                'observadas' => (int) $l->observadas,
                'confianca'  => (int) round(((float) $l->confianca) * 100),
            ];
        }
        $base = DB::table(self::EDICOES)->where('business_id', $businessId);

        return [
            'tipos'      => array_values($tipos),
            'edicoes'    => (clone $base)->where('editou', true)->count(),
            'aprovacoes' => (clone $base)->count(),
            'tendencia'  => $this->tendencia($businessId),
        ];
    }

    /**
     * Quanto o dono muda do texto, em média, nas aprovações mais recentes contra as de antes (todas as
     * mensagens aprovadas por ele contam, editadas ou não).
     *
     * @return array{texto: string, suficiente: bool, recente: ?int, anterior: ?int}
     */
    public function tendencia(int $businessId): array
    {
        if ($businessId <= 0 || ! self::instalado()) {
            return ['texto' => 'Nenhuma mensagem aprovada ainda.', 'suficiente' => false, 'recente' => null, 'anterior' => null];
        }
        $proporcoes = DB::table(self::EDICOES)
            ->where('business_id', $businessId)
            ->orderByDesc('id')
            ->limit(2 * self::JANELA)
            ->pluck('proporcao')
            ->map(static fn ($p): float => (float) $p)
            ->all();
        $n = count($proporcoes);
        if ($n === 0) {
            return ['texto' => 'Nenhuma mensagem aprovada ainda.', 'suficiente' => false, 'recente' => null, 'anterior' => null];
        }
        if ($n < 6) {
            return ['texto' => 'Ainda poucas aprovações para ver se você edita menos ('.$n.' até agora).', 'suficiente' => false, 'recente' => null, 'anterior' => null];
        }
        $metade = intdiv($n, 2);
        $recentes = array_slice($proporcoes, 0, $metade);
        $antes = array_slice($proporcoes, $metade, $metade);
        $r = (int) round(100 * array_sum($recentes) / count($recentes));
        $a = (int) round(100 * array_sum($antes) / count($antes));
        $rumo = match (true) {
            $r < $a => ' Você está editando menos.',
            $r > $a => ' Você está editando mais.',
            default => ' Você edita o mesmo tanto.',
        };

        return [
            'texto'      => sprintf('Nas últimas %d aprovações você mudou em média %d%% do texto; nas %d anteriores, %d%%.', $metade, $r, $metade, $a).$rumo,
            'suficiente' => true,
            'recente'    => $r,
            'anterior'   => $a,
        ];
    }
}
