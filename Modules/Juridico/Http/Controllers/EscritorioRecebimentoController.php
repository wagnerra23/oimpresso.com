<?php

declare(strict_types=1);

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\Recebimento\MaterializadorDoRecebimento;
use Modules\Juridico\Services\Recebimento\RecebimentosDoCaso;
use Modules\Juridico\Services\Recebimento\ResumoDoPacote;
use Modules\Juridico\Services\RegistroDeAcesso;
use Modules\NucleoPaciente\Support\CaixaEntrada;

/**
 * Receber o histórico do cliente pelo NucleoPaciente (AdvPerícia · US-JURIDICO-015 · ADR 0468/0459).
 *
 *  - show:     tela "Importar pacote" com o caso pré-selecionado, o convite e os pacotes que chegaram por ele;
 *  - convite:  gera o convite do NucleoPaciente a partir do caso (o código aparece uma vez só);
 *  - importar: aceita o pacote pendente (pelo próprio NucleoPaciente, vinculado ao cliente do caso) e grava no caso;
 *              pacote já aceito no NucleoPaciente e ainda não importado entra direto;
 *  - recusar:  recusa o pacote pendente pelo NucleoPaciente; nada é gravado no caso.
 *
 * O caso é só do escritório da empresa da sessão (outra empresa ou caso da associação: 404). Aceitar e recusar exigem
 * a mesma permissão da caixa do NucleoPaciente (`np.recebimento.decidir`); o convite, `np.convite.criar`. Sem o
 * pacote do NucleoPaciente, a tela explica e as ações dão 404.
 */
class EscritorioRecebimentoController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly RecebimentosDoCaso $recebimentos,
        private readonly MaterializadorDoRecebimento $materializador,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function show(Request $request, int $id): Response
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $biz = (int) $caso->business_id;
        $ativo = $this->recebimentos->nucleoAtivo($biz);
        $this->registro->doCaso($caso, $request->user(), 'caso_visto', ['tela' => 'importar']);
        $cliente = (string) \App\Contact::query()->where('business_id', $biz)->whereKey($caso->contact_id)->value('name');

        return Inertia::render('Juridico/EscritorioImportar', [
            'caso' => [
                'id' => (int) $caso->id,
                'rotulo' => trim(($cliente !== '' ? $cliente : 'Caso #'.$caso->id).' · '.(config('juridico.beneficios_alvo')[$caso->beneficio_alvo] ?? '')),
            ],
            'nucleo_ativo' => $ativo,
            'pode_convidar' => $ativo && $this->recebimentos->podeConvidar($request->user()),
            'pode_decidir' => $ativo && $this->recebimentos->podeDecidir($request->user()),
            // O código do convite só existe na resposta que o gerou (flash); depois disso, nunca mais.
            'convite' => $request->session()->get('juridico_convite'),
            'importado' => $request->session()->get('juridico_importado'),
            'categorias' => array_values(ResumoDoPacote::CATEGORIAS),
            'pacotes' => Inertia::defer(fn () => $ativo ? $this->recebimentos->pacotes($caso) : []),
        ]);
    }

    public function convite(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        abort_unless($this->recebimentos->nucleoAtivo((int) $caso->business_id), 404);
        abort_unless($this->recebimentos->podeConvidar($request->user()), 403, 'Sem permissão para gerar convite do NucleoPaciente.');

        $convite = $this->recebimentos->gerarConvite($caso, $request->user());

        return back()->with('juridico_convite', $convite)
            ->with('status', ['success' => true, 'msg' => 'Convite gerado. Passe o código ao cliente: ele vale uma vez só.']);
    }

    public function importar(Request $request, int $id): RedirectResponse
    {
        [$caso, $r] = $this->pacote($request, $id);

        if ($r->situacao === 'pendente') {
            $resultado = app(CaixaEntrada::class)->aceitar((int) $caso->business_id, (int) $r->id, (int) $caso->contact_id, (int) $request->user()->id);
            abort_if($resultado === CaixaEntrada::JA_DECIDIDO, 409, 'Este pacote já foi decidido ou cancelado.');
            if ($resultado === CaixaEntrada::ADULTERADO) {
                return back()->withErrors(['pacote' => 'O pacote não confere com o que foi enviado e foi recusado. Peça um novo envio ao cliente.']);
            }
        }

        $feito = $this->materializador->materializar($caso, (int) $r->id, $request->user());
        if ($feito['situacao'] === MaterializadorDoRecebimento::OUTRO_CLIENTE) {
            return back()->withErrors(['pacote' => 'Este pacote foi aceito no NucleoPaciente para outro cliente e não entra neste caso.']);
        }
        abort_if($feito['situacao'] === MaterializadorDoRecebimento::NAO_ACEITO, 409, 'Este pacote não foi aceito.');

        $resumo = ResumoDoPacote::resumo((array) json_decode((string) $r->pacote, true));

        return redirect()->route('juridico.escritorio.casos.importar', $caso->id)
            ->with('juridico_importado', ['registros' => $resumo['registros'], 'documentos' => $resumo['documentos']])
            ->with('status', ['success' => true, 'msg' => 'Pacote importado.']);
    }

    public function recusar(Request $request, int $id): RedirectResponse
    {
        [$caso, $r] = $this->pacote($request, $id);
        abort_unless($r->situacao === 'pendente', 409, 'Este pacote já foi decidido ou cancelado.');
        abort_unless(app(CaixaEntrada::class)->recusar((int) $caso->business_id, (int) $r->id, (int) $request->user()->id), 409, 'Este pacote já foi decidido ou cancelado.');
        $this->registro->doCaso($caso, $request->user(), 'caso_alterado', ['evento' => 'pacote_recusado', 'recebimento_id' => (int) $r->id]);

        return back()->with('status', ['success' => true, 'msg' => 'Pacote recusado. Nada foi incluído no caso.']);
    }

    /** @return array{0: \Modules\Juridico\Entities\Caso, 1: \Modules\NucleoPaciente\Entities\Recebimento} */
    private function pacote(Request $request, int $id): array
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        abort_unless($this->recebimentos->nucleoAtivo((int) $caso->business_id), 404);
        abort_unless($this->recebimentos->podeDecidir($request->user()), 403, 'Sem permissão para decidir pacotes do NucleoPaciente.');
        $dados = $request->validate(['recebimento_id' => ['required', 'integer', 'min:1']]);
        // Só pacote que chegou por convite deste caso, na empresa do caso: outro = 404.
        $r = $this->recebimentos->pacoteDoCaso($caso, (int) $dados['recebimento_id']);
        abort_if($r === null, 404);

        return [$caso, $r];
    }
}
