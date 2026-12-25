<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Juridico\Entities\Documento;
use Modules\Juridico\Services\AssinaturasDoCaso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\ModelosJuridicos;
use Modules\Juridico\Services\RegistroDeAcesso;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Procuração e contrato de honorários (US-JURIDICO-003): gerar o texto a partir do modelo, baixar exatamente
 * esse texto para assinar e enviar o .p7s de cada parte, conferido como ICP-Brasil.
 */
class DocumentosController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly ModelosJuridicos $modelos,
        private readonly AssinaturasDoCaso $assinaturas,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function gerar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        $dados = $request->validate([
            'modelo' => ['required', Rule::in(array_keys(ModelosJuridicos::para($caso)))],
            'campos' => ['required', 'array'],
            'campos.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $advogado = $this->acesso->advogadoDo($user);
        abort_if($advogado === null, 403, 'Complete o seu perfil OAB.');

        $gerado = $this->modelos->gerar($dados['modelo'], (array) $dados['campos'], $advogado, now()->locale('pt_BR')->translatedFormat('j \d\e F \d\e Y'), $caso);
        $documento = Documento::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'modelo' => $dados['modelo'],
            'versao_modelo' => (string) config("juridico.modelos.{$dados['modelo']}.versao", '1.0'),
            'campos' => $gerado['campos'],
            'texto' => $gerado['texto'],
            'autor_id' => (int) $user->getAuthIdentifier(),
        ]);
        $this->registro->doCaso($caso, $user, 'documento_gerado', ['documento_id' => $documento->id, 'modelo' => $documento->modelo]);

        return back()->with('status', ['success' => true, 'msg' => 'Documento gerado. Baixe o texto e envie para assinatura.']);
    }

    /** O texto exato que cada parte assina no assinador ICP-Brasil (CMS destacado). */
    public function texto(Request $request, int $id, int $doc): HttpResponse
    {
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $request->user());
        $documento = Documento::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->findOrFail($doc);
        $this->registro->doCaso($caso, $request->user(), 'documento_baixado', ['documento_id' => $documento->id]);

        return response($documento->texto, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$documento->modelo}-{$documento->id}.txt\"",
        ]);
    }

    public function assinar(Request $request, int $id, int $doc): RedirectResponse
    {
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        $documento = Documento::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->findOrFail($doc);
        $dados = $request->validate([
            'papel' => ['required', Rule::in(['outorgante', 'advogado'])],
            'arquivo' => ['required_without:assinatura', 'nullable', 'file', 'max:64'],
            'assinatura' => ['required_without:arquivo', 'nullable', 'string', 'max:90000'],
        ]);
        $cms = $request->hasFile('arquivo')
            ? base64_encode((string) file_get_contents((string) $request->file('arquivo')->getRealPath()))
            : (string) $dados['assinatura'];

        $assinatura = $this->assinaturas->assinar($documento, $dados['papel'], $cms, $user);
        $this->registro->doCaso($caso, $user, 'documento_assinado', ['documento_id' => $documento->id, 'papel' => $assinatura->papel]);

        return back()->with('status', ['success' => true, 'msg' => 'Assinatura conferida e registrada.']);
    }
}
