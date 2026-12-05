<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Http\Controllers\App;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\DocumentoDeSaude;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\ConsentimentosDoApp;
use Modules\NucleoPaciente\Services\Portal\ExtensoesDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;
use Modules\NucleoPaciente\Services\Saude\DocumentosDeSaude;
use Modules\NucleoPaciente\Services\Saude\FontesDeSaude;
use Modules\NucleoPaciente\Services\Saude\RelatorioDoApp;
use Modules\NucleoPaciente\Services\Saude\RemediosDoApp;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Telas de saúde do app do paciente (US-ASSOC-040 a 043 · ADR 0488 D2 · ADR 0487): Meus exercícios,
 * Documentos e Meus remédios, resultado de exame digitado, Relatório e Linha do tempo.
 *
 * Mesmos portões do início do app (AppDoPacienteController): link válido (business assinado no token),
 * PIN aceito ou aparelho lembrado e o consentimento de teleatendimento. Tela sem portão volta ao app,
 * que pede o que falta; ação sem portão responde 404/403 sem dizer nada da pessoa. Tudo é da PRÓPRIA
 * pessoa: documento ou remédio de outro paciente, mesmo da mesma empresa, é 404.
 *
 * O que é de outro módulo (programa, diário, histórico) chega pelo contrato FonteDeSaudeDoApp; o núcleo
 * não lê tabela de outro módulo (ADR 0459 D1).
 */
class SaudeDoAppController extends Controller
{
    public function __construct(
        private readonly AcessoDoPortal $acesso,
        private readonly SessaoDoPortal $sessao,
        private readonly ConsentimentosDoApp $consentimentos,
        private readonly DocumentosDeSaude $documentos,
        private readonly RemediosDoApp $remedios,
    ) {}

    /** Meus exercícios (US-ASSOC-040 · UC-AMB-40): o programa prescrito e a versão leve de dia ruim. */
    public function exercicios(Request $request, string $token): Response|RedirectResponse
    {
        $paciente = $this->pacienteDaTela($request, $token);
        if ($paciente === null) {
            return redirect()->route('nucleopaciente.app.show', ['token' => $token]);
        }

        return Inertia::render('NucleoPaciente/Public/Saude/Exercicios', [
            'token' => $token,
            'barra' => $this->barra($paciente, $token),
            'programa' => app(FontesDeSaude::class)->exercicios($paciente),
        ]);
    }

    /** Documentos e Meus remédios (US-ASSOC-041 e 042 · UC-AMB-41 a 44). */
    public function documentos(Request $request, string $token): Response|RedirectResponse
    {
        $paciente = $this->pacienteDaTela($request, $token);
        if ($paciente === null) {
            return redirect()->route('nucleopaciente.app.show', ['token' => $token]);
        }

        return Inertia::render('NucleoPaciente/Public/Saude/Documentos', [
            'token' => $token,
            'barra' => $this->barra($paciente, $token),
            'tipos' => array_map(fn ($k, $v) => ['valor' => $k, 'rotulo' => $v], array_keys(DocumentoDeSaude::TIPOS), DocumentoDeSaude::TIPOS),
            'documentos' => $this->documentos->lista($paciente, $token),
            'remedios' => $this->remedios->lista($paciente),
            'ler_receita' => $this->remedios->leituraLigada(),
        ]);
    }

    /** Guarda a foto em um toque. `anterior_id` soma uma foto nova ao mesmo documento, sem apagar. 201. */
    public function guardarDocumento(Request $request, string $token): JsonResponse
    {
        $paciente = $this->pacienteDaAcao($request, $token);
        if ($paciente instanceof JsonResponse) {
            return $paciente;
        }
        $dados = $request->validate(DocumentosDeSaude::regras(), DocumentosDeSaude::mensagens());
        $anterior = null;
        if (isset($dados['anterior_id'])) {
            $anterior = $this->documentos->daPessoa($paciente, (int) $dados['anterior_id']);
            if ($anterior === null) {
                return response()->json(['erro' => 'documento_nao_encontrado'], 404);
            }
        }
        $doc = $this->documentos->guardar($paciente, (string) $dados['tipo'], $request->file('arquivo'), $anterior);

        return response()->json(['ok' => true, 'documento' => $this->documentos->linha($doc, $token)], 201);
    }

    /** Serve a foto só para a própria pessoa (dono e empresa conferidos). */
    public function arquivo(Request $request, string $token, int $documento): HttpResponse
    {
        $paciente = $this->pacienteDaAcao($request, $token);
        if ($paciente instanceof JsonResponse) {
            abort($paciente->getStatusCode());
        }
        $doc = $this->documentos->daPessoa($paciente, $documento);
        abort_if($doc === null, 404);
        $c = $this->documentos->conteudo($doc);
        abort_if($c === null, 404);

        return response($c['bytes'], 200, [
            'Content-Type' => $c['mime'],
            'Content-Disposition' => 'inline; filename="documento-'.$doc->id.($c['mime'] === 'application/pdf' ? '.pdf' : '').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Resultado do exame digitado pela pessoa (US-ASSOC-042 · UC-AMB-44). 200 · 409 já digitado ou não é exame. */
    public function digitarExame(Request $request, string $token, int $documento): JsonResponse
    {
        $paciente = $this->pacienteDaAcao($request, $token);
        if ($paciente instanceof JsonResponse) {
            return $paciente;
        }
        $doc = $this->documentos->daPessoa($paciente, $documento);
        if ($doc === null) {
            return response()->json(['erro' => 'documento_nao_encontrado'], 404);
        }
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'valor' => ['required', 'string', 'max:40'],
            'unidade' => ['nullable', 'string', 'max:20'],
        ], ['nome.required' => 'Diga o nome do exame.', 'valor.required' => 'Digite o valor que está no papel.']);
        if (! $this->documentos->digitarExame($doc, $dados['nome'], $dados['valor'], $dados['unidade'] ?? null)) {
            return response()->json(['erro' => 'nao_permitido'], 409);
        }

        return response()->json(['ok' => true, 'documento' => $this->documentos->linha($doc->refresh(), $token)]);
    }

    /** Acrescenta um remédio que a pessoa digitou (US-ASSOC-041 · UC-AMB-42). 201. */
    public function incluirRemedio(Request $request, string $token): JsonResponse
    {
        $paciente = $this->pacienteDaAcao($request, $token);
        if ($paciente instanceof JsonResponse) {
            return $paciente;
        }
        $dados = $request->validate(RemediosDoApp::regras(), ['nome.required' => 'Diga o nome do remédio.']);
        $r = $this->remedios->incluir($paciente, (string) $dados['nome'], $dados['como_toma'] ?? null);

        return response()->json(['ok' => true, 'id' => (int) $r->id], 201);
    }

    /**
     * Leitura da receita pela foto (UC-AMB-43): devolve os itens para conferir, sem gravar nada.
     * Desligada (padrão) = 404, como se não existisse.
     */
    public function lerReceita(Request $request, string $token, int $documento): JsonResponse
    {
        $paciente = $this->pacienteDaAcao($request, $token);
        if ($paciente instanceof JsonResponse) {
            return $paciente;
        }
        $receita = $this->receitaDaPessoa($paciente, $documento);
        if ($receita === null) {
            return response()->json(['erro' => 'nao_encontrado'], 404);
        }

        return response()->json(['itens' => $this->remedios->ler($receita, $this->documentos), 'conferir' => true]);
    }

    /** Grava só os itens que a pessoa conferiu, um a um (UC-AMB-43). Desligada = 404. */
    public function conferirReceita(Request $request, string $token, int $documento): JsonResponse
    {
        $paciente = $this->pacienteDaAcao($request, $token);
        if ($paciente instanceof JsonResponse) {
            return $paciente;
        }
        $receita = $this->receitaDaPessoa($paciente, $documento);
        if ($receita === null) {
            return response()->json(['erro' => 'nao_encontrado'], 404);
        }
        $dados = $request->validate([
            'itens' => ['required', 'array', 'min:1', 'max:30'],
            'itens.*.nome' => ['required', 'string', 'max:120'],
            'itens.*.como_toma' => ['nullable', 'string', 'max:160'],
            'itens.*.conferido' => ['accepted'],
        ], ['itens.*.conferido.accepted' => 'Confira cada remédio antes de pôr na lista.']);

        return response()->json(['ok' => true, 'incluidos' => $this->remedios->incluirConferidos($paciente, $receita, $dados['itens'])], 201);
    }

    /** Relatório para a consulta e Meu histórico (US-ASSOC-043 · UC-AMB-45 e 46). */
    public function relatorio(Request $request, string $token): Response|RedirectResponse
    {
        $paciente = $this->pacienteDaTela($request, $token);
        if ($paciente === null) {
            return redirect()->route('nucleopaciente.app.show', ['token' => $token]);
        }

        return Inertia::render('NucleoPaciente/Public/Saude/Relatorio', [
            'token' => $token,
            'barra' => $this->barra($paciente, $token),
            'periodos' => RelatorioDoApp::PERIODOS,
            'historicos' => app(FontesDeSaude::class)->historicos($paciente, $token),
        ]);
    }

    /** PDF de 30 ou 90 dias, só com contagens (UC-AMB-45). */
    public function relatorioPdf(Request $request, string $token): HttpResponse
    {
        $paciente = $this->pacienteDaAcao($request, $token);
        if ($paciente instanceof JsonResponse) {
            abort($paciente->getStatusCode());
        }
        $dias = (int) $request->query('dias', '30');
        abort_unless(in_array($dias, RelatorioDoApp::PERIODOS, true), 422);

        $contagens = app(RelatorioDoApp::class)->contagens($paciente, $dias);
        $pdf = (string) Pdf::loadView('nucleopaciente::pdf.relatorio-saude', ['c' => $contagens, 'emitido_em' => now()->format('d/m/Y H:i')])
            ->setPaper('a4', 'portrait')->output();

        Auditoria::query()->create([
            'business_id' => (int) $paciente->business_id, 'evento' => 'download', 'ator' => 'paciente', 'paciente_id' => (int) $paciente->id,
            'detalhes' => ['origem' => 'app_paciente', 'formato' => 'relatorio_contagens', 'dias' => $dias, 'sha256' => hash('sha256', $pdf)],
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="relatorio-'.$dias.'-dias-'.now()->format('Ymd').'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** Linha do tempo, só da pessoa, em ordem de data (UC-AMB-47). */
    public function linha(Request $request, string $token): Response|RedirectResponse
    {
        $paciente = $this->pacienteDaTela($request, $token);
        if ($paciente === null) {
            return redirect()->route('nucleopaciente.app.show', ['token' => $token]);
        }

        return Inertia::render('NucleoPaciente/Public/Saude/Linha', [
            'token' => $token,
            'itens' => app(RelatorioDoApp::class)->linhaDoTempo($paciente, $token),
        ]);
    }

    /** Paciente do token com os três portões, ou null (a tela volta ao app, que pede o que falta). */
    /**
     * A barra de baixo do app (fluxo único, 2026-12-05): a mesma do início, para ir de uma aba a outra em 1 toque
     * em vez de voltar ao início. Vem do dono que a oferece (a associação); sem ele, não há barra (fica o "Voltar").
     *
     * @return list<array<string, mixed>>|null
     */
    private function barra(Paciente $paciente, string $token): ?array
    {
        foreach (app(ExtensoesDoPortal::class)->cartoes($paciente, $token) as $c) {
            if (! empty($c['barra']) && is_array($c['barra'])) {
                return array_values($c['barra']);
            }
        }

        return null;
    }

    private function pacienteDaTela(Request $request, string $token): ?Paciente
    {
        $r = $this->pacienteDaAcao($request, $token);

        return $r instanceof Paciente ? $r : null;
    }

    /** 404 link inválido · 403 sem PIN · 403 sem teleatendimento; senão, o paciente do token. */
    private function pacienteDaAcao(Request $request, string $token): Paciente|JsonResponse
    {
        $linha = $this->acesso->resolver($token);
        if ($linha === null) {
            return response()->json(['erro' => 'link_invalido'], 404);
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $paciente = $linha->getRelation('paciente');
        if (! $paciente instanceof Paciente) {
            return response()->json(['erro' => 'link_invalido'], 404);
        }
        if (! $this->consentimentos->vigente($paciente, ConsentimentosDoApp::TELEATENDIMENTO)) {
            return response()->json(['erro' => 'consentimento_pendente'], 403);
        }

        return $paciente;
    }

    /** Receita da própria pessoa, só com a leitura pela foto ligada. */
    private function receitaDaPessoa(Paciente $paciente, int $documento): ?DocumentoDeSaude
    {
        if (! $this->remedios->leituraLigada()) {
            return null;
        }
        $doc = $this->documentos->daPessoa($paciente, $documento);

        return $doc !== null && $doc->tipo === 'receita' ? $doc : null;
    }
}
