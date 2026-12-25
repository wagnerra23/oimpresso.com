<?php

namespace Modules\Juridico\Http\Controllers;

use App\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\Lacunas\LacunasDoCaso;
use Modules\Juridico\Services\Lacunas\ModelosDeSolicitacao;
use Modules\Juridico\Services\Quesitos\CatalogoDeQuesitos;
use Modules\Juridico\Services\Quesitos\SugestaoDaMatriz;
use Modules\Juridico\Services\Quesitos\SugestoesDaMatriz;

/**
 * Quesitos, sugestão da IA na matriz e pedidos das lacunas — modo escritório (AdvPerícia · US-JURIDICO-017/018 ·
 * ADR 0468). Mesmo grupo de rotas do casos.php (pacote juridico_escritorio + juridico.access).
 *
 *  - index:     catálogo de quesitos por modelo (PT-01), com os benefícios em que cada modelo vale;
 *  - sugerir:   pede à IA rascunhos de ligação prova × quesito (flag `juridico.ia_sugestao_matriz`, nasce false);
 *  - aceitar:   o advogado aceita o rascunho → grava a ligação na matriz (só inclusão) com quem e quando;
 *  - descartar: o advogado recusa o rascunho (fica no histórico);
 *  - pedido:    registra o pedido revisado para fechar uma lacuna. Não envia mensagem.
 *
 * Todo caso vem por `casoDoEscritorioOuFalha` (escopo global de business_id + origem escritório): outra empresa = 404.
 */
class EscritorioQuesitosController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly SugestoesDaMatriz $sugestoes,
        private readonly LacunasDoCaso $lacunas,
        private readonly ModelosDeSolicitacao $modelos,
    ) {}

    public function index(CatalogoDeQuesitos $catalogo): Response
    {
        return Inertia::render('Juridico/EscritorioQuesitos', [
            'aviso' => (string) config('juridico.aviso_escritorio'),
            'modelos' => $catalogo->montar(),
        ]);
    }

    public function sugerir(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $r = $this->sugestoes->gerar($caso, $request->user());

        return back()->with('status', $r['indisponivel']
            ? ['success' => false, 'msg' => 'A sugestão automática está indisponível agora. A matriz segue igual.']
            : ['success' => true, 'msg' => $r['criadas'] === 0 ? 'Nenhuma sugestão nova.' : "{$r['criadas']} sugestões em rascunho para revisar."]);
    }

    public function aceitar(Request $request, int $id, int $sugestao): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $this->sugestoes->aceitar($caso, SugestaoDaMatriz::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->findOrFail($sugestao), $request->user());

        return back()->with('status', ['success' => true, 'msg' => 'Sugestão aceita e ligada na matriz.']);
    }

    public function descartar(Request $request, int $id, int $sugestao): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $this->sugestoes->descartar($caso, SugestaoDaMatriz::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->findOrFail($sugestao), $request->user());

        return back()->with('status', ['success' => true, 'msg' => 'Sugestão descartada.']);
    }

    public function pedido(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $dados = $request->validate([
            'quesito_id' => ['required', 'integer'],
            'destinatario' => ['required', Rule::in(array_keys(ModelosDeSolicitacao::DESTINATARIOS))],
            'texto' => ['nullable', 'string', 'max:5000'],
        ], [], ['quesito_id' => 'quesito', 'destinatario' => 'destinatário', 'texto' => 'texto do pedido']);

        $texto = trim((string) ($dados['texto'] ?? ''));
        if ($texto === '') {
            $q = collect(app(\Modules\Juridico\Services\PainelDoCaso::class)->matriz($caso))->firstWhere('id', (int) $dados['quesito_id']);
            $texto = $q === null ? '' : $this->modelos->texto($dados['destinatario'], $this->nomeDoCliente($caso), $q['codigo'], $q['texto']);
        }
        $this->lacunas->registrarPedido($caso, $request->user(), (int) $dados['quesito_id'], $dados['destinatario'], $texto);

        return back()->with('status', ['success' => true, 'msg' => 'Pedido registrado. Envie pelo seu canal de contato.']);
    }

    /** Nome do cliente pelo Model do dono (contacts), sempre filtrado pela empresa do caso. */
    private function nomeDoCliente(Caso $caso): string
    {
        return (string) (Contact::query()->where('business_id', $caso->business_id)->whereKey((int) $caso->contact_id)->value('name') ?? 'cliente');
    }
}
