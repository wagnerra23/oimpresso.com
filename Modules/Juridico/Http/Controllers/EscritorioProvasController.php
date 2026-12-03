<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Provas do caso do escritório (US-JURIDICO-016 · ADR 0468).
 *
 *  - store:   o escritório envia laudo, exame, receita ou atestado com o tipo e a data do documento. O arquivo vai
 *             para o disco privado (pasta por empresa e caso) com o sha256; a leitura fica `pendente` até o OCR;
 *  - arquivo: baixa o arquivo da prova. Todo download grava em jr_acessos.
 */
class EscritorioProvasController extends Controller
{
    public function __construct(private readonly JuridicoAcesso $acesso, private readonly RegistroDeAcesso $registro) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $dados = $request->validate([
            'arquivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(int) config('juridico.prova_max_kb', 20480)],
            'tipo' => ['required', Rule::in(array_keys((array) config('juridico.tipos_prova')))],
            'titulo' => ['required', 'string', 'max:160'],
            'data_documento' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [], ['arquivo' => 'arquivo', 'tipo' => 'tipo', 'titulo' => 'título', 'data_documento' => 'data do documento']);

        $arquivo = $request->file('arquivo');
        $sha256 = hash_file('sha256', (string) $arquivo->getRealPath());
        $caminho = $arquivo->store((string) config('juridico.pasta_provas').'/'.$caso->business_id.'/'.$caso->id, (string) config('juridico.disco'));
        abort_if($caminho === false, 500, 'Não foi possível guardar o arquivo.');

        $prova = Prova::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'tipo' => $dados['tipo'],
            'titulo' => trim($dados['titulo']),
            'origem' => 'escritorio',
            'data_documento' => $dados['data_documento'] ?? null,
            'arquivo' => $caminho,
            'sha256' => $sha256,
        ]);
        $this->registro->doCaso($caso, $request->user(), 'prova_enviada', ['prova_id' => $prova->id, 'tipo' => $prova->tipo]);

        return back()->with('status', ['success' => true, 'msg' => 'Prova enviada. A leitura do texto fica pendente até ser conferida.']);
    }

    public function arquivo(Request $request, int $id, int $prova): StreamedResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $registro = Prova::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->whereKey($prova)->firstOrFail();
        abort_if($registro->arquivo === null || ! Storage::disk((string) config('juridico.disco'))->exists($registro->arquivo), 404);
        $this->registro->doCaso($caso, $request->user(), 'prova_baixada', ['prova_id' => $registro->id]);

        $extensao = pathinfo($registro->arquivo, PATHINFO_EXTENSION);

        return Storage::disk((string) config('juridico.disco'))->download($registro->arquivo, "prova-{$registro->id}.{$extensao}");
    }
}
