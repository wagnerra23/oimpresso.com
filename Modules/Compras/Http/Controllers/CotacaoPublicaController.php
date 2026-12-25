<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use Modules\Compras\Services\CotacaoPeloLink;

/** Página aberta em que o fornecedor responde a cotação. Sem login: quem manda é a senha do endereço. */
class CotacaoPublicaController extends Controller
{
    public function __construct(private readonly CotacaoPeloLink $link) {}

    public function abrir(string $senha): Response
    {
        $c = $this->link->abrir($senha);

        return response()->view('compras::cotacao-do-fornecedor', ['c' => $c, 'senha' => $senha], $c === null ? 404 : 200)
            ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }

    public function responder(Request $request, string $senha): RedirectResponse
    {
        $d = $request->validate(['itens' => 'required|array|max:200', 'itens.*.preco' => 'nullable|string|max:20', 'itens.*.prazo' => 'nullable|integer|min:0|max:3650', 'frete' => 'nullable|string|max:20'],
            ['itens.*.prazo.*' => 'O prazo é um número de dias.']);
        try {
            $this->link->responder($senha, $d['itens'], $d['frete'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['itens' => $e->getMessage()]);
        }

        return redirect()->route('cotacao.responder', ['senha' => $senha])->with('enviada', true);
    }
}
