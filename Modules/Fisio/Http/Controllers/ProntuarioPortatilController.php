<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Fhir\AtendimentoFhir;
use Modules\Fisio\Services\Fhir\AutoriaFhir;
use Modules\Fisio\Services\Fhir\DiagnosticoFhir;
use Modules\Fisio\Services\Fhir\DocumentoFhir;
use Modules\Fisio\Services\Fhir\DorFhir;
use Modules\Fisio\Services\Fhir\PacienteFhir;
use Modules\Fisio\Services\Fhir\QuestionarioFhir;
use Modules\Fisio\Services\IdentidadeClinica;
use Modules\Fisio\Services\ImpressoPdf;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Importacao;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Support\MontadorBundle;
use Modules\NucleoPaciente\Support\ProntuarioPortatil;

/**
 * Prontuário que vai e volta, do lado do profissional (E1-09 · ADR 0478):
 * `/fisio/prontuario/{id}`.
 *
 *  - exportar em FHIR (JSON) e em PDF legível, com a autoria e a assinatura de cada atendimento;
 *  - importar um prontuário FHIR ou PDF de outro sistema, guardado como chegou;
 *  - baixar o arquivo importado (mesmo sha256 do que entrou).
 *
 * Portões: paciente da empresa da sessão (404), `fisio.access` para ler/exportar, `fisio.editar`
 * para importar, pacote `nucleopaciente_module` ligado (404). Toda exportação e importação fica em
 * np_auditoria, sem conteúdo clínico.
 */
class ProntuarioPortatilController extends Controller
{
    public function show(Request $request, int $id): Response
    {
        $p = $this->paciente($request, $id);

        return Inertia::render('Fisio/Prontuario/Portabilidade', [
            'paciente' => ['id' => (int) $p->id, 'nome' => (string) ($p->contact->name ?? 'Paciente #'.$p->id)],
            'pode_importar' => (bool) $request->user()?->can('fisio.editar'),
            'importados' => Importacao::query()->where('business_id', $p->business_id)->where('paciente_id', $p->id)
                ->latest('id')->limit(50)->get()
                ->map(fn (Importacao $i) => ['id' => (int) $i->id, 'formato' => $i->formato, 'nome' => $i->nome_arquivo, 'sha256' => $i->sha256,
                    'resumo' => $i->resumo, 'em' => $i->created_at->toIso8601String()])->values()->all(),
        ]);
    }

    public function json(Request $request, int $id): HttpResponse
    {
        $p = $this->paciente($request, $id);
        $bundle = self::bundle((int) $p->business_id, (int) $p->id);
        $json = (string) json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $this->auditar($request, $p, 'fhir_json', $bundle, hash('sha256', $json));

        return new HttpResponse($json, 200, [
            'Content-Type' => 'application/fhir+json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="prontuario-paciente-'.$p->id.'-'.now()->format('Ymd').'.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function pdf(Request $request, int $id, ImpressoPdf $impresso, IdentidadeClinica $identidade): HttpResponse
    {
        $p = $this->paciente($request, $id);
        $biz = (int) $p->business_id;
        $bundle = self::bundle($biz, (int) $p->id);
        $pdf = (string) $impresso->gerar('fisio::pdf.prontuario-portatil', ['itens' => ProntuarioPortatil::linhas($bundle),
            'clinica' => $identidade->montar($biz), 'emitido_em' => now()->format('d/m/Y H:i')])->output();
        $this->auditar($request, $p, 'pdf_legivel', $bundle, hash('sha256', $pdf));

        return new HttpResponse($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="prontuario-paciente-'.$p->id.'-'.now()->format('Ymd').'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function importar(Request $request, int $id): RedirectResponse
    {
        $p = $this->paciente($request, $id);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $request->validate(['arquivo' => ['required', 'file', 'max:'.ProntuarioPortatil::MAX_KB, 'mimetypes:application/json,application/fhir+json,text/plain,application/pdf']], [
            'arquivo.required' => 'Escolha o arquivo do prontuário (FHIR em JSON ou PDF).',
            'arquivo.mimetypes' => 'Envie o prontuário em FHIR (arquivo .json) ou em PDF.',
            'arquivo.max' => 'O arquivo passa de 20 MB.',
        ]);
        $imp = ProntuarioPortatil::importar((int) $p->business_id, (int) $p->id, $request->file('arquivo'), (int) $request->user()->id);

        return back()->with('success', $imp->formato === 'pdf'
            ? 'PDF guardado como chegou.'.(($imp->resumo['assinado_digitalmente'] ?? false) ? ' A assinatura digital dele foi preservada.' : '')
            : 'Prontuário FHIR guardado como chegou, com '.($imp->resumo['recursos'] ?? 0).' itens e a autoria de cada um.');
    }

    public function baixar(Request $request, int $id, int $importacao): HttpResponse
    {
        $p = $this->paciente($request, $id);
        $imp = Importacao::query()->where('business_id', $p->business_id)->where('paciente_id', $p->id)->findOrFail($importacao);
        $bytes = ProntuarioPortatil::arquivo($imp);
        // Baixar o arquivo importado também fica na trilha (quem, quando, qual), sem conteúdo clínico.
        Auditoria::query()->create([
            'business_id' => (int) $p->business_id, 'evento' => 'download', 'ator' => 'usuario', 'user_id' => (int) $request->user()->id,
            'paciente_id' => (int) $p->id, 'detalhes' => ['origem' => 'importacao', 'importacao_id' => (int) $imp->id, 'formato' => (string) $imp->formato,
                'sha256' => hash('sha256', $bytes)],
        ]);

        return new HttpResponse($bytes, 200, [
            'Content-Type' => $imp->formato === 'pdf' ? 'application/pdf' : 'application/fhir+json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.addcslashes($imp->nome_arquivo, '"\\').'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @return array<string, mixed> */
    public static function bundle(int $biz, int $pacienteId): array
    {
        return ProntuarioPortatil::exportar([new PacienteFhir, new AtendimentoFhir, new DorFhir, new QuestionarioFhir, new DiagnosticoFhir, new DocumentoFhir],
            new AutoriaFhir, $biz, $pacienteId);
    }

    private function paciente(Request $request, int $id): Patient
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(app(ModuleUtil::class)->hasThePermissionInSubscription($biz, Nucleo::PACOTE, 'superadmin_package'), 404);

        return Patient::query()->where('business_id', $biz)->with('contact:id,name')->findOrFail($id);
    }

    /** @param array<string, mixed> $bundle */
    private function auditar(Request $request, Patient $p, string $formato, array $bundle, string $sha): void
    {
        Auditoria::query()->create([
            'business_id' => (int) $p->business_id, 'evento' => 'download', 'ator' => 'usuario', 'user_id' => (int) $request->user()->id,
            'paciente_id' => (int) $p->id, 'detalhes' => ['origem' => 'prontuario_profissional', 'formato' => $formato,
                'tipos' => MontadorBundle::tipos($bundle), 'recursos' => count($bundle['entry']), 'sha256' => $sha],
        ]);
    }
}
