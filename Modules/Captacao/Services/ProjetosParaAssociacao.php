<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use App\Contracts\Rede\ProjetosDaCaptacao;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Captacao\Entities\Emenda;
use Modules\Captacao\Entities\Projeto;

/**
 * Implementação real de {@see ProjetosDaCaptacao} (D5 · ADR 0485): a associação lê projetos e
 * emendas por aqui, pelos Models da Captação, em vez de consultar `captacao_*` direto.
 *
 * Cada consulta tira o escopo de sessão e filtra pela empresa recebida, igual à leitura que existia
 * no Associacoes: o chamador já resolveu a empresa (sessão, token da área da associada ou job), e o
 * resultado tem que ser o mesmo em todos esses caminhos. `toBase()` devolve as linhas cruas, sem os
 * casts do Model, para o chamador receber exatamente o que recebia antes.
 */
final class ProjetosParaAssociacao implements ProjetosDaCaptacao
{
    public function projetos(int $businessId): Collection
    {
        if (! Schema::hasTable('captacao_projetos')) {
            return collect();
        }

        return Projeto::withoutGlobalScopes() // SUPERADMIN: empresa explícita por parâmetro (Tier 0 abaixo), sem depender da sessão.
            ->where('business_id', $businessId)
            ->toBase()
            ->get(['id', 'titulo', 'proponente_nome', 'proponente_cnpj', 'situacao', 'valor_solicitado', 'valor_aprovado']);
    }

    public function emendas(int $businessId): Collection
    {
        if (! Schema::hasTable('captacao_emendas')) {
            return collect();
        }

        return Emenda::withoutGlobalScopes() // SUPERADMIN: empresa explícita por parâmetro (Tier 0 abaixo), sem depender da sessão.
            ->where('business_id', $businessId)
            ->toBase()
            ->get(['id', 'numero', 'ano', 'deputado_nome', 'beneficiaria_nome', 'beneficiaria_cnpj', 'situacao', 'valor_indicado']);
    }

    public function emAndamento(int $businessId, int $limite): Collection
    {
        if (! Schema::hasTable('captacao_projetos')) {
            return collect();
        }

        return Projeto::withoutGlobalScopes() // SUPERADMIN: empresa explícita por parâmetro (Tier 0 abaixo), sem depender da sessão.
            ->where('business_id', $businessId)
            ->whereNotIn('situacao', ['encerrado', 'reprovado'])
            ->orderByDesc('updated_at')
            ->limit($limite)
            ->toBase()
            ->get(['id', 'titulo', 'situacao']);
    }

    public function contar(int $businessId): ?int
    {
        if (! Schema::hasTable('captacao_projetos')) {
            return null;
        }

        return (int) Projeto::withoutGlobalScopes() // SUPERADMIN: empresa explícita por parâmetro (Tier 0 abaixo), sem depender da sessão.
            ->where('business_id', $businessId)
            ->toBase()
            ->count();
    }

    public function titulos(int $businessId): array
    {
        if (! Schema::hasTable('captacao_projetos')) {
            return [];
        }

        return Projeto::withoutGlobalScopes() // SUPERADMIN: empresa explícita por parâmetro (Tier 0 abaixo), sem depender da sessão.
            ->where('business_id', $businessId)
            ->orderBy('titulo')
            ->limit(200)
            ->toBase()
            ->pluck('titulo', 'id')
            ->mapWithKeys(fn ($t, $id) => [(int) $id => (string) $t])
            ->all();
    }
}
