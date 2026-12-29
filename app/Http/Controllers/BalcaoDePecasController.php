<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Contracts\Oficina\PecasPorVeiculo;
use App\Services\Suprimentos\Balcao\CascoDaVenda;
use App\Services\Suprimentos\Balcao\PecasSimilares;
use App\Services\Suprimentos\Balcao\TelaDoBalcao;
use App\Services\Suprimentos\Balcao\VendaPerdida;
use App\Support\FiliaisDoUsuario;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * O que o balconista consulta e anota sem sair da venda (US-AP-016 a 019). Sem a regra da empresa ligada o endereço não
 * existe; quem não vende é recusado aqui, não só na tela; a filial tem de ser da empresa e da pessoa.
 */
class BalcaoDePecasController extends Controller
{
    private const PECAS = ['pecas' => ['required', 'array', 'min:1', 'max:200'], 'pecas.*' => ['required', 'integer', 'min:1']];

    public function similares(Request $request, PecasSimilares $similares): JsonResponse
    {
        $empresa = $this->entrar($request, $similares->ligada(...));
        $d = $request->validate(self::PECAS + ['loja' => ['required', 'integer']]);

        return response()->json(['similares' => (object) $similares->comSaldo($empresa, $this->loja($empresa, (int) $d['loja']), array_map('intval', $d['pecas']))]);
    }

    /** Sem marca, devolve os carros já cadastrados, para a pessoa escolher. */
    public function peloCarro(Request $request, TelaDoBalcao $tela, PecasSimilares $pecas): JsonResponse
    {
        $empresa = $this->entrar($request, $tela->carro(...));
        $catalogo = app(PecasPorVeiculo::class);
        $d = $request->validate(['marca' => ['nullable', 'string', 'max:60'], 'modelo' => ['nullable', 'string', 'max:80'], 'motor' => ['nullable', 'string', 'max:40'],
            'ano' => ['nullable', 'integer', 'min:1900', 'max:2100'], 'loja' => ['required', 'integer']]);
        $loja = $this->loja($empresa, (int) $d['loja']);
        $marca = trim((string) ($d['marca'] ?? ''));
        if ($marca === '') {
            return response()->json(['carros' => $catalogo->carros($empresa)]);
        }
        $r = $catalogo->servemNo($empresa, $marca, trim((string) ($d['modelo'] ?? '')), trim((string) ($d['motor'] ?? '')), isset($d['ano']) ? (int) $d['ano'] : null);
        $lista = $r['produtos'] === [] ? [] : array_map(fn (array $f) => $f + ['motor' => $r['produtos'][$f['product_id']] ?? ''], $pecas->fichas($empresa, $loja, produtos: array_keys($r['produtos'])));

        return response()->json(['pecas' => $lista, 'aviso' => match (true) {
            $lista !== [] => null,
            $r['cadastrado'] => 'Há peças cadastradas para este carro, mas nenhuma para este ano e motor. Confira os dados ou procure pelo nome da peça.',
            trim((string) ($d['modelo'] ?? '')) === '' => 'Informe também o modelo. Sem ele não dá para dizer que peça serve.',
            default => 'Este carro ainda não tem peça cadastrada. Não quer dizer que a loja não tem: procure pelo nome da peça.',
        }]);
    }

    public function cascos(Request $request, CascoDaVenda $casco): JsonResponse
    {
        $empresa = $this->entrar($request, $casco->ligada(...));
        $d = $request->validate(self::PECAS);

        return response()->json(['valores' => (object) $casco->valores($empresa, array_map('intval', $d['pecas']))]);
    }

    public function vendaPerdida(Request $request, VendaPerdida $perdida): JsonResponse
    {
        $empresa = $this->entrar($request, $perdida->ligada(...));
        $d = $request->validate(['loja' => ['required', 'integer'], 'peca' => ['nullable', 'integer'], 'descricao' => ['nullable', 'string', 'max:191'],
            'quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'], 'cliente' => ['nullable', 'integer']]);
        try {
            $novo = $perdida->anotar($empresa, $this->loja($empresa, (int) $d['loja']), isset($d['peca']) ? (int) $d['peca'] : null, (string) ($d['descricao'] ?? ''),
                round((float) $d['quantidade'], 4), isset($d['cliente']) ? (int) $d['cliente'] : null, (int) $request->user()?->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['novo' => $novo, 'mensagem' => $novo ? 'Pedido anotado. Ele entra na sugestão de compra.' : 'Este cliente já tinha pedido esta peça neste mês. Conta uma vez só.']);
    }

    /** @param callable(int): bool $ligada */
    private function entrar(Request $request, callable $ligada): int
    {
        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless($ligada($empresa), 404);
        abort_unless((bool) $request->user()?->canAny(['sell.create', 'direct_sell.access']), 403);

        return $empresa;
    }

    private function loja(int $empresa, int $loja): int
    {
        $minhas = FiliaisDoUsuario::lista($empresa);
        abort_unless(($minhas === null || in_array($loja, $minhas, true)) && BusinessLocation::where('business_id', $empresa)->where('id', $loja)->exists(), 403);

        return $loja;
    }
}
