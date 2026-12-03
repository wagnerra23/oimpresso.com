<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Profissional;

use App\Business;
use App\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\LinhaCuidado\Entities\VinculoProfissional;

/**
 * Seletor de empresa do profissional: um login, várias associações (US-LC-016 · ADR 0472).
 *
 * Cada associação é uma empresa (ADR 0464 D1) e o Tier 0 continua o de sempre: a sessão tem UMA
 * empresa ativa e um usuário daquela empresa. Trocar de associação é entrar com o usuário que o
 * profissional tem lá (criado pelo vínculo), regenerando a sessão; a empresa ativa decide tudo o
 * que ele vê. O login de origem fica guardado na sessão só para listar as associações e voltar.
 *
 * Os vínculos são lidos sem o escopo de empresa (eles moram nas OUTRAS empresas), mas só os do
 * próprio login de origem — nunca dado clínico, só empresa, nome e o id do usuário de destino.
 */
class EmpresasDoProfissional
{
    public const SESSAO_ORIGEM = 'profissional.origem_user_id';

    /** Chaves da sessão que o SetSessionData remonta a partir do usuário logado. */
    private const SESSAO_DA_EMPRESA = ['user', 'business', 'business_timezone', 'currency', 'financial_year'];

    /** Login com que o profissional entrou (o da sessão, ou o próprio usuário). */
    public function origemId(Request $request): int
    {
        return (int) ($request->session()->get(self::SESSAO_ORIGEM) ?: $request->user()?->getAuthIdentifier());
    }

    /**
     * Empresas em que o profissional atende: a do login de origem e as dos vínculos ativos.
     *
     * @return list<array{business_id: int, nome: string, user_id: int, ativa: bool, convite: bool}>
     */
    public function disponiveis(Request $request): array
    {
        $origemId = $this->origemId($request);
        $origem = User::query()->find($origemId);
        if ($origem === null) {
            return [];
        }
        $atual = (int) $request->session()->get('user.business_id', $request->user()?->business_id);
        $lista = [[
            'business_id' => (int) $origem->business_id,
            'user_id' => (int) $origem->id,
            'convite' => false,
        ]];

        // SUPERADMIN: vínculos do próprio login de origem, que moram nas outras empresas (ADR 0472).
        $vinculos = VinculoProfissional::withoutGlobalScopes()->ativos()
            ->where('origem_user_id', $origemId)->with('usuario')->orderBy('id')->get();
        foreach ($vinculos as $v) {
            if ($this->destinoValido($v)) {
                $lista[] = ['business_id' => (int) $v->business_id, 'user_id' => (int) $v->user_id, 'convite' => $v->aceito_em === null];
            }
        }
        $nomes = Business::query()->whereIn('id', array_column($lista, 'business_id'))->pluck('name', 'id');

        return array_map(static fn (array $e) => $e + [
            'nome' => (string) ($nomes[$e['business_id']] ?? 'Empresa #'.$e['business_id']),
            'ativa' => $e['business_id'] === $atual,
        ], $lista);
    }

    /** Entra na empresa escolhida com o usuário que o profissional tem lá. Fora da lista → 404. */
    public function entrar(Request $request, int $businessId): void
    {
        // Conta acessada pela plataforma (superadmin "entrou como"): não troca de empresa nem aceita
        // convite em nome do profissional — só volta para a conta de origem.
        abort_if($request->hasSession() && (! empty($request->session()->get('previous_user_id')) || ! empty($request->session()->get('acesso_plataforma_por'))), 403, 'Conta acessada pela plataforma: troca de associação não é permitida.');
        $origemId = $this->origemId($request);
        $alvo = collect($this->disponiveis($request))->firstWhere('business_id', $businessId);
        abort_if($alvo === null, 404);
        if ((int) $alvo['user_id'] === (int) $request->user()?->getAuthIdentifier()) {
            return;
        }
        if ($alvo['convite']) {
            // SUPERADMIN: o aceite grava no vínculo da empresa de destino, do próprio login de origem.
            VinculoProfissional::withoutGlobalScopes()->where('business_id', $businessId)
                ->where('origem_user_id', $origemId)->whereNull('aceito_em')->update(['aceito_em' => now()]);
        }
        $this->trocarUsuario($request, User::query()->findOrFail((int) $alvo['user_id']), $origemId);
        Log::info('[linhacuidado.profissional] troca de empresa', ['origem_user_id' => $origemId, 'business_id' => $businessId]);
    }

    /** Volta para o login de origem (e a empresa dele). */
    public function voltarParaOrigem(Request $request): void
    {
        $origem = User::query()->find($this->origemId($request));
        if ($origem === null || (int) ($origem->allow_login ?? 1) !== 1 || ($origem->status ?? 'active') !== 'active') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return;
        }
        $this->trocarUsuario($request, $origem, (int) $origem->id);
    }

    /** O usuário logado é a própria origem ou nasceu de um vínculo dela (ativo ou não)? */
    public function ehDoVinculo(int $origemId, Authenticatable $atual): bool
    {
        if ((int) $atual->getAuthIdentifier() === $origemId) {
            return true;
        }

        // SUPERADMIN: confere só a ligação do usuário logado com o login de origem da sessão.
        return VinculoProfissional::withoutGlobalScopes()->where('origem_user_id', $origemId)
            ->where('user_id', (int) $atual->getAuthIdentifier())->exists();
    }

    /** O vínculo que deu ao login de origem o usuário logado ainda vale? */
    public function vinculoVigente(int $origemId, Authenticatable $atual): bool
    {
        if ((int) $atual->getAuthIdentifier() === $origemId) {
            return true;
        }
        // O login de origem desligado também corta o acesso às associações.
        $origem = User::query()->find($origemId);
        if ($origem === null || (int) ($origem->allow_login ?? 1) !== 1 || ($origem->status ?? 'active') !== 'active') {
            return false;
        }

        // SUPERADMIN: confere o vínculo na empresa do usuário logado, pelo login de origem da sessão.
        $vinculo = VinculoProfissional::withoutGlobalScopes()->ativos()
            ->where('origem_user_id', $origemId)
            ->where('user_id', (int) $atual->getAuthIdentifier())
            ->where('business_id', (int) ($atual->business_id ?? 0))
            ->with('usuario')->first();

        return $vinculo !== null && $this->destinoValido($vinculo);
    }

    private function destinoValido(VinculoProfissional $v): bool
    {
        $u = $v->usuario;

        return $u !== null && (int) $u->business_id === (int) $v->business_id
            && (int) ($u->allow_login ?? 1) === 1 && ($u->status ?? 'active') === 'active' && $u->deleted_at === null;
    }

    private function trocarUsuario(Request $request, User $para, int $origemId): void
    {
        Auth::guard('web')->login($para);
        $request->session()->regenerate();
        $request->session()->forget(self::SESSAO_DA_EMPRESA);
        if ((int) $para->id === $origemId) {
            $request->session()->forget(self::SESSAO_ORIGEM);
        } else {
            $request->session()->put(self::SESSAO_ORIGEM, $origemId);
        }
        $request->setUserResolver(static fn () => $para);
    }
}