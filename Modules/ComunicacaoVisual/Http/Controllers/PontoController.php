<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Milon\Barcode\DNS2D;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ListasDaTela;
use Modules\ComunicacaoVisual\Services\PontosInstalados;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * Pontos instalados (US-COMVIS-053): locais, placas numeradas, planta, conferência e etiqueta com QR. 404 com a função
 * desligada. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class PontoController extends Controller
{
    use ExigeRecurso;
    use ListasDaTela;

    private const VER = ['comvis.os.view', 'comvis.os.update_status'];

    private const MUDAR = ['comvis.os.update_status'];

    public function __construct(private readonly PontosInstalados $pontos) {}

    public function index(Request $request): Response
    {
        $biz = $this->entrar('pontos_instalados', self::VER);
        $local = (int) $request->query('local', 0);
        try {
            $aberto = $local > 0 ? $this->pontos->doLocal($biz, $local) : null;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            abort(404, 'Local não encontrado.');
        }

        return Inertia::render('ComunicacaoVisual/Pontos', ['locais' => $this->pontos->listar($biz), 'aberto' => $aberto, 'tipos' => array_map(fn ($t) => $t[0], PontosInstalados::TIPOS), 'podeMudar' => $this->pode(self::MUDAR), 'clientes' => $this->pode(self::MUDAR) ? $this->clientes($biz) : [],
            'comManutencao' => app(RecursosDaGrafica::class)->ligado($biz, 'manutencao'), 'ia' => app(RecursosDaGrafica::class)->ligado($biz, 'ia_da_rua')]);
    }

    public function local(Request $request, ?int $id = null): JsonResponse
    {
        $biz = $this->entrar('pontos_instalados', self::MUDAR);
        $d = $request->validate(['contato_id' => ['required', 'integer', 'min:1'], 'nome' => ['required', 'string', 'max:120'], 'codigo' => ['nullable', 'string', 'max:40'], 'endereco' => ['nullable', 'string', 'max:255'], 'cidade' => ['nullable', 'string', 'max:80'], 'uf' => ['nullable', 'string', 'size:2'],
            'regiao' => ['nullable', 'string', 'max:60'], 'responsavel' => ['nullable', 'string', 'max:120'], 'telefone' => ['nullable', 'string', 'max:30']], ['contato_id.required' => 'Escolha o cliente.', 'nome.required' => 'Dê um nome ao local.']);

        return $this->tentar(fn () => ['id' => (int) $this->pontos->gravarLocal($biz, $id, $d, (int) auth()->id())->id], $id === null ? 201 : 200);
    }

    public function store(Request $request, int $local): JsonResponse
    {
        return $this->gravar($request, $local, null);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('pontos_instalados', self::MUDAR);

        return $this->tentar(fn () => $this->gravar($request, (int) $this->pontos->ponto($biz, $id)->local_id, $id)->getData(true));
    }

    public function aprovar(Request $request, int $local): JsonResponse
    {
        $biz = $this->entrar('pontos_instalados', self::MUDAR);
        $quem = $request->validate(['quem' => ['required', 'string', 'max:120']], ['quem.required' => 'Diga quem aprovou a lista.'])['quem'];

        return $this->tentar(fn () => ['aprovados' => $this->pontos->aprovarLista($biz, $local, $quem)]);
    }

    public function etiquetas(int $local): HttpResponse
    {
        $biz = $this->entrar('pontos_instalados', self::VER);
        $l = $this->pontos->local($biz, $local);
        $pontos = \Modules\ComunicacaoVisual\Entities\PontoInstalado::query()->where('comvis_pontos.business_id', $biz)->where('local_id', $local)->where('situacao', '!=', 'retirado')->orderBy('numero')->get()
            ->map(fn ($p) => ['numero' => $p->numero, 'descricao' => $p->descricao, 'qr' => app(DNS2D::class)->getBarcodePNG(url('/ponto-cv/'.$p->codigo_qr), 'QRCODE', 6, 6)]);

        return Pdf::loadView('comunicacao-visual::pdf.etiquetas-ponto', ['local' => $l->nome, 'pontos' => $pontos])->setPaper([0, 0, 170.08, 170.08])->stream("pontos-{$local}.pdf");
    }

    private function gravar(Request $request, int $local, ?int $id): JsonResponse
    {
        $biz = $this->entrar('pontos_instalados', self::MUDAR);
        $so = $id === null ? 'required' : 'sometimes';
        $d = $request->validate(['tipo' => [$so, Rule::in(array_keys(PontosInstalados::TIPOS))], 'descricao' => [$so, 'string', 'max:255'], 'texto' => ['sometimes', 'nullable', 'string', 'max:500'], 'material' => ['sometimes', 'nullable', 'string', 'max:120'], 'os_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'instalado_em' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'], 'vida_util_meses' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:600'], 'planta_x' => ['sometimes', 'nullable', 'numeric', 'between:0,1'], 'planta_y' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            'conferencia' => ['sometimes', 'array'], 'conferencia.braile' => ['sometimes', 'boolean'], 'conferencia.fotoluminescente' => ['sometimes', 'boolean'], 'conferencia.altura_cm' => ['sometimes', 'nullable', 'numeric', 'between:0,2000'], 'situacao' => ['sometimes', Rule::in(['previsto', 'retirado'])]],
            ['descricao.required' => 'Diga o que é e onde fica.']);
        if (array_key_exists('conferencia', $d)) {
            $d['conferencia_json'] = $d['conferencia'];
            unset($d['conferencia']);
        }

        return $this->tentar(function () use ($biz, $local, $id, $d) {
            $p = $this->pontos->gravar($biz, $local, $id, $d, (int) auth()->id());

            return ['id' => (int) $p->id, 'numero' => $p->numero, 'situacao' => $p->situacao, 'falhas' => PontosInstalados::falhas($p)];
        }, $id === null ? 201 : 200);
    }
}
