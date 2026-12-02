<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Documentos\DocumentosDaClinica;
use Modules\Fisio\Services\Documentos\ModelosDeDocumento;
use Modules\Fisio\Services\Documentos\PdfDoDocumento;
use Modules\Fisio\Services\Documentos\SessoesRealizadas;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Recepção (US-FISIO-085, UC-FRC-01..05): a declaração de comparecimento sem abrir a ficha.
 *
 * Portão: `FisioRecepcaoLiberada` (pacote + `fisio.recepcao` ou `fisio.access`). A recepção vê do
 * paciente só o NOME, e das sessões só data e horário — nada de queixa, prontuário, programa ou
 * documento clínico (sem acesso clínico). Emite e reimprime só a declaração de comparecimento;
 * documento clínico pela rota da recepção é 404.
 *
 * Paciente de outra empresa: 404 (escopo do model; `business_id` da sessão).
 */
class RecepcaoController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $pacienteId = ctype_digit((string) $request->query('paciente', '')) ? (int) $request->query('paciente') : null;
        $paciente = $pacienteId !== null ? Patient::daSessaoOuFalha($pacienteId)->loadMissing('contact:id,name') : null;

        return Inertia::render('Fisio/Recepcao/Comparecimento', [
            'filtros' => ['q' => $q],
            'periodo' => self::periodoPadrao(),
            'paciente' => $paciente ? ['id' => (int) $paciente->id, 'nome' => (string) $paciente->contact?->name] : null,
            // Campos que a clínica pôs no modelo da declaração (US-FISIO-088): a recepção preenche ao emitir.
            'campos' => ModelosDeDocumento::campos(app(ModelosDeDocumento::class)->texto((int) $request->session()->get('user.business_id'), ModelosDeDocumento::COMPARECIMENTO)),
            'pacientes' => Inertia::defer(fn () => $this->buscar($q), 'busca'),
            'sessoes' => $paciente ? Inertia::defer(fn () => app(SessoesRealizadas::class)->doPaciente($paciente, now()->subDays(120)), 'paciente') : [],
            'declaracoes' => $paciente ? Inertia::defer(fn () => app(DocumentosDaClinica::class)->doPaciente($paciente, ModelosDeDocumento::ADMINISTRATIVOS), 'paciente') : [],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate(['paciente_id' => ['required', 'integer']]
            + DocumentosClinicaController::regras(ModelosDeDocumento::COMPARECIMENTO, exigeCrefito: false));
        if (($dados['tipo'] ?? '') !== ModelosDeDocumento::COMPARECIMENTO) {
            throw ValidationException::withMessages(['tipo' => 'A recepção emite só a declaração de comparecimento.']);
        }
        $paciente = Patient::daSessaoOuFalha((int) $dados['paciente_id']);
        if ($paciente->estaBloqueado()) {
            throw ValidationException::withMessages(['paciente_id' => 'Paciente bloqueado: o prontuário só recebe correção.']);
        }
        DocumentosClinicaController::exigirSessoes($paciente, $dados);

        $doc = app(DocumentosDaClinica::class)->emitir($paciente, ModelosDeDocumento::COMPARECIMENTO, $dados, $request->user(),
            isset($dados['crefito']) ? trim((string) $dados['crefito']) : null, DocumentoEmitido::ORIGEM_RECEPCAO);
        DocumentosClinicaController::registrar($doc, $request, DocumentoEmitido::ORIGEM_RECEPCAO);

        return response()->json([
            'documento' => ['id' => (int) $doc->id, 'tipo' => $doc->kind],
            'pdf' => route('fisio.recepcao.pdf', $doc->id),
        ], 201);
    }

    public function pdf(Request $request, int $documento): HttpResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        $doc = DocumentoEmitido::query()->where('business_id', $biz)
            ->whereIn('kind', ModelosDeDocumento::ADMINISTRATIVOS)
            ->findOrFail($documento);

        return app(PdfDoDocumento::class)->resposta($doc, $request->user(), DocumentoEmitido::ORIGEM_RECEPCAO);
    }

    /**
     * A recepção avisa o paciente pelo WhatsApp que a declaração está no link dele (US-FISIO-085):
     * só documento administrativo, da empresa da sessão; mesmas guardas do envio da ficha.
     */
    public function enviar(Request $request, int $documento): JsonResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        $doc = DocumentoEmitido::query()->where('business_id', $biz)
            ->whereIn('kind', ModelosDeDocumento::ADMINISTRATIVOS)
            ->findOrFail($documento);

        return DocumentosClinicaController::avisar($doc, $request);
    }

    /**
     * Busca por nome: até 20, só id e nome (nada clínico), sem paciente bloqueado.
     *
     * @return list<array{id: int, nome: string}>
     */
    private function buscar(string $q): array
    {
        if (mb_strlen($q) < 2) {
            return [];
        }

        return Patient::query()
            ->whereNull('blocked_at')
            ->whereHas('contact', fn ($c) => $c->where('name', 'like', '%'.$q.'%'))
            ->with('contact:id,name')
            ->limit(20)
            ->get()
            ->map(fn (Patient $p) => ['id' => (int) $p->id, 'nome' => (string) $p->contact?->name])
            ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Período do mês corrente, para o formulário começar preenchido.
     *
     * @return array{de: string, ate: string}
     */
    public static function periodoPadrao(): array
    {
        return ['de' => Carbon::now()->startOfMonth()->toDateString(), 'ate' => Carbon::now()->toDateString()];
    }
}
