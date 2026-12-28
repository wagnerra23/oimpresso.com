<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contact;
use App\Services\Loja\AutorizadosDaCliente;
use App\Services\Loja\Crediario;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Pessoas\PessoaEscopo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Quem pode comprar na ficha da cliente (chave `crediario`): lista, inclui e tira.
 *
 * Quem vende vê a lista (precisa escolher quem retirou); incluir e tirar é de quem altera o cadastro. Documento:
 * só os 4 últimos dígitos, e um número maior é recusado sem ser gravado nem repetido na resposta.
 */
class AutorizadosDaClienteController extends Controller
{
    public function __construct(private readonly AutorizadosDaCliente $autorizados, private readonly RegrasDaLoja $regras) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $empresa = $this->empresa($request);
        if (! $this->regras->ligada($empresa, Crediario::REGRA)) {
            return response()->json(['ligado' => false, 'autorizados' => [], 'pode_alterar' => false]);
        }
        $cliente = Contact::where('business_id', $empresa)->findOrFail($id);
        $user = $request->user();
        abort_unless($user->can('sell.create') || $user->can('direct_sell.access')
            || (PessoaEscopo::temPermissaoNoPapel($cliente, $user, 'view') && PessoaEscopo::podeVerContato($cliente, $user)), 403);

        return $this->lista($empresa, $cliente, $request);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        [$empresa, $cliente] = $this->paraAlterar($request, $id);
        $d = $request->validate([
            'nome' => ['required', 'string', 'min:2', 'max:120'],
            'parentesco' => ['nullable', 'string', 'max:40'],
            'doc_final' => ['nullable', 'string', 'regex:'.AutorizadosDaCliente::DOC_FINAL],
        ], [
            'nome.*' => 'Escreva o nome da pessoa.',
            'parentesco.max' => 'Use até 40 letras no parentesco.',
            'doc_final.regex' => 'Digite só os 4 últimos dígitos do documento.',
        ]);
        $this->autorizados->incluir($empresa, (int) $cliente->id, (string) $d['nome'], $d['parentesco'] ?? null, $d['doc_final'] ?? null, (int) $request->user()->id);

        return $this->lista($empresa, $cliente, $request);
    }

    public function destroy(Request $request, int $id, int $pessoa): JsonResponse
    {
        [$empresa, $cliente] = $this->paraAlterar($request, $id);
        abort_unless($this->autorizados->remover($empresa, (int) $cliente->id, $pessoa), 404);

        return $this->lista($empresa, $cliente, $request);
    }

    private function lista(int $empresa, Contact $cliente, Request $request): JsonResponse
    {
        return response()->json(['ligado' => true, 'autorizados' => $this->autorizados->da($empresa, (int) $cliente->id),
            'pode_alterar' => PessoaEscopo::temPermissaoNoPapel($cliente, $request->user(), 'update')]);
    }

    /** @return array{int, Contact} */
    private function paraAlterar(Request $request, int $id): array
    {
        $empresa = $this->empresa($request);
        abort_unless($this->regras->ligada($empresa, Crediario::REGRA), 404);
        $cliente = Contact::where('business_id', $empresa)->findOrFail($id);
        abort_unless(PessoaEscopo::temPermissaoNoPapel($cliente, $request->user(), 'update')
            && PessoaEscopo::podeVerContato($cliente, $request->user()), 403);

        return [$empresa, $cliente];
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }
}
