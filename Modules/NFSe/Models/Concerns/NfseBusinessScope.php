<?php

namespace Modules\NFSe\Models\Concerns;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

trait NfseBusinessScope
{
    public static function bootNfseBusinessScope(): void
    {
        static::addGlobalScope(new class implements Scope {
            public function apply(Builder $builder, Model $model): void
            {
                // Empresa vem do ContextoEmpresa (ADR 0453): no modo `aberto` (padrão) é só a
                // sessão, como sempre foi; em `log`/`fechado` também job/API.
                $contexto = app(ContextoEmpresa::class);
                $businessId = $contexto->empresaDoEscopo($model::class);
                // 1ª requisição depois do login (ou do "lembrar de mim"): o Laravel resolve o
                // `{nfse}` da rota ANTES do SetSessionData, a sessão ainda não tem empresa e a
                // nota de outra empresa abria pela URL (UC-NFSD-09). Vale a do usuário logado.
                // Sem usuário (CLI, fila) continua sem filtro.
                if ($businessId === null && ! $contexto->emModoPlataforma()) {
                    $businessId = ((int) (auth()->user()?->business_id ?? 0)) ?: null;
                }
                if ($businessId === null) {
                    return;
                }
                // SEM excecao de superadmin — DECISAO [W] 2026-08-26: "so da empresa
                // selecionada". Mesma correcao do
                // Modules/Financeiro/Models/Concerns/BusinessScopeImpl.php, que carrega a
                // medicao de exposicao. Cross-tenant legitimo continua por
                // `withoutGlobalScopes()` explicito.
                $builder->where($model->getTable() . '.business_id', $businessId);
            }
        });

        static::creating(function (Model $model) {
            if (empty($model->business_id) && session()->has('user.business_id')) {
                $model->business_id = session('user.business_id');
            }
        });
    }
}
