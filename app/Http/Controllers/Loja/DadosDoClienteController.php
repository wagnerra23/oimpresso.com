<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Contact;
use App\Http\Controllers\Controller;
use App\Services\Acesso\CamposSensiveis;
use App\Services\Loja\CopiaDosDadosDoCliente;
use App\Services\Loja\DadosDoCliente;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Pessoas\PessoaEscopo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Consentimento, cópia e pedido de apagar dados, na ficha do cliente (/cliente/{id}/dados-pessoais), UC-VLOJ-379 a 382, e UC-DPESL-03. */
class DadosDoClienteController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly DadosDoCliente $dados, private readonly RegrasDaLoja $regras) {}

    public function show(Request $request, int $id): JsonResponse
    {
        // A ficha pergunta sempre: desligada responde que não há nada a mostrar, em vez de erro na tela.
        if (! $this->regras->ligada((int) $request->session()->get('user.business_id'), DadosDoCliente::REGRA)) {
            return response()->json(['ligado' => false]);
        }
        $c = $this->cliente($request, $id, 'view');

        return response()->json($this->tela($c, $request));
    }

    public function consentir(Request $request, int $id): JsonResponse
    {
        $c = $this->cliente($request, $id, 'update');
        $d = $request->validate(['whatsapp' => ['required', 'boolean'], 'email' => ['required', 'boolean'], 'pedido_por' => $this->forma()]);

        return $this->responder(function () use ($c, $d, $request) {
            $this->dados->consentir($c, (bool) $d['whatsapp'], (bool) $d['email'], $d['pedido_por'], (int) $request->user()->id);

            return $this->tela($c->refresh(), $request);
        });
    }

    public function apagar(Request $request, int $id): JsonResponse
    {
        $c = $this->cliente($request, $id, 'delete');
        $d = $request->validate(['pedido_por' => $this->forma(), 'confirmar' => ['required', Rule::in(['APAGAR'])]], ['confirmar.*' => 'Escreva APAGAR para confirmar.']);

        return $this->responder(function () use ($c, $d, $request) {
            $resumo = $this->dados->apagar($c, $d['pedido_por'], (int) $request->user()->id);

            return $this->tela($c->refresh(), $request) + ['resumo' => $resumo];
        });
    }

    /** A cópia sai com o documento inteiro: pede a permissão de alterar a ficha, leva só os assuntos que quem gera abre no sistema, e fica registrada. */
    public function copia(Request $request, int $id, CopiaDosDadosDoCliente $copia): BinaryFileResponse
    {
        $c = $this->cliente($request, $id, 'update');
        $d = $request->validate(['pedido_por' => $this->forma()]);
        abort_unless($this->veODocumento($request), 403, 'O documento do cliente está escondido para a sua função. Peça a cópia a quem vê.');

        return response()->download($copia->gerar($c, $d['pedido_por'], $request->user()), 'dados-do-cliente-'.$c->id.'-'.now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function veODocumento(Request $request): bool
    {
        return ! in_array('documento', app(CamposSensiveis::class)->de($request->user(), (int) $request->session()->get('user.business_id')), true);
    }

    /** @return array<string, mixed> */
    private function tela(Contact $c, Request $request): array
    {
        $altera = PessoaEscopo::temPermissaoNoPapel($c, $request->user(), 'update');

        return ['ligado' => true, 'pode_alterar' => $altera, 'pode_copiar' => $altera && $this->veODocumento($request),
            'pode_apagar' => PessoaEscopo::temPermissaoNoPapel($c, $request->user(), 'delete')] + $this->dados->situacao($c);
    }

    /** @return list<mixed> */
    private function forma(): array
    {
        return ['required', Rule::in(array_keys(DadosDoCliente::PEDIDO_POR))];
    }

    private function cliente(Request $request, int $id, string $acao): Contact
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, DadosDoCliente::REGRA), 404);
        $c = Contact::where('business_id', $biz)->findOrFail($id);
        abort_unless(PessoaEscopo::temPermissaoNoPapel($c, $request->user(), $acao) && PessoaEscopo::podeVerContato($c, $request->user()), 403);

        return $c;
    }
}
