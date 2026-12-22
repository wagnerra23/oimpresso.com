<?php

declare(strict_types=1);

namespace Modules\Jana\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Jana\Entities\Mcp\McpToken;

/**
 * Conexões de IA (`/superadmin/conexoes-ia`, US-COPI-156): quem ligou o Claude em cada empresa,
 * quanto usa, e o corte.
 *
 * Tier 0 (ADR 0093): atravessa empresas DE PROPÓSITO. O portão é o middleware `superadmin` da rota
 * (lista de usernames da plataforma), que o papel de dono de empresa não alcança.
 */
class ConexoesIaController extends Controller
{
    private const JANELA_DIAS = 30;

    public function index(): Response
    {
        return Inertia::render('Jana/ConexoesIa', [
            'empresas' => Inertia::defer(fn (): array => $this->empresas()),
        ]);
    }

    public function cortar(Request $request, int $id): JsonResponse
    {
        $this->ligadas()->findOrFail($id)->revogar((int) $request->user()->getAuthIdentifier());

        return response()->json(['cortadas' => 1]);
    }

    /** Corta todas as conexões de uma empresa cliente. */
    public function cortarEmpresa(Request $request, int $empresa): JsonResponse
    {
        abort_if($empresa === $this->operadora(), 422, 'As conexões da equipe são cortadas uma a uma.');

        $quem = (int) $request->user()->getAuthIdentifier();
        $tokens = $this->ligadas()
            ->whereIn('user_id', DB::table('users')->where('business_id', $empresa)->select('id'))
            ->get();
        abort_if($tokens->isEmpty(), 422, 'Esta empresa não tem conexão ligada.');

        // Uma a uma, pelo Model: é o `revogar` que limpa a chave do cache.
        DB::transaction(fn () => $tokens->each(fn (McpToken $t) => $t->revogar($quem)));

        return response()->json(['cortadas' => $tokens->count()]);
    }

    /** @return array<int, array<string, mixed>> */
    private function empresas(): array
    {
        $linhas = $this->ligadas()->toBase()
            ->join('users', 'users.id', '=', 'mcp_tokens.user_id')
            ->leftJoin('business', 'business.id', '=', 'users.business_id')
            ->orderByDesc('mcp_tokens.last_used_at')->orderByDesc('mcp_tokens.id')
            // Colunas à mão: a chave e o hash nunca vão para a tela.
            ->get([
                'mcp_tokens.id', 'mcp_tokens.user_id', 'mcp_tokens.name', 'mcp_tokens.last_used_at', 'mcp_tokens.expires_at',
                'users.first_name', 'users.last_name', 'users.business_id', 'business.name as empresa',
            ]);

        $uso = $this->consultas($linhas->pluck('user_id')->unique()->values());

        return $linhas->groupBy('business_id')->map(fn (Collection $grupo, int|string $id): array => [
            'id'       => (int) $id,
            'nome'     => (string) ($grupo->first()->empresa ?? 'Sem empresa'),
            'equipe'   => (int) $id === $this->operadora(),
            'conexoes' => $grupo->map(fn (object $l): array => [
                'id'        => (int) $l->id,
                'nome'      => (string) $l->name,
                'pessoa'    => trim($l->first_name.' '.$l->last_name),
                'usado_em'  => $l->last_used_at ? Carbon::parse($l->last_used_at)->toIso8601String() : null,
                'vale_ate'  => $l->expires_at ? substr((string) $l->expires_at, 0, 10) : null,
                'consultas' => (int) ($uso[$l->id] ?? 0),
            ])->values()->all(),
        ])
            // Clientes primeiro, por nome; a equipe por último.
            ->sortBy(fn (array $e): string => ($e['equipe'] ? '1' : '0').mb_strtolower($e['nome']))
            ->values()->all();
    }

    /** Consultas que deram certo na janela, por conexão. Filtra por usuário para usar o índice (user_id, ts). */
    private function consultas(Collection $usuarios): Collection
    {
        return DB::table('mcp_audit_log')
            ->whereIn('user_id', $usuarios)
            ->where('ts', '>=', now()->subDays(self::JANELA_DIAS))
            ->where('endpoint', 'tools/call')->where('status', 'ok')
            ->whereNotNull('mcp_token_id')
            ->groupBy('mcp_token_id')
            ->selectRaw('mcp_token_id, count(*) as total')
            ->pluck('total', 'mcp_token_id');
    }

    private function operadora(): int
    {
        return (int) config('constants.operator_business_id', 0);
    }

    /** @return Builder<McpToken> */
    private function ligadas(): Builder
    {
        return McpToken::query()
            ->whereNull('mcp_tokens.revoked_at')
            ->where(fn ($q) => $q->whereNull('mcp_tokens.expires_at')->orWhere('mcp_tokens.expires_at', '>', now()));
    }
}
