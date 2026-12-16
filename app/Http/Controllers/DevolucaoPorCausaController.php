<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devolucao\Services\RelatorioDevolucaoPorCausa;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Relatório das devoluções de venda por causa (setor responsável) — SÓ LEITURA, nada grava.
 *
 *   GET /vendas/devolucoes/por-causa?inicio=Y-m-d&fim=Y-m-d&local=N
 *
 * Período padrão: o mês atual. Período invertido é desvirado; mais longo que 2 anos é cortado
 * (o início anda) e a tela avisa. Local fora dos permitidos ao usuário é ignorado.
 *
 * Permissão: a mesma da lista de devoluções (access_sell_return ou access_own_sell_return); quem
 * só tem a "own" vê só as ocorrências que registrou. Locais: os permitidos ao usuário.
 * Tier 0 (ADR 0093): a empresa vem da SESSÃO e vai explícita ao serviço.
 */
class DevolucaoPorCausaController extends Controller
{
    public function __construct(private readonly RelatorioDevolucaoPorCausa $relatorio)
    {
    }

    public function index(Request $request): InertiaResponse
    {
        $user = auth()->user();
        if (! $user->can('access_sell_return') && ! $user->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }
        if (! Schema::hasTable('devolucao_ocorrencias')) {
            abort(404);
        }
        $businessId = (int) $request->session()->get('user.business_id');

        [$inicio, $fim, $cortado] = $this->periodo((string) $request->query('inicio', ''), (string) $request->query('fim', ''));
        $locais = $this->locaisPermitidos($businessId);
        $local = (int) $request->query('local', 0);
        $localId = in_array($local, array_column($locais, 'id'), true) ? $local : null;
        $permitidos = $user->permitted_locations($businessId);
        $soDoUsuario = ! $user->can('access_sell_return') ? (int) auth()->id() : null;

        return Inertia::render('SellReturn/PorCausa/Index', [
            'relatorio' => Inertia::defer(fn () => $this->relatorio->gerar($businessId, $inicio, $fim, $localId, $permitidos, $soDoUsuario)),
            'filtros' => [
                'inicio' => $inicio->toDateString(),
                'fim' => $fim->toDateString(),
                'local' => $localId,
                'cortado' => $cortado,
            ],
            'locais' => $locais,
            'so_as_minhas' => $soDoUsuario !== null,
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: bool} início, fim e se o período foi cortado
     */
    private function periodo(string $inicio, string $fim): array
    {
        $de = $this->data($inicio) ?? now()->startOfMonth();
        $ate = $this->data($fim) ?? now()->endOfMonth();
        if ($ate->lt($de)) {
            [$de, $ate] = [$ate, $de];
        }
        $cortado = false;
        if ($de->diffInDays($ate) >= RelatorioDevolucaoPorCausa::MAX_DIAS) {
            $de = $ate->copy()->subDays(RelatorioDevolucaoPorCausa::MAX_DIAS - 1);
            $cortado = true;
        }

        return [$de->startOfDay(), $ate->startOfDay(), $cortado];
    }

    private function data(string $valor): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) !== 1) {
            return null;
        }
        // '!' zera a hora; data que "transborda" (31/02 → 03/03) não volta igual e é recusada.
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        if ($d === false || $d->format('Y-m-d') !== $valor) {
            return null;
        }

        return Carbon::instance($d)->startOfDay();
    }

    /** @return list<array{id:int, nome:string}> */
    private function locaisPermitidos(int $businessId): array
    {
        $query = DB::table('business_locations')->where('business_id', $businessId);
        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all') {
            $query->whereIn('id', $permitidos);
        }

        return $query->orderBy('name')->get(['id', 'name'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])
            ->values()
            ->all();
    }
}
