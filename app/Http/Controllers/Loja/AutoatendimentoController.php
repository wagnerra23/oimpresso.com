<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\Autoatendimento;
use App\Services\Loja\LojaException;
use App\Services\Loja\PedidoDoTerminal;
use App\Services\Loja\TerminaisDaLoja;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * O terminal em que o cliente passa as próprias peças (`/loja/autoatendimento`, chave `autoatendimento`, UC-VLOJ-680 a 687).
 *
 * Rota PÚBLICA de propósito: o aparelho não tem usuário. Quem ele é sai do cookie que `ativar` gravou, e cada rota confere de
 * novo (`TerminaisDaLoja::doCookie`). Nenhuma resposta leva dado de cliente, custo ou saldo. Se alguém tiver entrado no
 * sistema neste navegador, a sessão cai: um terminal na loja não pode dar passagem para mais nada.
 */
class AutoatendimentoController extends Controller
{
    private const COOKIE = 'loja_terminal';

    private const CAMINHO = '/loja/autoatendimento';

    private const POR_MINUTO = 180;

    public function __construct(private readonly TerminaisDaLoja $terminais, private readonly Autoatendimento $sacola, private readonly PedidoDoTerminal $pedidos) {}

    public function index(Request $request): Response
    {
        $t = $this->terminais->doCookie($request->cookie(self::COOKIE));
        if ($t === null) {
            return Inertia::render('Loja/Autoatendimento/Index', ['terminal' => null, 'estado' => null]);
        }
        $this->semPessoa($request);

        return Inertia::render('Loja/Autoatendimento/Index', $this->com($t, fn () => ['terminal' => ['nome' => $t->nome, 'loja' => $t->loja, 'empresa' => $t->empresa, 'pix' => $this->pedidos->temPix((int) $t->business_id), 'prefixo' => PedidoDoTerminal::PREFIXO],
            'estado' => $this->sacola->estado($t)]));
    }

    public function ativar(Request $request): JsonResponse
    {
        $d = $request->validate(['codigo' => ['required', 'string', 'max:20']], ['codigo.*' => 'Digite o código que a gerente recebeu.']);
        try {
            $segredo = $this->terminais->ativar($d['codigo']);
        } catch (LojaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $this->semPessoa($request);
        Cookie::queue(Cookie::make(self::COOKIE, $segredo, 60 * 24 * 365, self::CAMINHO, null, null, true, false, 'strict'));

        return response()->json(['ok' => true]);
    }

    public function estado(Request $request): JsonResponse
    {
        return $this->mexer($request, function (object $t): void {
            $p = $this->sacola->pedidoDaTela($t);
            if ($p !== null && $p->situacao === 'aguardando') {
                $p = $this->pedidos->vivo((int) $t->business_id, (int) $p->id);
                $p->expira_em < now()->toDateTimeString() ? $this->pedidos->soltarVencidos((int) $t->business_id) : $this->pedidos->conferirPix($p);
            }
        });
    }

    public function ler(Request $request): JsonResponse
    {
        $d = $request->validate(['codigo' => ['required', 'string', 'max:60']]);

        return $this->mexer($request, fn (object $t) => $this->sacola->ler($t, $d['codigo']));
    }

    public function tirar(Request $request): JsonResponse
    {
        $d = $request->validate(['variation_id' => ['required', 'integer'], 'manter' => ['nullable', 'boolean']]);

        return $this->mexer($request, fn (object $t) => empty($d['manter']) ? $this->sacola->pedirParaTirar($t, (int) $d['variation_id']) : $this->sacola->manterPeca($t, (int) $d['variation_id']));
    }

    public function chamar(Request $request): JsonResponse
    {
        $d = $request->validate(['chamar' => ['required', 'boolean']]);

        return $this->mexer($request, fn (object $t) => $this->sacola->chamar($t, (bool) $d['chamar']));
    }

    public function fechar(Request $request): JsonResponse
    {
        $d = $request->validate(['total' => ['required', 'numeric', 'min:0'], 'sacolas' => ['nullable', 'integer', 'between:0,5'], 'cpf' => ['nullable', 'string', 'max:18']]);

        return $this->mexer($request, fn (object $t) => $this->pedidos->fechar($t, (float) $d['total'], (int) ($d['sacolas'] ?? 0), $d['cpf'] ?? null));
    }

    public function pix(Request $request): JsonResponse
    {
        return $this->responder($request, function (object $t): array {
            abort_unless($this->pedidos->temPix((int) $t->business_id), 404);
            $p = $this->sacola->pedidoDaTela($t) ?? throw new LojaException('Passe as peças de novo.');

            return $this->pedidos->cobrarPix($p);
        });
    }

    public function recomecar(Request $request): JsonResponse
    {
        return $this->mexer($request, fn (object $t) => $this->sacola->recomecar($t));
    }

    /** @param callable(object): mixed $fazer */
    private function mexer(Request $request, callable $fazer): JsonResponse
    {
        return $this->responder($request, function (object $t) use ($fazer): array {
            $fazer($t);

            return $this->sacola->estado($t);
        });
    }

    /** @param callable(object): array<string, mixed> $fazer */
    private function responder(Request $request, callable $fazer): JsonResponse
    {
        $t = $this->terminais->doCookie($request->cookie(self::COOKIE));
        if ($t === null) {
            return response()->json(['message' => 'Este terminal foi desligado. Chame a gerente.', 'desligado' => true], 401);
        }
        $this->semPessoa($request);
        if (! RateLimiter::attempt('loja:terminal:'.$t->id, self::POR_MINUTO, fn () => true)) {
            return response()->json(['message' => 'Muitos toques seguidos. Espere um pouco.'], 429);
        }
        try {
            return response()->json($this->com($t, fn () => $fazer($t)), 200, [], JSON_PRESERVE_ZERO_FRACTION);
        } catch (LojaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Roda na empresa e no fuso da loja do terminal: a promoção do dia começa e acaba na hora de lá. @template T @param callable(): T $fazer @return T */
    private function com(object $t, callable $fazer): mixed
    {
        if (! empty($t->time_zone)) {
            config(['app.timezone' => $t->time_zone]);
            date_default_timezone_set((string) $t->time_zone);
        }

        return app(ContextoEmpresa::class)->comEmpresa((int) $t->business_id, $fazer);
    }

    private function semPessoa(Request $request): void
    {
        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
