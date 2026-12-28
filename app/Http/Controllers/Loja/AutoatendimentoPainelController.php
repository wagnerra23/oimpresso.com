<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\Autoatendimento;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\PainelDoAutoatendimento;
use App\Services\Loja\PedidoDoTerminal;
use App\Services\Loja\TerminaisDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * O lado da loja do autoatendimento (`/loja/autoatendimento/painel`, chave `autoatendimento`): a atendente libera, confere e
 * recebe (`sell.create`); a gerente liga e desliga terminal (`business_settings.access`). Só as lojas da pessoa.
 */
class AutoatendimentoPainelController extends Controller
{
    use BuscaDePecas, TelaDaLoja;

    private const ATENDE = ['sell.create', 'direct_sell.access'];

    private const LIGA = ['business_settings.access'];

    public function __construct(private readonly TerminaisDaLoja $terminais, private readonly Autoatendimento $sacola, private readonly PedidoDoTerminal $pedidos, private readonly PainelDoAutoatendimento $painel, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresaCom($request, TerminaisDaLoja::CHAVE, [...self::ATENDE, ...self::LIGA]);
        $lojas = $this->lojas->lojas($biz);
        $this->pedidos->soltarVencidos($biz);
        $codigo = $this->texto($request, 'codigo');
        $achado = $codigo === '' ? null : $this->pedidos->peloCodigo($biz, array_keys($lojas), $codigo);

        return Inertia::render('Loja/AutoatendimentoPainel/Index', [
            'lojas' => (object) $lojas, 'codigo' => $codigo, 'terminais' => $this->terminais->lista($biz, array_keys($lojas)),
            'agora' => $this->painel->agora($biz, array_keys($lojas)), 'hoje' => $this->painel->doDia($biz, array_keys($lojas)),
            'aberto' => $achado === null ? null : $this->painel->detalhe($this->pedidos->vivo($biz, (int) $achado->id)),
            'formas' => PedidoDoTerminal::FORMAS, 'pixNoBanco' => $this->pedidos->temPix($biz),
            'permissoes' => ['atende' => (bool) $request->user()?->canAny(self::ATENDE), 'liga' => (bool) $request->user()?->canAny(self::LIGA)],
        ]);
    }

    public function criar(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, TerminaisDaLoja::CHAVE, self::LIGA);
        $d = $this->terminal($request, ['location_id' => ['required', Rule::in($this->minhasLojas($biz))]]);

        return $this->responder(fn () => $this->terminais->criar($biz, (int) $d['location_id'], $this->campos($d), (int) $request->user()?->id));
    }

    public function mudar(Request $request, int $terminal): JsonResponse
    {
        $biz = $this->doTerminal($request, $terminal);
        $d = $this->terminal($request);

        return $this->responder(function () use ($biz, $terminal, $d) {
            $this->terminais->mudar($biz, $terminal, $this->campos($d));

            return ['ok' => true];
        });
    }

    public function codigo(Request $request, int $terminal): JsonResponse
    {
        $biz = $this->doTerminal($request, $terminal);

        return $this->responder(fn () => ['codigo' => $this->terminais->novoCodigo($biz, $terminal)]);
    }

    public function revogar(Request $request, int $terminal): JsonResponse
    {
        $biz = $this->doTerminal($request, $terminal);
        $this->terminais->revogar($biz, $terminal);

        return response()->json(['ok' => true]);
    }

    public function sacolas(Request $request): JsonResponse
    {
        return response()->json($this->achadas($this->empresaCom($request, TerminaisDaLoja::CHAVE, self::LIGA), $this->texto($request, 'term')));
    }

    /** A atendente viu a chamada. */
    public function atender(Request $request, int $terminal): JsonResponse
    {
        $biz = $this->empresaCom($request, TerminaisDaLoja::CHAVE, self::ATENDE);
        $t = $this->terminais->terminal($biz, $terminal);
        abort_unless(in_array((int) $t->location_id, $this->minhasLojas($biz), true), 404);
        $this->sacola->chamar($t, false);

        return response()->json(['ok' => true]);
    }

    public function retirada(Request $request, int $item): JsonResponse
    {
        $biz = $this->empresaCom($request, TerminaisDaLoja::CHAVE, self::ATENDE);
        $d = $request->validate(['libera' => ['required', 'boolean']]);
        abort_unless($this->painel->lojaDoItem($biz, $item, $this->minhasLojas($biz)), 404);

        return $this->responder(function () use ($request, $biz, $item, $d) {
            $u = $request->user();
            $this->sacola->responderRetirada($biz, $item, (bool) $d['libera'], (int) $u?->id, trim($u?->first_name.' '.$u?->last_name));

            return ['ok' => true];
        });
    }

    public function conferir(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['certo' => ['required', 'boolean'], 'motivo' => ['required_if:certo,false,0', 'nullable', 'string', 'max:200']], ['motivo.required_if' => 'Diga o que estava diferente.']);

        return $this->noPedido($request, $pedido, fn (int $biz) => $this->pedidos->conferir($biz, $pedido, (bool) $d['certo'], $d['motivo'] ?? null, (int) $request->user()?->id));
    }

    public function receber(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['forma' => ['required', Rule::in(array_keys(PedidoDoTerminal::FORMAS))]]);

        return $this->noPedido($request, $pedido, fn (int $biz) => $this->pedidos->receber($biz, $pedido, $d['forma'], $request->user()));
    }

    public function pix(Request $request, int $pedido): JsonResponse
    {
        return $this->noPedido($request, $pedido, function (int $biz) use ($pedido) {
            abort_unless($this->pedidos->temPix($biz), 404);

            return $this->pedidos->cobrarPix($this->pedidos->vivo($biz, $pedido));
        });
    }

    /** O caixa espera o banco: enquanto não paga, `pago` é falso. */
    public function situacao(Request $request, int $pedido): JsonResponse
    {
        return $this->noPedido($request, $pedido, fn (int $biz) => ['pago' => $this->pedidos->conferirPix($this->pedidos->vivo($biz, $pedido))]);
    }

    public function cancelar(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']], ['motivo.*' => 'Diga por que está cancelando.']);

        return $this->noPedido($request, $pedido, fn (int $biz) => $this->pedidos->cancelar($biz, $pedido, $d['motivo'], (int) $request->user()?->id));
    }

    /** @param callable(int): mixed $fazer */
    private function noPedido(Request $request, int $pedido, callable $fazer): JsonResponse
    {
        $biz = $this->empresaCom($request, TerminaisDaLoja::CHAVE, self::ATENDE);
        abort_unless(in_array((int) $this->pedidos->vivo($biz, $pedido)->location_id, $this->minhasLojas($biz), true), 404);

        return $this->responder(fn () => (array) ($fazer($biz) ?? []) + ['ok' => true]);
    }

    private function doTerminal(Request $request, int $terminal): int
    {
        $biz = $this->empresaCom($request, TerminaisDaLoja::CHAVE, self::LIGA);
        abort_unless(in_array((int) $this->terminais->terminal($biz, $terminal)->location_id, $this->minhasLojas($biz), true), 404);

        return $biz;
    }

    /** @param array<string, mixed> $mais @return array<string, mixed> */
    private function terminal(Request $request, array $mais = []): array
    {
        return $request->validate($mais + ['nome' => ['required', 'string', 'max:60'], 'conferir_a_cada' => ['required', 'integer', 'between:0,1000'], 'minutos' => ['required', 'integer', 'between:5,240'], 'sacola_variation_id' => ['nullable', 'integer']],
            ['nome.*' => 'Dê um nome ao terminal.', 'location_id.*' => 'Escolha a loja.', 'conferir_a_cada.*' => 'Conferência: use de 0 (nenhuma) a 1000.', 'minutos.*' => 'O prazo vai de 5 a 240 minutos.']);
    }

    /** @param array<string, mixed> $d @return array{nome: string, conferir_a_cada: int, minutos: int, sacola_variation_id: ?int} */
    private function campos(array $d): array
    {
        return ['nome' => (string) $d['nome'], 'conferir_a_cada' => (int) $d['conferir_a_cada'], 'minutos' => (int) $d['minutos'], 'sacola_variation_id' => isset($d['sacola_variation_id']) ? (int) $d['sacola_variation_id'] : null];
    }
}
