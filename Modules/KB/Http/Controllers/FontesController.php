<?php

namespace Modules\KB\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Jana\Entities\Meta;
use Modules\Jana\Entities\MetaFonte;

/**
 * STUB spec-ready: configuração da fonte de apuração da meta.
 * Permissão `copiloto.fontes.edit` exigida (ver ARCHITECTURE.md seção 7).
 */
class FontesController extends Controller
{
    /**
     * Gate Tier 0 (ADR 0093): valida que a meta pai é do tenant ANTES de tocar
     * a fonte. Meta usa HasBusinessScope (business_id global scope), então
     * findOrFail de meta_id cross-tenant 404 antes de qualquer escrita. Extraído
     * em helper (mesmo padrão do PeriodosController) pra manter 1 query Eloquent
     * por método público — a rule T-AP-2/T-AP-8 conta queries/método vs baseline.
     * Sem o gate, `MetaFonte::updateOrCreate(['meta_id' => $metaId])` grava
     * driver+config_json na meta de OUTRO business (o backstop via parent não
     * cobre o INSERT do updateOrCreate) → injeção de `driver:sql` cross-tenant
     * que roda na apuração. Fecha IDOR (follow-up #4474).
     */
    private function assertMetaDoTenant($metaId): void
    {
        Meta::findOrFail($metaId);
    }

    public function show($metaId)
    {
        // Cutover (RUNBOOK-metas §9.4 PR-4): a fonte é a seção "Fonte do número" do
        // drawer da meta no Painel `/ia`. `findOrFail` antes do redirect mantém o 404
        // cross-tenant.
        Meta::findOrFail($metaId);

        return redirect()->route('jana.index');
    }

    public function update(Request $request, $metaId)
    {
        $this->assertMetaDoTenant($metaId);

        $data = $request->validate([
            'driver'      => 'required|in:sql,php,http',
            'config_json' => 'required|array',
            'cadencia'    => 'required|in:diaria,horaria,manual',
        ]);

        // Validação por driver (adr/tech/0001-drivers-apuracao-plugaveis.md).
        // Auditoria KB 2026-12-22, lote 0 (PR 0.3): `driver=sql` com config livre deixava
        // um admin de empresa com `jana.metas.manage` escrever um SELECT que lê números
        // de OUTRA empresa — o SqlDriver da Jana só confere `SELECT` e o texto
        // `:business_id`. SQL de apuração passa a ser coisa da plataforma.
        match ($data['driver']) {
            'sql'  => $this->validarSql($request),
            'php'  => $this->validarPhp($request),
            'http' => $this->validarHttp($request),
            default => abort(422), // a validação acima já restringe a lista
        };

        MetaFonte::updateOrCreate(['meta_id' => $metaId], $data);

        return redirect()->route('jana.metas.show', $metaId);
    }

    /**
     * sql: só superadmin; precisa começar com SELECT/WITH e usar o bind `:business_id`.
     */
    private function validarSql(Request $request): void
    {
        abort_unless(
            $request->user()?->can('superadmin'),
            403,
            'Fonte SQL só pode ser configurada pela plataforma.'
        );

        $request->validate([
            'config_json.query' => ['required', 'string', 'regex:/^\s*(select|with)\b/i', 'regex:/:business_id\b/'],
        ], [
            'config_json.query.regex' => 'A consulta precisa começar com SELECT ou WITH e usar :business_id.',
        ]);
    }

    /**
     * php: o callable precisa estar na allowlist (`kb.fontes.php_allowlist`, vazia por padrão).
     */
    private function validarPhp(Request $request): void
    {
        $request->validate([
            'config_json.callable' => ['required', 'string', Rule::in((array) config('kb.fontes.php_allowlist', []))],
        ], [
            'config_json.callable.in' => 'Este callable não está liberado para apuração.',
        ]);
    }

    /**
     * http: URL válida; HTTPS obrigatório em produção.
     */
    private function validarHttp(Request $request): void
    {
        $regras = ['required', 'string', 'url'];
        if (app()->environment(['live', 'production'])) {
            $regras[] = 'starts_with:https://';
        }

        $request->validate(['config_json.url' => $regras]);
    }
}
