<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Services\Questionarios\CatalogoQuestionarios;
use Modules\Fisio\Services\Questionarios\PedidosDeQuestionario;
use Modules\Fisio\Services\Questionarios\PontuacaoQuestionario;
use Modules\Fisio\Services\Questionarios\QuestionariosDaClinica;
use Modules\Fisio\Services\Questionarios\RespostaInvalidaException;

/**
 * Questionários de uso livre na ficha do paciente (US-FISIO-011; ADR 0437 §8).
 *
 * O profissional transcreve as respostas do formulário da versão brasileira validada; a pontuação
 * é calculada AQUI, no servidor (`PontuacaoQuestionario`) — `score` vindo do corpo é ignorado
 * (UC-FPS-13). Questionário bloqueado por licença ou desconhecido é recusado (UC-FPS-14).
 *
 * Só criação: resposta de questionário é dado clínico, não se edita nem se apaga
 * (`SemExclusaoDeDadoClinico`). Paciente de outra empresa: 404 pelo escopo (UC-FPS-15).
 * O resultado é número; o software não o interpreta como conduta (SaMD, ADR 0437 §5).
 */
class QuestionariosController extends Controller
{
    public function store(Request $request, int $id, PontuacaoQuestionario $pontuacao): JsonResponse|RedirectResponse
    {
        // Paciente de outra empresa: 404 pelo escopo, antes de validar (UC-FPS-15).
        $paciente = Patient::daSessaoOuFalha($id);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');

        if ($paciente->estaBloqueado()) {
            throw ValidationException::withMessages(['instrumento' => 'Paciente bloqueado: a ficha é só leitura.']);
        }

        $dados = $request->validate([
            'instrumento' => ['required', 'string'],
            'respostas' => ['required', 'array'],
        ]);

        $instrumento = (string) $dados['instrumento'];
        $clinica = app(QuestionariosDaClinica::class)->doBusiness($biz);
        // De fibromialgia fora de `fisio.instrumentos_liberados` é recusado como os bloqueados (P-03);
        // o que a clínica não usa também.
        if (! CatalogoQuestionarios::disponivel($instrumento, $clinica)) {
            $msg = match (true) {
                in_array($instrumento, CatalogoQuestionarios::BLOQUEADOS, true) => 'Questionário bloqueado até haver licença de uso (ADR 0437 §8).',
                in_array($instrumento, CatalogoQuestionarios::FIBROMIALGIA, true) && ! in_array($instrumento, CatalogoQuestionarios::fibromialgiaLiberados(), true) => 'Questionário não liberado nesta instalação até a licença ser confirmada (ADR 0437 §8).',
                CatalogoQuestionarios::definicao($instrumento) !== null => 'A clínica não usa este questionário. Ligue em Questionários.',
                default => 'Questionário desconhecido.',
            };
            throw ValidationException::withMessages(['instrumento' => $msg]);
        }

        try {
            $resultado = $pontuacao->pontuar($instrumento, $dados['respostas']);
        } catch (RespostaInvalidaException $e) {
            throw ValidationException::withMessages([$e->campo => $e->getMessage()]);
        }

        // Versão do instrumento vem do catálogo, nunca do corpo: o estudo não mistura versões (P-03).
        $versao = CatalogoQuestionarios::definicao($instrumento, $clinica)['versao'] ?? null;

        $questionario = Questionnaire::query()->create([
            'business_id' => $biz,
            'patient_id' => $paciente->id,
            'instrument' => $instrumento,
            'instrument_version' => $versao,
            'origin' => PedidosDeQuestionario::ORIGEM_CLINICA,
            'answers' => [
                'definicao' => CatalogoQuestionarios::VERSAO,
                'versao_instrumento' => $versao,
                'respostas' => $resultado['respostas'],
                'detalhe' => $resultado['detalhe'],
                'registrado_por' => $request->user()->id,
            ],
            'score' => $resultado['escore'],
            'answered_at' => now(),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['id' => $questionario->id, 'score' => $resultado['escore']], 201);
        }

        return back()->with('success', 'Questionário registrado.');
    }

    /**
     * Catálogo dos questionários (protótipo `Questionarios.dc.html`): liberados, só em teste e
     * bloqueados por licença, com a referência e se o texto da versão brasileira já foi conferido.
     * Leitura com `fisio.access` (grupo de rotas). Estático: sem query.
     */
    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $clinica = app(QuestionariosDaClinica::class)->doBusiness($biz);
        $todos = CatalogoQuestionarios::todos($clinica);

        return Inertia::render('Fisio/Questionarios/Index', [
            'instrumentos' => array_values(array_map(fn (array $d) => [
                'codigo' => $d['codigo'],
                'nome' => $d['nome'],
                'regiao' => $d['regiao'],
                'pontuacao' => $d['pontuacao'],
                'faixa_escore' => $d['faixa_escore'],
                'direcao' => $d['direcao'],
                'versao' => $d['versao'] ?? null,
                'texto_pendente' => (bool) $d['texto_pendente'],
                'pronto_para_paciente' => (bool) ($d['pronto_para_paciente'] ?? false),
                'grupo' => in_array($d['codigo'], CatalogoQuestionarios::LIVRES, true) ? 'livre' : 'fibromialgia',
                'liberado' => CatalogoQuestionarios::disponivel((string) $d['codigo']),
                // Escolha da clínica e o texto que ela colou (para editar na tela).
                'ativo' => (bool) $d['ativo'],
                'tipo' => $d['tipo'],
                'n_itens' => count($d['itens']),
                'faixa_item' => $d['faixa_item'],
                'origem' => $d['origem'] ?? 'paciente',
                'texto' => isset($clinica['textos'][$d['codigo']]) ? [
                    'instrucao' => $clinica['textos'][$d['codigo']]['instrucao'] ?? null,
                    'itens' => (array) ($clinica['textos'][$d['codigo']]['itens'] ?? []),
                    'opcoes' => $clinica['textos'][$d['codigo']]['opcoes'] ?? null,
                    'ancoras' => $clinica['textos'][$d['codigo']]['ancoras'] ?? null,
                ] : null,
                'licenca' => $d['licenca'] ?? null,
                'conferido' => $d['conferido'] ?? null,
                'referencias' => $d['referencias'],
            ], $todos)),
            'bloqueados' => CatalogoQuestionarios::BLOQUEADOS,
            'pode_editar' => (bool) $request->user()?->can('fisio.editar'),
        ]);
    }

    /**
     * Pede ao paciente que responda pelo link do portal (protótipo `PacienteQuestionario.dc.html`).
     * Só instrumento com o texto da versão brasileira conferido; pedir de novo devolve o mesmo pedido.
     */
    public function pedir(Request $request, int $id, PedidosDeQuestionario $pedidos): JsonResponse
    {
        $paciente = Patient::daSessaoOuFalha($id);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        if ($paciente->estaBloqueado()) {
            throw ValidationException::withMessages(['instrumento' => 'Paciente bloqueado: a ficha é só leitura.']);
        }
        $dados = $request->validate(['instrumento' => ['required', 'string', 'max:40']]);

        try {
            $pedido = $pedidos->pedir($paciente, (string) $dados['instrumento'], (int) $request->user()->id);
        } catch (RespostaInvalidaException $e) {
            throw ValidationException::withMessages([$e->campo => $e->getMessage()]);
        }

        return response()->json(['id' => $pedido->id, 'instrumento' => $pedido->instrument], $pedido->wasRecentlyCreated ? 201 : 200);
    }

    /** Cancela um pedido ainda não respondido (fica guardado com `cancelled_at`). */
    public function cancelarPedido(Request $request, int $id, int $pedido, PedidosDeQuestionario $pedidos): JsonResponse
    {
        $paciente = Patient::daSessaoOuFalha($id);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        abort_unless($pedidos->cancelar($paciente, $pedido), 404);

        return response()->json(['ok' => true]);
    }

    /**
     * O profissional cola o texto da versão brasileira validada e confirma que é o original
     * (`confirmo`). Fica registrado quem confirmou e quando; incompleto não grava (422 com o que falta).
     */
    public function gravarTexto(Request $request, string $codigo, QuestionariosDaClinica $daClinica): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        abort_if(CatalogoQuestionarios::definicao($codigo) === null || in_array($codigo, CatalogoQuestionarios::BLOQUEADOS, true), 404);
        $dados = $request->validate([
            'confirmo' => ['accepted'],
            'instrucao' => ['nullable', 'string', 'max:1000'],
            'itens' => ['nullable', 'array', 'max:40'],
            'itens.*' => ['nullable', 'string', 'max:1000'],
            'opcoes' => ['nullable', 'array', 'max:11'],
            'opcoes.*' => ['nullable', 'string', 'max:200'],
            'ancoras' => ['nullable', 'array', 'size:2'],
            'ancoras.*' => ['nullable', 'string', 'max:200'],
        ], ['confirmo.accepted' => 'Confirme que é o texto da versão brasileira validada, sem alteração.']);

        $user = $request->user();
        $nome = trim(implode(' ', array_filter([$user->surname ?? null, $user->first_name ?? null, $user->last_name ?? null]))) ?: (string) ($user->username ?? 'usuário '.$user->id);
        $erro = $daClinica->gravarTexto((int) $request->session()->get('user.business_id'), $codigo, $dados, (int) $user->id, $nome);
        if ($erro !== null) {
            throw ValidationException::withMessages(['itens' => $erro]);
        }

        return response()->json(['ok' => true]);
    }

    /** Tira o texto da clínica: o questionário deixa de ir pelo link (respostas já gravadas ficam). */
    public function removerTexto(Request $request, string $codigo, QuestionariosDaClinica $daClinica): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        abort_if(CatalogoQuestionarios::definicao($codigo) === null, 404);
        $daClinica->removerTexto((int) $request->session()->get('user.business_id'), $codigo, (int) $request->user()->id);

        return response()->json(['ok' => true]);
    }

    /** Quais questionários a clínica usa. Só códigos do produto; os bloqueados por licença não entram. */
    public function gravarAtivos(Request $request, QuestionariosDaClinica $daClinica): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $dados = $request->validate([
            'ativos' => ['present', 'array'],
            'ativos.*' => ['string', Rule::in(array_keys(CatalogoQuestionarios::todos()))],
        ]);
        $daClinica->gravarAtivos((int) $request->session()->get('user.business_id'), array_values($dados['ativos']), (int) $request->user()->id);

        return response()->json(['ok' => true]);
    }
}
