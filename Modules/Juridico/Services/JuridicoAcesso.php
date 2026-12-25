<?php

namespace Modules\Juridico\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\Superadmin\Entities\Subscription;

/**
 * Regra única de acesso do Juridico (ADR 0461 · US-JURIDICO-001/002). Usada pelo middleware, pelo menu e por
 * toda consulta, para que menu, rota e lista nunca discordem.
 *
 *  1. pacote `juridico_module` e o do LinhaCuidado (o caso nasce do plano de cuidado), ambos da empresa;
 *  2. o ADVOGADO tem `juridico.access` e perfil OAB ativo; vê SÓ os casos cuja autorização do associado
 *     está ativa e o escolheu. Revogou → 404 na hora. Nem o superadmin nem a carteira do LinhaCuidado veem
 *     o caso: o que o advogado escreve fica com ele (sigilo profissional);
 *  3. a EQUIPE que registra a escolha do associado tem `juridico.autorizar` e o plano no alcance do
 *     LinhaCuidado ({@see LinhaCuidadoAcesso::restringir()}). Ela não abre o caso.
 *
 * O ModuleUtil vem do container: os testes trocam o pacote por empresa.
 */
class JuridicoAcesso
{
    public const PACOTE = 'juridico_module';

    /** Modo escritório (AdvPerícia · US-JURIDICO-013 · ADR 0468 D1): o escritório e os próprios clientes, sem LinhaCuidado. */
    public const PACOTE_ESCRITORIO = 'juridico_escritorio';

    /** Aviso do escritório em só leitura (US-JURIDICO-020): o teste ou a assinatura acabou, nada foi apagado. */
    public const AVISO_SOMENTE_LEITURA = 'O escritório está em modo somente leitura: o teste grátis ou a assinatura do AdvPerícia acabou. Você continua vendo e baixando os casos; nada foi apagado. Para voltar a gravar, renove o plano.';

    public const PERMISSAO = 'juridico.access';

    public const PERMISSAO_AUTORIZAR = 'juridico.autorizar';

    public function __construct(private readonly LinhaCuidadoAcesso $linha) {}

    public function liberado(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId)) {
            return false;
        }
        if ($this->escritorioLeitura((int) $businessId)) {
            return $this->ehAdvogado($user);
        }
        if (! $this->pacoteAtivo((int) $businessId) || ! $this->linha->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $this->ehAdvogado($user) || $this->podeAutorizar($user);
    }

    /**
     * A empresa usa o modo escritório. Os dois modos nunca convivem na mesma empresa (ADR 0468 D3): com o pacote
     * do escritório, a caixa é a do escritório e não há registro de autorização da associação.
     */
    public function escritorioAtivo(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($businessId, self::PACOTE_ESCRITORIO, 'superadmin_package');
    }

    /**
     * Fim do teste ou da assinatura do escritório = só leitura, nada apagado (US-JURIDICO-020 · ADR 0468). Vale quando
     * a empresa já teve assinatura aprovada com o pacote do escritório, ela acabou, e hoje não tem nenhum dos dois
     * pacotes do Jurídico (com o da associação ativo, a empresa mudou de modo e o escritório não volta a abrir).
     * Lê só datas e o `package_details` das assinaturas da própria empresa.
     */
    public function escritorioSomenteLeitura(int $businessId): bool
    {
        if ($businessId <= 0 || $this->escritorioAtivo($businessId) || $this->pacoteAtivo($businessId)) {
            return false;
        }
        try {
            return Subscription::query()->where('business_id', $businessId)->approved()
                ->whereDate('end_date', '<', Carbon::today()->toDateString())
                ->orderByDesc('end_date')->limit(24)->get(['package_details'])
                ->contains(fn (Subscription $s) => ! empty(((array) $s->package_details)[self::PACOTE_ESCRITORIO] ?? null));
        } catch (QueryException) {
            return false; // ambiente sem o Superadmin
        }
    }

    /** O escritório pode ser lido: assinatura ativa ou em só leitura. Gravar exige {@see escritorioAtivo}. */
    public function escritorioLeitura(int $businessId): bool
    {
        return $this->escritorioAtivo($businessId) || $this->escritorioSomenteLeitura($businessId);
    }

    /**
     * Casos do escritório da empresa da sessão (o escopo global de business_id já filtra a empresa). A divisão por
     * responsável e os papéis da equipe vêm na US-JURIDICO-021.
     *
     * @return Builder<Caso>
     */
    public function casosDoEscritorio(): Builder
    {
        $query = Caso::query();

        $query->where($query->qualifyColumn('origem'), Caso::ORIGEM_ESCRITORIO);

        // Sigiloso, barreira e unidade valem em toda lista, busca e abertura (US-JURIDICO-030).
        return auth()->user() !== null ? app(\Modules\Juridico\Services\Escritorio\EquipeDoEscritorio::class)->alcance($query, auth()->user()) : $query;
    }

    /** Caso do escritório que o advogado abre, ou 404 (outra empresa ou caso da associação). */
    public function casoDoEscritorioOuFalha(int $id): Caso
    {
        return $this->casosDoEscritorio()->whereKey($id)->firstOrFail();
    }

    public function pacoteAtivo(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($businessId, self::PACOTE, 'superadmin_package');
    }

    /** Tem o papel de advogado (a caixa de casos). O superadmin não ganha caixa: sigilo profissional. */
    public function ehAdvogado(Authenticatable $user): bool
    {
        return $user->can(self::PERMISSAO);
    }

    public function podeAutorizar(Authenticatable $user): bool
    {
        return $user->can(self::PERMISSAO_AUTORIZAR) || $user->can('superadmin');
    }

    /** Perfil OAB ativo do usuário na empresa da sessão, ou null. */
    public function advogadoDo(Authenticatable $user): ?Advogado
    {
        return Advogado::query()->ativos()->where('user_id', (int) $user->getAuthIdentifier())->first();
    }

    /**
     * Casos do advogado com autorização ATIVA. Sem perfil OAB, nenhum.
     *
     * @return Builder<Caso>
     */
    public function casos(Authenticatable $user): Builder
    {
        $query = Caso::query();
        $query->where($query->qualifyColumn('origem'), Caso::ORIGEM_ASSOCIACAO);
        $advogado = $this->advogadoDo($user);
        if ($advogado === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($query->qualifyColumn('advogado_id'), $advogado->id)
            ->whereIn($query->qualifyColumn('autorizacao_id'), Autorizacao::query()->ativas()->where('advogado_id', $advogado->id)->select('id'));
    }

    /** Caso que o advogado abre, ou 404 (outra empresa, outro advogado ou autorização revogada). */
    public function casoOuFalha(int $id, Authenticatable $user): Caso
    {
        return $this->casos($user)->whereKey($id)->firstOrFail();
    }

    /**
     * Caso em que as ações do J1 (CNIS, procuração e contrato, prazos) trabalham: o da associação, com a
     * autorização ativa do advogado, ou o do escritório da empresa da sessão quando o modo escritório está
     * ativo (US-JURIDICO-014). Fora disso, 404.
     */
    public function casoDeTrabalhoOuFalha(int $id, Authenticatable $user): Caso
    {
        $daAssociacao = $this->casos($user)->whereKey($id)->first();
        if ($daAssociacao !== null) {
            return $daAssociacao;
        }
        abort_unless($this->escritorioLeitura((int) session('user.business_id')), 404);

        return $this->casoDoEscritorioOuFalha($id);
    }

    /**
     * Planos em que a equipe pode registrar a escolha do associado: o alcance do LinhaCuidado.
     *
     * @return Builder<Plano>
     */
    public function planos(Authenticatable $user): Builder
    {
        return $this->linha->restringir(Plano::query(), $user);
    }

    public function planoOuFalha(int $id, Authenticatable $user): Plano
    {
        return $this->linha->planoOuFalha($id, $user);
    }
}
