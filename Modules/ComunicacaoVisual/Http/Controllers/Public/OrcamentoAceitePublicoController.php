<?php

namespace Modules\ComunicacaoVisual\Http\Controllers\Public;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\ComunicacaoVisual\Services\AceiteDoOrcamento;
use Modules\ComunicacaoVisual\Services\OrcamentoParaCliente;
use Symfony\Component\HttpFoundation\Response;

/**
 * US-COMVIS-023 — página PÚBLICA (sem login) em que o cliente aceita o orçamento ou pede ajuste.
 *
 *   GET  /orcamento-cv/{token}          → orçamento + botões (ou o aviso de link vencido/usado)
 *   POST /orcamento-cv/{token}/aceitar  → vira OS pelo OrcamentoViraOs (sem recalcular valor)
 *   POST /orcamento-cv/{token}/ajuste   → volta a rascunho com o comentário (obrigatório)
 *   GET  /orcamento-cv/{token}/pdf      → o mesmo orçamento em PDF (UC-CVPDF-02), em qualquer situação do link
 *
 * A empresa vem do token (só o sha256 fica no banco), nunca da URL. Token desconhecido = 404, sem
 * dizer por quê. Throttle 30/min/IP nas rotas. `noindex` e `no-referrer`: o link não pode vazar
 * por busca nem pelo cabeçalho Referer de um clique na página.
 */
class OrcamentoAceitePublicoController extends Controller
{
    public function __construct(private readonly AceiteDoOrcamento $aceite) {}

    public function mostrar(string $token): Response
    {
        $orcamento = $this->aceite->paraCliente($token);
        abort_if($orcamento === null, 404);

        return $this->pagina($token, $orcamento);
    }

    /** UC-CVPDF-02: o cliente baixa o orçamento que está vendo. Mesmo conteúdo da página, nunca custo. */
    public function pdf(string $token): Response
    {
        $alvo = $this->aceite->alvo($token);
        abort_if($alvo === null, 404);
        $dados = OrcamentoParaCliente::montar($alvo['business_id'], $alvo['orcamento_id']);
        abort_if($dados === null, 404);

        $resposta = OrcamentoParaCliente::pdf($alvo['business_id'], $alvo['orcamento_id'])
            ->stream(OrcamentoParaCliente::nomeDoArquivo((string) $dados['numero']));
        $resposta->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }

    public function aceitar(Request $request, string $token): RedirectResponse
    {
        $dados = $request->validate(['itens' => ['nullable', 'array', 'min:1'], 'itens.*' => ['integer', 'min:1'],
            'quem' => ['nullable', 'string', 'max:120'], 'versao' => ['nullable', 'string', 'size:64'], 'total_visto' => ['required_with:itens', 'nullable', 'numeric']], ['itens.min' => 'Escolha ao menos uma peça.']);

        return $this->decidir($token, 'aceito', null, 'Orçamento aceito. Obrigado! A gráfica já recebeu o pedido.', $request, $dados['itens'] ?? null, $dados['total_visto'] ?? null, $dados['quem'] ?? null, $dados['versao'] ?? null);
    }

    /** US-COMVIS-067: ver outra opção da mesma proposta, no mesmo link. */
    public function opcao(Request $request, string $token): RedirectResponse
    {
        abort_if($this->aceite->paraCliente($token) === null, 404);
        $id = (int) $request->validate(['opcao' => ['required', 'integer', 'min:1']])['opcao'];
        try {
            $this->aceite->trocarOpcao($token, $id);
        } catch (\DomainException $e) {
            return redirect("/orcamento-cv/{$token}")->withErrors(['decisao' => $e->getMessage()]);
        }

        return redirect("/orcamento-cv/{$token}");
    }

    public function ajuste(Request $request, string $token): RedirectResponse
    {
        $dados = $request->validate(
            ['comentario' => ['required', 'string', 'max:2000'], 'versao' => ['nullable', 'string', 'size:64']],
            ['comentario.required' => 'Conte o que precisa mudar no orçamento.']
        );

        return $this->decidir($token, 'ajuste', (string) $dados['comentario'], 'Pedido de ajuste enviado. A gráfica vai revisar e mandar um novo orçamento.', versao: $dados['versao'] ?? null);
    }

    private function decidir(string $token, string $decisao, ?string $comentario, string $feito, ?Request $request = null, ?array $itens = null, string|int|float|null $totalVisto = null, ?string $quem = null, ?string $versao = null): RedirectResponse
    {
        abort_if($this->aceite->paraCliente($token) === null, 404);
        try {
            $this->aceite->decidir($token, $decisao, $comentario, $request?->ip(), $request?->userAgent(), $itens, $totalVisto === null ? null : (string) $totalVisto, $quem, $versao);
        } catch (\DomainException $e) {
            // redirect explícito, não back(): com `no-referrer` o navegador não manda o Referer.
            return redirect("/orcamento-cv/{$token}")->withErrors(['decisao' => $e->getMessage()]);
        }

        return redirect("/orcamento-cv/{$token}")->with('aceite_feito', $feito);
    }

    /** @param array<string, mixed> $orcamento */
    private function pagina(string $token, array $orcamento): Response
    {
        $resposta = Inertia::render('ComunicacaoVisual/AceitePublico', [
            'token'     => $token,
            'orcamento' => $orcamento,
            'feito'     => session('aceite_feito'),
        ])->toResponse(request());
        $resposta->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }
}
