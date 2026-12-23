<?php

declare(strict_types=1);

namespace Modules\Jana\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Jana\Entities\Mcp\McpToken;
use Modules\Jana\Services\Mcp\Negocio\DonoDoNegocioMcp;
use Modules\Jana\Services\Mcp\PacoteClaudeDesktop;

/**
 * Conectar meu Claude (`/ia/conectar-claude`, US-COPI-155): o dono da empresa liga o próprio
 * Claude ao oimpresso e desliga quando quiser.
 *
 * As conexões são as do PRÓPRIO usuário logado: nenhuma ação recebe id de usuário nem de empresa.
 * O que a chave alcança é decidido no servidor MCP (US-COPI-154), não aqui.
 */
class ConectarClaudeController extends Controller
{
    /** Limite de conexões ligadas por pessoa. */
    public const MAXIMO = 5;

    public function index(Request $request): InertiaResponse
    {
        $userId = $this->dono($request);

        return Inertia::render('Jana/ConectarClaude', [
            'conexoes' => Inertia::defer(fn () => $this->ligadas($userId)
                ->orderByDesc('created_at')
                ->get(['id', 'name', 'last_used_at', 'expires_at'])
                // Campos escolhidos à mão: a chave e o hash nunca vão para a tela.
                ->map(fn (McpToken $t): array => [
                    'id'         => (int) $t->id,
                    'nome'       => (string) $t->name,
                    'usado_em'   => $t->last_used_at?->toIso8601String(),
                    'vale_ate'   => $t->expires_at?->toDateString(),
                ])->all()),
            'maximo' => self::MAXIMO,
        ]);
    }

    /** Cria a chave e devolve o arquivo com ela dentro. A chave não é mostrada nem guardada em claro. */
    public function conectar(Request $request, PacoteClaudeDesktop $pacote): Response
    {
        $userId = $this->dono($request);
        $request->merge(['nome' => trim((string) $request->input('nome'))]);
        $nome = (string) $request->validate(
            ['nome' => ['required', 'string', 'max:60']],
            ['nome.required' => 'Dê um nome para reconhecer depois.', 'nome.max' => 'Use até 60 letras.'],
        )['nome'];

        abort_if($this->ligadas($userId)->count() >= self::MAXIMO, 422, 'Desligue uma conexão antes de criar outra.');

        [, $chave] = McpToken::gerar($userId, $nome);
        $slug = Str::slug($nome) ?: 'claude';

        return response($pacote->montar(
            nome: 'oimpresso-'.$slug,
            titulo: 'oimpresso — '.$nome,
            descricao: 'Consulta os dados da sua empresa no oimpresso. Só leitura.',
            raw: $chave,
        ), 200, [
            'Content-Type'        => 'application/zip',
            'Content-Disposition' => 'attachment; filename="oimpresso-'.$slug.'.dxt"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /** Desliga uma conexão do próprio usuário. De outra pessoa, ela não existe (404). */
    public function desligar(Request $request, int $id): JsonResponse
    {
        $userId = $this->dono($request);
        $this->ligadas($userId)->findOrFail($id)->revogar($userId);

        return response()->json(['ok' => true]);
    }

    /** É o dono (ou superadmin) olhando a própria empresa, com a Jana no pacote? Usada também pelo menu. */
    public static function podeVer(): bool
    {
        $empresa = DonoDoNegocioMcp::empresa(auth()->user());

        // A chave vale na empresa do usuário, não na da sessão. No Modo Suporte as duas diferem,
        // e a tela prometeria os dados do cliente entregando os da operadora.
        return $empresa !== null
            && $empresa === (int) session()->get('user.business_id')
            // O pacote libera por empresa (a mesma chave da Jana). Superadmin passa.
            && (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($empresa, 'jana_module', 'superadmin_package');
    }

    private function dono(Request $request): int
    {
        abort_unless(self::podeVer(), 403, 'Só o dono da empresa conecta o Claude.');

        return (int) $request->user()->getAuthIdentifier();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<McpToken> */
    private function ligadas(int $userId): \Illuminate\Database\Eloquent\Builder
    {
        return McpToken::query()
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
