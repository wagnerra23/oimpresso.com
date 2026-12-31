<?php

namespace Modules\Jana\Http\Controllers;

use App\Contracts\Ia\LimiteDeIa;
use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\NotaParaLancar;
use App\Contracts\Motor\OrcamentoNaConversa;
use App\Contracts\Motor\TelaDoDono;
use App\Contracts\Motor\TrabalhosLongosDoMes;
use App\Exceptions\LimiteDeIaAtingido;
use App\Services\Jana\RascunhosAoLado;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Ai\Files\Image;
use Modules\Jana\Ai\Agents\LeitorDeNotaAgent;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;
use Modules\Jana\Services\AlertaService;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Modules\Jana\Services\ApuracaoService;
use Modules\Jana\Services\AssuntosDaJana;
use Modules\Jana\Services\CombinadosDoAssunto;
use Modules\Jana\Services\BuscaNasConversas;
use Modules\Jana\Services\IaFora\MonitorDaIa;
use Modules\Jana\Services\Modulos\DesfazerAoLado;
use Modules\Jana\Services\Modulos\FichasAoLado;
use Modules\Jana\Services\Modulos\ModulosConectados;
use Modules\Jana\Services\Modulos\MudouAoLado;
use Modules\Jana\Services\RegistroDoDono;

/**
 * /ia/unica: a Jana numa tela só (RUNBOOK-tela-unica, etapa 2; protótipo jana-unica-page.jsx).
 *
 * Conversa no centro (a mesma de /ia/conversa); Tarefas, Metas e Ajustes ao lado. Nada novo é
 * gravado aqui: cada peça usa a rota que já tinha. A parte do dono só vai ao navegador do dono,
 * conferido no servidor pelo contrato {@see TelaDoDono}.
 */
class TelaUnicaController extends ChatController
{

    public function index(Request $request)
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $userId = auth()->id();

        // Sem empresa na sessão não há conversa. `/ia` traz para cá, então voltar a ele faria um laço.
        abort_unless(self::ligada($businessId), 404);

        // Atalho da tela Chamados (ADR 0507). Quem não tem o canal segue para Tudo.
        if ($request->query('canal') === 'chamados') {
            $canal = app(AssuntosDaJana::class)->conversaDosChamados($businessId, (int) $userId);

            return redirect()->to($request->url() . ($canal ? '?conversa=' . $canal : ''));
        }

        return Inertia::render('Jana/TelaUnica', array_merge(
            $this->shellPropsForDeferred($businessId, $conversa = $this->conversaPedida($request, $businessId, $userId), $userId),
            [
                'conversa'           => $conversa->only(['id', 'titulo', 'status']),
                'mensagens'          => $this->buildMensagensPayload($conversa),
                'sugestoesPendentes' => $this->buildSugestoesPendentesPayload($conversa),
                // A IA não está respondendo: a tela mostra a faixa. Só leitura de cache, vai junto.
                'iaFora'             => $this->iaFora(),
                // No limite de IA do mês a conversa para: a tela diz e o campo trava (UC-IALIM-04).
                'limiteDaIa'         => $this->limiteDaIa($businessId),
                'podeGerenciarMetas' => (bool) $request->user()?->can('jana.metas.manage'),
                // Só mostra o botão; quem abre o caixa confere de novo.
                'podeVerCaixa'       => (bool) $request->user()?->can('financeiro.dashboard.view'),
                // Ajustes › "Conectar meu Claude": a mesma pergunta que a tela dele faz (UC-JUNICA-88).
                'podeConectarClaude' => ConectarClaudeController::podeVer(),
                // Botões "abrir ao lado" a partir da resposta (UC-JUNICA-29). Desligada, o servidor nem manda `ligadas`.
                'telasAoLadoNaConversa' => RegistrosCitados::ligada($businessId),
                // "Fazer um orçamento" no menu "+" do campo só para quem a Jana monta orçamento (UC-JUNICA-51).
                'orcamentoPelaConversa' => $this->orcamentoPelaConversa($businessId, (int) $userId),
                // "Mandar foto de nota" no "+" só para quem lança conta a pagar, com a IA respondendo (UC-JUNICA-65).
                'fotoDeNota'         => self::fotoDeNota($request, $businessId),
                // Artefatos (UC-JUNICA-54); os dados vêm na parte do dono.
                'artefatosLigados'   => \Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono::ligada($businessId),
                'metas'              => Inertia::defer(fn () => app(IndexController::class)->buildMetasPayload($businessId, app(ApuracaoService::class)), 'metas'),
                // Só os módulos que ESTA pessoa pode configurar (ADR 0501); salvar confere de novo.
                'modulos'            => Inertia::defer(fn () => app(ModulosConectados::class)->paraTela($request->user(), $businessId), 'modulos'),
                // Assuntos (UC-JUNICA-55): a lista vem depois; o da conversa aberta vai junto.
                'assuntosLigados'    => $comAssuntos = AssuntosDaJana::ligada($businessId),
                'assunto'            => $comAssuntos ? app(AssuntosDaJana::class)->daConversa($businessId, (int) $userId, (int) $conversa->id) : null,
                // A última conversa do assunto aberto (UC-JUNICA-75): consulta às mensagens, vem depois.
                'ultimaDoAssunto'    => Inertia::defer(fn () => $comAssuntos ? app(AssuntosDaJana::class)->ultimaConversa($businessId, (int) $userId, (int) $conversa->id) : null, 'assunto'),
                'usoDaIa'            => Inertia::defer(fn () => self::usoDaIaNoMes($businessId), 'plano'),
            ],
            $comAssuntos ? ['assuntos' => Inertia::defer(fn () => app(AssuntosDaJana::class)->daPessoa($businessId, (int) $userId), 'assuntos')] : [],
            $this->parteDoDono($request)
        ));
    }

    /** O mesmo contrato que dá à Jana a ferramenta do orçamento: dono e a Forja presente. */
    private function orcamentoPelaConversa(int $businessId, int $userId): bool
    {
        try {
            return app(OrcamentoNaConversa::class)->disponivelPara($businessId, $userId);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** A foto de nota vale aqui: o Financeiro presente e a pessoa lança conta a pagar (UC-JUNICA-65). */
    private static function fotoDeNota(Request $request, int $businessId): bool
    {
        return app()->bound(NotaParaLancar::class) && $request->user() !== null
            && app(NotaParaLancar::class)->disponivelPara($request->user(), $businessId);
    }

    /**
     * "Mandar foto de nota" (UC-JUNICA-65): a Jana lê a foto e o Financeiro guarda o rascunho da conta a pagar, que
     * abre preenchida ao lado. A conta só é gravada no Salvar da tela. A foto não é guardada: só o que foi lido.
     */
    public function lerNota(Request $request, FichasAoLado $fichas): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligada($businessId) && self::fotoDeNota($request, $businessId), 404);
        $foto = $request->validate(['foto' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']])['foto'];

        try {
            $agente = new LeitorDeNotaAgent;
            $lido = $agente->prompt('Leia a nota da foto anexa.', [Image::fromBase64(base64_encode((string) $foto->get()), (string) $foto->getMimeType())]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['erro' => 'Não consegui ler a foto agora. Tente de novo daqui a pouco.'], 503);
        }
        $texto = fn (string $c): ?string => is_string($lido[$c] ?? null) && trim($lido[$c]) !== '' ? trim($lido[$c]) : null;
        $nota = [
            'fornecedor' => (string) $texto('fornecedor'),
            'numero' => $texto('numero'),
            'emissao' => $texto('emissao'),
            'vencimento' => $texto('vencimento'),
            'valor_total' => is_numeric($lido['valor_total'] ?? null) ? (float) $lido['valor_total'] : 0.0,
            'descricao' => $texto('descricao'),
        ];

        $g = app(NotaParaLancar::class)->guardar($request->user(), $businessId, $nota);
        $ficha = $g['ok'] ? $fichas->abrir($request->user(), $businessId, $g['tipo'], $g['id']) : null;
        if ($ficha === null) {
            return response()->json(['erro' => ($g['erro'] ?? 'Não consegui preparar a conta.').' Tire outra foto, de frente e com luz.'], 422);
        }
        $vence = collect($ficha->campos)->firstWhere('chave', 'vencimento')['valor'] ?? 'Não lido';

        return response()->json([
            'resposta' => sprintf(
                'Li a nota de %s: %s, %s. Preenchi a conta a pagar ao lado; nada foi gravado. Confira e toque em Salvar.',
                $nota['fornecedor'], Ficha::reais($nota['valor_total']), $vence === 'Não lido' ? 'sem vencimento escrito' : "vence em {$vence}",
            ),
            'abrir' => ['tipo' => $g['tipo'], 'id' => $g['id'], 'rotulo' => $ficha->titulo, 'valor' => null, 'destaque' => null],
        ], 201);
    }

    /** As tarefas da Jana agora, para a conversa avisar quando uma termina. Só o dono. */
    public function trabalhos(Request $request, TelaDoDono $tela): JsonResponse
    {
        abort_unless($tela->disponivelPara($request), 403);

        return response()->json(['trabalhos' => $tela->trabalhos($request)]);
    }

    /** Um registro de um módulo, para abrir ao lado da conversa. Sem permissão = não existe. */
    public function ficha(Request $request, FichasAoLado $fichas, string $tipo, int $id): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligada($businessId), 404);
        $ficha = $fichas->abrir($request->user(), $businessId, $tipo, $id);
        abort_if($ficha === null, 404);

        return response()->json($ficha->paraTela());
    }

    /**
     * A pessoa salvou na tela ao lado: a conversa recebe a linha do que mudou (UC-JUNICA-33). O "depois" é a
     * ficha relida agora pelo módulo dono, com a permissão da pessoa; conversa e registro só os dela.
     */
    public function mudouAoLado(Request $request, FichasAoLado $fichas, MudouAoLado $mudou, DesfazerAoLado $desfazer, int $id): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(RegistrosCitados::ligada($businessId), 404);
        $dados = $request->validate([
            'tipo' => ['required', 'string', 'max:40'],
            'registro' => ['required', 'integer', 'min:1'],
            'antes' => ['present', 'array', 'max:40'],
            'antes.*.chave' => ['required', 'string', 'max:60'],
            'antes.*.valor' => ['present', 'nullable', 'string', 'max:500'],
        ]);
        $conversa = Conversa::where('business_id', $businessId)->where('user_id', auth()->id())->findOrFail($id);
        $ficha = $fichas->abrir($request->user(), $businessId, $dados['tipo'], (int) $dados['registro']);
        abort_if($ficha === null, 404);

        $antes = array_map(fn (array $c) => ['chave' => $c['chave'], 'valor' => (string) ($c['valor'] ?? '')], $dados['antes']);
        $linha = $mudou->registrar($conversa, $ficha, $antes);

        // UC-JUNICA-38: se o Salvar foi de um rascunho da Jana e o módulo sabe voltar, a conversa oferece Desfazer.
        $oferta = $desfazer->oferta($businessId, (int) auth()->id(), $dados['tipo'], (int) $dados['registro']);

        return response()->json(['linha' => $linha, 'ficha' => $ficha->paraTela(), 'desfazer' => $oferta], $linha === null ? 200 : 201);
    }

    /**
     * "Desfazer" na conversa (UC-JUNICA-38): volta o que a pessoa salvou na tela ao lado a partir do rascunho
     * da Jana, pelo mesmo caminho do módulo dono, e a conversa recebe a linha do que mudou. Conversa, rascunho e
     * registro só os dela, na empresa dela; o módulo confere tempo, permissão e se o registro mudou depois.
     */
    public function desfazerAoLado(Request $request, FichasAoLado $fichas, MudouAoLado $mudou, DesfazerAoLado $desfazer, int $id): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(RegistrosCitados::ligada($businessId), 404);
        $dados = $request->validate([
            'tipo' => ['required', 'string', 'max:40'],
            'registro' => ['required', 'integer', 'min:1'],
            'rascunho' => ['required', 'integer', 'min:1'],
        ]);
        $conversa = Conversa::where('business_id', $businessId)->where('user_id', auth()->id())->findOrFail($id);
        $modulo = $desfazer->doTipo($dados['tipo']);
        $antes = $modulo === null ? null : $fichas->abrir($request->user(), $businessId, $dados['tipo'], (int) $dados['registro']);
        abort_if($modulo === null || $antes === null, 404);

        $r = $modulo->desfazer($request->user(), $businessId, (int) $dados['rascunho'], (int) $dados['registro']);
        if (! $r['ok']) {
            abort_if($r['status'] === 404, 404);

            return response()->json(['message' => $r['erro']], $r['status']);
        }
        $depois = $fichas->abrir($request->user(), $businessId, $dados['tipo'], (int) $dados['registro']) ?? $antes;
        $linha = $mudou->registrar($conversa, $depois, array_map(fn (array $c) => ['chave' => $c['chave'], 'valor' => $c['valor']], $antes->campos));

        return response()->json(['message' => $r['mensagem'], 'linha' => $linha, 'ficha' => $depois->paraTela()]);
    }

    /**
     * Descartar o rascunho da Jana (UC-JUNICA-34): só o aberto da própria pessoa, na própria empresa.
     * O registro não muda. Não é dela, de outra empresa ou já fechado: 404, sem dizer qual.
     */
    public function descartarRascunho(Request $request, RascunhosAoLado $rascunhos, int $id): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless($businessId > 0 && $rascunhos->fechar($businessId, (int) auth()->id(), $id, 'descartado'), 404);

        return response()->json(['ok' => true]);
    }

    /** Novo assunto da pessoa (UC-JUNICA-55): abre a conversa dele. */
    public function criarAssunto(Request $request, AssuntosDaJana $assuntos): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligada($businessId) && AssuntosDaJana::ligada($businessId), 404);
        try {
            $conversa = $assuntos->criar($businessId, (int) auth()->id(), (string) $request->input('nome', ''));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['assunto' => $e->getMessage()]);
        }

        return redirect()->route('jana.unica', ['conversa' => $conversa]);
    }

    /** Esquece um combinado do assunto (UC-JUNICA-56), pela posição em "O que combinamos aqui". */
    public function esquecerCombinado(Request $request, CombinadosDoAssunto $combinados, int $id, int $indice): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligada($businessId) && AssuntosDaJana::ligada($businessId), 404);
        try {
            $combinados->esquecer($businessId, (int) auth()->id(), $id, $indice);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['assunto' => $e->getMessage()]);
        }

        return back();
    }

    /** Apaga um assunto que a pessoa criou (UC-JUNICA-55): as mensagens voltam para Tudo. */
    public function apagarAssunto(Request $request, AssuntosDaJana $assuntos, int $id): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligada($businessId) && AssuntosDaJana::ligada($businessId), 404);
        try {
            $assuntos->apagar($businessId, (int) auth()->id(), $id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['assunto' => $e->getMessage()]);
        }

        return redirect()->route('jana.unica')->with('status', ['success' => 1, 'msg' => 'Assunto apagado. As mensagens dele voltaram para Tudo.']);
    }

    /**
     * Dos registros abertos ao lado, os que têm rascunho da Jana sem salvar (UC-JUNICA-34): trocar de conversa ou
     * fechar a aba pergunta antes. Só os rascunhos da própria pessoa, na própria empresa.
     */
    public function rascunhosAbertos(Request $request, RascunhosAoLado $rascunhos): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(RegistrosCitados::ligada($businessId), 404);
        $dados = $request->validate([
            'registros' => ['present', 'array', 'max:10'],
            'registros.*.tipo' => ['required', 'string', 'max:40'],
            'registros.*.id' => ['required', 'integer', 'min:1'],
        ]);
        $registros = array_map(fn (array $r) => ['tipo' => (string) $r['tipo'], 'id' => (int) $r['id']], $dados['registros']);

        return response()->json(['abertos' => $rascunhos->abertosEntre($businessId, (int) auth()->id(), $registros)]);
    }

    /** "Procurar conversas": título e mensagens, só da própria pessoa na própria empresa. */
    public function buscarConversas(Request $request, BuscaNasConversas $busca): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligada($businessId), 404);

        return response()->json([
            'conversas' => $busca->procurar($businessId, (int) auth()->id(), (string) $request->query('q', '')),
        ]);
    }

    /** Mensagem e volta, ou null com a conversa liberada. */
    private function limiteDaIa(int $businessId): ?array
    {
        $estado = app(LimiteDeIa::class)->estado($businessId);

        return $estado['conversa_parada'] ? ['mensagem' => LimiteDeIaAtingido::mensagem($estado)] : null;
    }

    /**
     * Motivo e começo da queda, ou null com a IA respondendo. O estado é da conta da IA, não da
     * empresa: não leva dado de negócio, e quem não é dono recebe igual (a conversa para para todos).
     *
     * @return array{motivo: string, desde: string}|null
     */
    private function iaFora(): ?array
    {
        $estado = app(MonitorDaIa::class)->estado();

        return $estado === null ? null : ['motivo' => $estado['motivo'], 'desde' => $estado['desde']];
    }

    /**
     * Ajustes › Plano (UC-JUNICA-49): quantas respostas a Jana deu na empresa neste mês, quantos
     * trabalhos longos a empresa pediu ao gerente (Forja, pelo contrato) e a franquia do Pro
     * (`copiloto.pro_franquia`). Conta as mensagens dela nas conversas da empresa da sessão.
     *
     * @return array{respostas: int, trabalhosLongos: int, franquia: array{respostas: int, trabalhosLongos: int}}
     */
    public static function usoDaIaNoMes(int $businessId): array
    {
        $inicio = now()->startOfMonth();

        return [
            'respostas'       => self::respostasNoMes($businessId),
            'trabalhosLongos' => app(TrabalhosLongosDoMes::class)->quantos($businessId, $inicio),
            'franquia'        => [
                'respostas'       => (int) config('copiloto.pro_franquia.respostas', 1000),
                'trabalhosLongos' => (int) config('copiloto.pro_franquia.trabalhos_longos', 100),
            ],
        ];
    }

    /** O uso do mês, da mesma conta que o anel do rodapé e o limite usam (UC-IALIM-01). */
    public static function respostasNoMes(int $businessId): int
    {
        return app(\Modules\Jana\Services\LimiteDeIa\LimiteDeIaDaJana::class)->respostasNoMes($businessId);
    }

    public static function ligada(int $businessId): bool
    {
        // Sem chave por empresa desde 2026-12-17 (decisão [W]: "retire a chave e ligue para todos").
        return $businessId > 0;
    }

    /** `?conversa=ID` abre aquela (só a da própria pessoa, na própria empresa); sem ele, a aberta. */
    /**
     * Em Tudo, as mensagens de hoje dos assuntos da pessoa entram junto, cada uma com o assunto dela para o
     * selo (UC-JUNICA-63). Nas outras conversas, só as dela, como no Chat.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    protected function buildMensagensPayload(Conversa $conversa)
    {
        $daqui = parent::buildMensagensPayload($conversa);
        $dosAssuntos = app(AssuntosDaJana::class)->mensagensEmTudo($conversa);
        if ($dosAssuntos === []) {
            return $daqui;
        }

        return collect($daqui->map(fn ($m) => $m->toArray())->all())->concat($dosAssuntos)
            ->sort(fn (array $a, array $b): int => [CarbonImmutable::parse($a['created_at'])->getTimestamp(), (int) $a['id']]
                <=> [CarbonImmutable::parse($b['created_at'])->getTimestamp(), (int) $b['id']])
            ->values();
    }

    private function conversaPedida(Request $request, int $businessId, $userId): Conversa
    {
        $id = $request->integer('conversa');
        if ($id <= 0) {
            return $this->conversaAtiva($businessId, $userId);
        }

        return Conversa::where('business_id', $businessId)->where('user_id', $userId)->findOrFail($id);
    }

    /**
     * Cartões, tarefas e regras do dono. Quem não é dono recebe `ehDono: false` e, depois da primeira
     * pintura, `responsavel`: os cartões das áreas que o dono passou para ele, ou `null` (ADR 0506, UC-JUNICA-85).
     *
     * Vêm depois da primeira pintura, numa consulta só. Logo depois de uma ação (a resposta traz
     * `status` ou erro) vêm junto, para a lista não piscar a cada aprovação.
     *
     * @return array<string, mixed>
     */
    private function parteDoDono(Request $request): array
    {
        $tela = app(TelaDoDono::class);
        if (! $tela->disponivelPara($request)) {
            return ['ehDono' => false, 'responsavel' => Inertia::defer(fn () => $tela->doResponsavel($request), 'dono')];
        }

        $dados = null;
        $ler = function (string $parte) use (&$dados, $tela, $request) {
            $dados ??= $tela->dados($request);

            return $dados[$parte] ?? null;
        };
        $acabouDeAgir = $request->session()->has('status') || $request->session()->has('errors');

        $props = ['ehDono' => true];
        foreach (TelaDoDono::PARTES as $parte) {
            $props[$parte] = $acabouDeAgir ? fn () => $ler($parte) : Inertia::defer(fn () => $ler($parte), 'dono');
        }
        $businessId = (int) $request->session()->get('user.business_id');
        $props['avisos'] = Inertia::defer(fn () => self::avisosDaJana($businessId), 'dono');
        // Ajustes › Registro (UC-JUNICA-58): o que foi aprovado nos últimos 30 dias.
        if (RegistroDoDono::ligada($businessId)) {
            $userId = (int) $request->user()->id;
            $props['registro'] = Inertia::defer(fn () => app(RegistroDoDono::class)->lista($businessId, $userId, CarbonImmutable::now()), 'dono');
        }

        return $props;
    }

    /**
     * "Avisos da Jana" em Tarefas (UC-JUNICA-45): os desvios de meta que passaram do corte. A conta é
     * a do {@see AlertaService} (a mesma de /ia/alertas e do sino): aqui só filtra o que dispara e
     * escolhe os campos. Só leitura, só a empresa pedida (e as metas da plataforma, como em /ia/alertas).
     *
     * @return list<array{id: int, meta: string, unidade: string, projetado: float, realizado: float, desvio_pct: float, data_ref: string}>
     */
    public static function avisosDaJana(int $businessId): array
    {
        if ($businessId <= 0) {
            return [];
        }
        $avisos = [];
        foreach (app(AlertaService::class)->listar($businessId) as $a) {
            if (! $a['dispara']) {
                continue;
            }
            $avisos[] = [
                'id'         => (int) $a['id'],
                'meta'       => (string) $a['meta'],
                'unidade'    => (string) $a['unidade'],
                'projetado'  => (float) $a['projetado'],
                'realizado'  => (float) $a['realizado'],
                'desvio_pct' => (float) $a['desvio_pct'],
                'data_ref'   => (string) $a['data_ref'],
            ];
        }
        // O maior desvio primeiro.
        usort($avisos, fn (array $x, array $y) => abs($y['desvio_pct']) <=> abs($x['desvio_pct']));

        return $avisos;
    }
}
