<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Http\Controllers\App;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\NucleoPaciente\Entities\LembreteDoApp;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\AutorizacoesDasOrigens;
use Modules\NucleoPaciente\Services\Portal\ConsentimentosDoApp;
use Modules\NucleoPaciente\Services\Portal\DiarioDoApp;
use Modules\NucleoPaciente\Services\Portal\LembretesDoApp;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * O "Hoje" do app do paciente (US-ASSOC-039 · US-ASSOC-047 · US-NP-018 passo d): o diário do dia, o dia
 * de crise, os lembretes que a pessoa liga e as autorizações dos outros donos (a associação).
 *
 * Mesmos portões do início (`AppDoPacienteController`): link válido (business assinado no token), PIN
 * aceito e o consentimento de teleatendimento vigente. Respostas: 404 `link_invalido` · 403 `pin_pendente`
 * · 403 `sem_consentimento` · 422 fora da lista. O diário é da pessoa: nada aqui lê ou grava fora do
 * paciente do token.
 */
class HojeDoAppController extends Controller
{
    public const CANAL = 'app';

    public function __construct(
        private readonly AcessoDoPortal $acesso,
        private readonly SessaoDoPortal $sessao,
        private readonly ConsentimentosDoApp $consentimentos,
        private readonly DiarioDoApp $diario,
    ) {}

    /** Dor de hoje (0 a 10), a única obrigatória. 201 registrou · 200 trocou ou reenvio já aplicado. */
    public function dor(Request $request, string $token): JsonResponse
    {
        $p = $this->portao($request, $token);
        if ($p instanceof JsonResponse) {
            return $p;
        }
        $dados = $request->validate([
            'dor' => ['required', 'integer', 'between:0,10'],
            'chave' => ['nullable', 'string', 'max:64'],
        ]);
        $r = $this->diario->registrarDor($p, (int) $dados['dor'], isset($dados['chave']) ? (string) $dados['chave'] : null);

        return response()->json(['dia' => $this->diario->resumo($r['dia'])], $r['criado'] ? 201 : 200);
    }

    /** Uma resposta opcional, uma pergunta por vez. Pular não chama nada. 200 · 422 fora da lista. */
    public function responder(Request $request, string $token): JsonResponse
    {
        $p = $this->portao($request, $token);
        if ($p instanceof JsonResponse) {
            return $p;
        }
        $pergunta = $request->input('pergunta');
        $resposta = $request->input('resposta');
        if (! is_string($pergunta) || ! is_string($resposta)) {
            throw ValidationException::withMessages(['resposta' => 'Escolha uma das opções.']);
        }
        $r = $this->diario->responder($p, $pergunta, $resposta);

        return response()->json(['dia' => $this->diario->resumo($r['dia'])]);
    }

    /** "Estou em crise": um toque, sem formulário. Devolve o caminho de urgência (texto fixo). */
    public function crise(Request $request, string $token): JsonResponse
    {
        $p = $this->portao($request, $token);
        if ($p instanceof JsonResponse) {
            return $p;
        }
        $r = $this->diario->marcarCrise($p);

        return response()->json([
            'dia' => $this->diario->resumo($r['dia']),
            'urgencia' => array_values((array) config('nucleopaciente.diario.urgencia', [])),
        ], $r['criado'] ? 201 : 200);
    }

    /** Liga ou desliga o lembrete do diário ou do remédio. Vale na hora. */
    public function lembrete(Request $request, string $token, string $tipo): JsonResponse
    {
        $p = $this->portao($request, $token);
        if ($p instanceof JsonResponse) {
            return $p;
        }
        if (! in_array($tipo, LembreteDoApp::TIPOS, true)) {
            return response()->json(['erro' => 'tipo_invalido'], 422);
        }
        $request->validate([
            'ligado' => ['required', 'boolean'],
            'horario' => ['nullable', 'string', \Illuminate\Validation\Rule::in(LembretesDoApp::horariosPossiveis())],
        ]);
        $lembretes = app(LembretesDoApp::class);
        $lembretes->mudar($p, $tipo, $request->boolean('ligado'), $request->filled('horario') ? (string) $request->input('horario') : null);

        return response()->json(['lembretes' => $lembretes->situacao($p), 'horarios' => $lembretes->horarios($p)]);
    }

    /** Autorização de outro dono (a associação), na mesma tela das do app. 200 · 404 desconhecida · 422 não mudável. */
    public function autorizacao(Request $request, string $token, string $origem, string $finalidade): JsonResponse
    {
        $p = $this->portao($request, $token, false);
        if ($p instanceof JsonResponse) {
            return $p;
        }
        $request->validate(['ligado' => ['required', 'boolean']]);
        $origens = app(AutorizacoesDasOrigens::class);
        $r = $origens->mudar($p, $origem, $finalidade, $request->boolean('ligado'));
        if ($r === null) {
            return response()->json(['erro' => 'origem_desconhecida'], 404);
        }
        if ($r === false) {
            return response()->json(['erro' => 'nao_mudavel'], 422);
        }

        return response()->json(['autorizacoes' => $origens->lista($p)]);
    }

    /**
     * Link, PIN e (quando pedido) o teleatendimento. As autorizações dos outros donos não exigem o
     * teleatendimento: são da relação com a associação, não do tratamento.
     */
    private function portao(Request $request, string $token, bool $exigeTratamento = true): Paciente|JsonResponse
    {
        $linha = $this->acesso->resolver($token);
        if ($linha === null) {
            return response()->json(['erro' => 'link_invalido'], 404);
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $paciente = $linha->getRelation('paciente');
        abort_unless($paciente instanceof Paciente, 404);
        if ($exigeTratamento && ! $this->consentimentos->vigente($paciente, ConsentimentosDoApp::TELEATENDIMENTO)) {
            return response()->json(['erro' => 'sem_consentimento'], 403);
        }

        return $paciente;
    }
}
