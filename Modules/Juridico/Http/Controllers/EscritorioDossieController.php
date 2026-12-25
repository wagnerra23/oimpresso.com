<?php

namespace Modules\Juridico\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Dossie;
use Modules\Juridico\Services\Dossie\GeradorDoDossie;
use Modules\Juridico\Services\Dossie\MontadorDoDossie;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dossiê da perícia do caso do escritório (US-JURIDICO-019 · ADR 0468 · protótipo advpericia/Dossie.dc.html).
 *
 *  - show:   prévia do que vai sair no PDF (mesma montagem do gerador), as versões já geradas e a revisão
 *            obrigatória. Ver a prévia grava `dossie_visto`;
 *  - gerar:  exige as quatro confirmações da revisão; gera o PDF, grava jr_dossies (versão nova) e `exportado`;
 *  - baixar: baixa uma versão gerada do caso. Grava `documento_baixado`.
 *
 * Caso de outra empresa ou da associação → 404 (JuridicoAcesso::casoDoEscritorioOuFalha).
 */
class EscritorioDossieController extends Controller
{
    /** Revisão obrigatória: o advogado confirma cada item antes de gerar (texto do protótipo). */
    public const REVISAO = [
        'conferi_leituras' => 'Conferi os trechos lidos pela IA',
        'conferi_dados' => 'Conferi os dados do cliente e do benefício',
        'tirei_terceiros' => 'Tirei dados de terceiros que não são do caso',
        'assumo_conteudo' => 'Revisei o resumo e assumo o conteúdo da peça',
    ];

    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly MontadorDoDossie $montador,
        private readonly GeradorDoDossie $gerador,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function show(Request $request, int $id): Response
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        // A prévia é deferida: o recarregamento parcial que a busca não é uma nova visita, então não grava de novo.
        if (! $request->hasHeader('X-Inertia-Partial-Data')) {
            $this->registro->doCaso($caso, $request->user(), 'dossie_visto', ['tela' => 'previa']);
        }

        $versoes = Dossie::query()->where('caso_id', $caso->id)->orderByDesc('versao')->get();
        $autores = User::query()->where('business_id', $caso->business_id)->whereIn('id', $versoes->pluck('gerado_por')->unique())
            ->get(['id', 'surname', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => trim(implode(' ', array_filter([$u->surname, $u->first_name, $u->last_name])))]);

        return Inertia::render('Juridico/EscritorioDossie', [
            'aviso' => (string) config('juridico.aviso_escritorio'),
            'caso' => ['id' => (int) $caso->id],
            // Mesma montagem do PDF, sem o caminho dos arquivos.
            'previa' => Inertia::defer(function () use ($caso) {
                $d = $this->montador->montar($caso);
                $d['provas'] = array_map(fn (array $p) => array_diff_key($p, ['arquivo' => true]) + ['tem_arquivo' => $p['arquivo'] !== null], $d['provas']);

                return $d;
            }),
            'versoes' => $versoes->map(fn (Dossie $v) => [
                'id' => (int) $v->id,
                'versao' => (int) $v->versao,
                'paginas' => (int) $v->paginas,
                'hash' => $v->hash,
                'gerado_em' => $v->created_at?->toDateTimeString(),
                'gerado_por' => $autores[(int) $v->gerado_por] ?? '—',
            ])->values(),
            'revisao' => collect(self::REVISAO)->map(fn ($rotulo, $chave) => ['chave' => $chave, 'rotulo' => $rotulo])->values(),
        ]);
    }

    public function gerar(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $request->validate(
            collect(self::REVISAO)->map(fn () => ['accepted'])->all(),
            ['accepted' => 'Confirme este item da revisão antes de gerar.'],
        );

        $dossie = $this->gerador->gerar($caso, $request->user());

        return back()->with('status', ['success' => true, 'msg' => "Dossiê gerado: versão {$dossie->versao}, {$dossie->paginas} páginas. Fica salvo no caso."]);
    }

    public function baixar(Request $request, int $id, int $dossie): StreamedResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $versao = Dossie::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->whereKey($dossie)->firstOrFail();
        $disco = Storage::disk((string) config('juridico.disco'));
        $caminho = GeradorDoDossie::caminho($caso, (int) $versao->versao);
        abort_unless($disco->exists($caminho), 404);
        $this->registro->doCaso($caso, $request->user(), 'documento_baixado', ['dossie_id' => (int) $versao->id, 'versao' => (int) $versao->versao]);

        return $disco->download($caminho, "dossie-caso-{$caso->id}-v{$versao->versao}.pdf", ['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private']);
    }
}
