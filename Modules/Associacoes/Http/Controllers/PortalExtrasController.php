<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AulasEmGrupo;
use Modules\Associacoes\Services\DescontosDaAssociacao;
use Modules\Associacoes\Services\PesquisasDaAssociacao;
use Modules\Associacoes\Services\CarteirinhaConferivel;
use Modules\Associacoes\Services\VouchersDosParceiros;
use Modules\Associacoes\Services\Portal\PortaDaAssociada;

/**
 * Exames com desconto, pesquisa e aulas em grupo na área do associado (US-ASSOC-044/045/046),
 * e o voucher dos parceiros (US-ASSOC-048): pedir, ver a situação e abrir para imprimir.
 *
 * Rotas `/associacoes/m/{token}/descontos|pesquisas|aulas`. Mesmo link + PIN da área
 * ({@see PortaDaAssociada}: o link da área ou o do app do paciente, ADR 0488). Sem PIN, nada sai:
 * a tela volta para o PIN e as ações dão 403. A empresa e o associado vêm SEMPRE do token.
 *
 * Cada tela some quando não tem o que mostrar: sem parceiro, sem pesquisa aberta, sem Premium →
 * 404 (o cartão no app também não aparece; nunca "assine" nem cadeado).
 */
class PortalExtrasController extends Controller
{
    public const PAGINA = 'Associacoes/Public/DaAssociacao';

    public function __construct(
        private readonly PortaDaAssociada $porta,
        private readonly DescontosDaAssociacao $descontos,
        private readonly PesquisasDaAssociacao $pesquisas,
        private readonly AulasEmGrupo $aulas,
        private readonly VouchersDosParceiros $vouchers,
        private readonly CarteirinhaConferivel $carteirinhas,
    ) {}

    public function descontos(Request $request, string $token): Response|RedirectResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return redirect('/associacoes/m/'.$token);
        }
        $lista = $this->descontos->doAssociado($a);
        abort_if($lista === [], 404);

        return $this->tela($token, $a, 'descontos', [
            'aviso' => DescontosDaAssociacao::AVISO,
            'descontos' => $lista,
            'vouchers' => $this->vouchers->doAssociado($a),
        ]);
    }

    /** O associado pede o voucher de um parceiro (US-ASSOC-048). Parceiro de outra associação ou empresa: 404. */
    public function pedirVoucher(Request $request, string $token, int $parceiro): JsonResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        try {
            $v = $this->vouchers->pedir($a, $parceiro);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'voucher' => $this->vouchers->paraOAssociado($v->load('parceiro')),
            'vouchers' => $this->vouchers->doAssociado($a),
        ]);
    }

    /** O voucher para imprimir ou salvar em PDF. Só o liberado e dentro da validade; o resto volta para a lista. */
    public function voucher(Request $request, string $token, int $voucher): HttpResponse|RedirectResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return redirect('/associacoes/m/'.$token);
        }
        $v = $this->vouchers->doAssociadoPorId($a, $voucher);
        abort_if($v === null, 404);
        if ($this->vouchers->situacao($v) !== 'liberado') {
            return redirect('/associacoes/m/'.$token.'/descontos');
        }
        $p = $v->parceiro;
        $associacao = DB::table('assoc_associacoes')->where('business_id', (int) $a->business_id)->where('id', (int) $a->associacao_id)->value('nome');
        $nome = DB::table('contacts')->where('business_id', (int) $a->business_id)->where('id', (int) $a->contact_id)->value('name');
        $url = VouchersDosParceiros::url($v);

        return response(view()->file(__DIR__.'/../../Resources/views/voucher.blade.php', [
            'token' => $token,
            'associacao' => is_string($associacao) ? $associacao : '',
            'nome' => is_string($nome) ? $nome : '',
            'numero' => CarteirinhaConferivel::numero($a),
            'parceiro' => (string) $p?->parceiro,
            'servico' => (string) $p?->exame,
            'tipo' => (string) ($p?->tipo ?? 'exame'),
            'preco_particular' => $p?->preco_particular !== null ? (float) $p->preco_particular : null,
            'preco_desconto' => $p?->preco_desconto !== null ? (float) $p->preco_desconto : null,
            'como_usar' => $p?->como_usar,
            'codigo' => VouchersDosParceiros::formatar($v->codigo),
            'codigo_uso' => (string) $v->codigo_uso,
            'valido_ate' => $v->valido_ate?->format('d/m/Y'),
            'url' => $url,
            'qr' => $this->carteirinhas->qr($url),
        ])->render())->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }

    public function pesquisas(Request $request, string $token): Response|RedirectResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return redirect('/associacoes/m/'.$token);
        }

        return $this->tela($token, $a, 'pesquisas', ['pesquisas' => $this->pesquisas->doAssociado($a)]);
    }

    public function responder(Request $request, string $token, int $pesquisa): JsonResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $d = $request->validate(['opcao' => ['required', 'integer', 'min:0', 'max:5']], ['opcao.required' => 'Escolha uma das respostas.']);
        try {
            $this->pesquisas->responder($a, $pesquisa, (int) $d['opcao']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['opcao' => [$e->getMessage()]]], 422);
        }

        return response()->json(['pesquisas' => $this->pesquisas->doAssociado($a)]);
    }

    public function retirar(Request $request, string $token, int $pesquisa): JsonResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $this->pesquisas->retirar($a, $pesquisa);

        return response()->json(['pesquisas' => $this->pesquisas->doAssociado($a)]);
    }

    public function aulas(Request $request, string $token): Response|RedirectResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return redirect('/associacoes/m/'.$token);
        }
        $estado = $this->aulas->doAssociado($a);
        abort_if($estado === null, 404);

        return $this->tela($token, $a, 'aulas', ['aulas' => $estado]);
    }

    public function inscrever(Request $request, string $token, int $aula): JsonResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $r = $this->aulas->inscrever($a, $aula);

        return response()->json($r + ['aulas' => $this->aulas->doAssociado($a)], $r['ok'] ? 200 : 422);
    }

    public function sair(Request $request, string $token, int $aula): JsonResponse
    {
        $a = $this->associada($request, $token);
        if ($a === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $this->aulas->sair($a, $aula);

        return response()->json(['aulas' => $this->aulas->doAssociado($a)]);
    }

    /** @param array<string, mixed> $props */
    private function tela(string $token, Associada $a, string $qual, array $props): Response
    {
        $nome = DB::table('assoc_associacoes')->where('business_id', (int) $a->business_id)->where('id', (int) $a->associacao_id)->value('nome');

        return Inertia::render(self::PAGINA, [
            'token' => $token,
            'tela' => $qual,
            'associacao' => is_string($nome) ? $nome : null,
        ] + $props);
    }

    private function associada(Request $request, string $token): ?Associada
    {
        return $this->porta->liberada($request, $token)?->associada;
    }
}
