<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\Provas\LeituraDaProva;
use Modules\Juridico\Services\RegistroDeAcesso;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Provas do caso do escritório (US-JURIDICO-016 · ADR 0468).
 *
 *  - store:    o escritório envia laudo, exame, receita ou atestado com o tipo e a data do documento. O arquivo vai
 *              para o disco privado (pasta por empresa e caso) com o sha256; a leitura fica `pendente` e, com o OCR
 *              ligado (`juridico.ocr.ligado`, nasce false), entra na fila de leitura;
 *  - arquivo:  baixa o arquivo da prova. Todo download grava em jr_acessos;
 *  - show:     a tela "Prova aberta": texto lido + sugestão da IA como RASCUNHO, para o advogado conferir. Abrir grava
 *              em jr_acessos;
 *  - conferir: o advogado aceita (ou corrige) tipo, data e texto. Só depois disso o texto pode ir para o dossiê;
 *  - ler:      pede a leitura de novo (falhou, ou o advogado quer outra), se o OCR estiver ligado.
 */
class EscritorioProvasController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly RegistroDeAcesso $registro,
        private readonly LeituraDaProva $leitura,
    ) {}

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
        $msg = $this->leitura->enfileirar($prova)
            ? 'Prova enviada. A leitura automática está na fila; o resultado é rascunho até você conferir.'
            : 'Prova enviada. A leitura do texto fica pendente até ser conferida.';

        return back()->with('status', ['success' => true, 'msg' => $msg]);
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

    public function show(Request $request, int $id, int $prova): Response
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $registro = $this->daProvaDoCaso($caso, $prova);
        $this->registro->doCaso($caso, $request->user(), 'prova_aberta', ['prova_id' => $registro->id]);
        $nome = \App\Contact::query()->where('business_id', $caso->business_id)->whereKey($caso->contact_id)->value('name');

        return Inertia::render('Juridico/EscritorioProva', [
            'aviso' => (string) config('juridico.aviso_escritorio'),
            'caso' => ['id' => (int) $caso->id, 'cliente' => (string) ($nome ?? '—')],
            'prova' => $this->leitura->paraTela($registro),
            'tipos' => collect((array) config('juridico.tipos_prova'))->map(fn ($r, $k) => ['valor' => $k, 'rotulo' => $r])->values(),
            'ocr_ligado' => $this->leitura->ligada(),
        ]);
    }

    public function conferir(Request $request, int $id, int $prova): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $registro = $this->daProvaDoCaso($caso, $prova);
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys((array) config('juridico.tipos_prova')))],
            'data_documento' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'texto' => ['nullable', 'string', 'max:60000'],
        ], [], ['tipo' => 'tipo', 'data_documento' => 'data do documento', 'texto' => 'texto']);

        try {
            $this->leitura->conferir($registro, $caso, $dados, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['tipo' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => true, 'msg' => 'Prova conferida. O texto pode entrar no dossiê.']);
    }

    public function ler(Request $request, int $id, int $prova): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $registro = $this->daProvaDoCaso($caso, $prova);
        try {
            $this->leitura->lerDeNovo($registro, $caso, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['leitura' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => true, 'msg' => 'Leitura pedida. O resultado é rascunho até você conferir.']);
    }

    /** Prova do caso (o caso já é da empresa da sessão; a prova também filtra pela empresa). */
    private function daProvaDoCaso(Caso $caso, int $prova): Prova
    {
        return Prova::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->whereKey($prova)->firstOrFail();
    }
}
