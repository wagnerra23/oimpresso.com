<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Database\Seeders\MaterialSeeder;

/**
 * Catálogo inicial de materiais da empresa que passa a usar a Comunicação Visual (UC-CVCAT-01..03).
 *
 * Até 2026-12-06 os 5 materiais padrão eram semeados pelo InstallController na empresa da SESSÃO de
 * quem instalava o módulo — o superadmin. A empresa do cliente começava com o seletor vazio
 * (auditoria de uso, BRIEFING §Auditoria B2).
 *
 * Agora a semente é da EMPRESA, uma vez só:
 *   - roda quando a empresa abre o módulo pela primeira vez (hub ou tela de materiais) com o pacote
 *     ligado — o middleware ComunicacaoVisualLiberado já barrou quem não tem o pacote;
 *   - não roda para o superadmin navegando: ele passa no pacote de qualquer empresa e semearia a
 *     dele "por engano". Para a própria empresa, ele usa o catálogo pronto (`CatalogoPronto`);
 *   - é idempotente pela HISTÓRIA da empresa: se ela já teve qualquer material (até desativado ou
 *     apagado), nada é recriado. Quem apagou o catálogo padrão não o vê voltar sozinho.
 *
 * Os preços são os do MaterialSeeder, que já existiam; este serviço não cria nem muda preço.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta; o seeder recebe o id, nunca lê sessão.
 */
class CatalogoInicial
{
    /** True se a empresa nunca teve material (conta os desativados e os apagados com soft delete). */
    public function vazio(int $businessId): bool
    {
        return ! DB::table('comvis_materiais')->where('business_id', $businessId)->exists();
    }

    /**
     * Semeia os materiais padrão se a empresa nunca teve nenhum.
     *
     * @return int quantos materiais foram criados agora (0 = já tinha catálogo)
     */
    public function garantir(int $businessId): int
    {
        if ($businessId <= 0 || ! $this->vazio($businessId)) {
            return 0;
        }

        return DB::transaction(function () use ($businessId) {
            // Trava a empresa: duas abas abrindo o módulo ao mesmo tempo não semeiam em dobro.
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            if (! $this->vazio($businessId)) {
                return 0;
            }
            (new MaterialSeeder())->run($businessId);

            return DB::table('comvis_materiais')->where('business_id', $businessId)->count();
        });
    }

    /**
     * Semente automática na abertura do módulo: só para usuário da própria empresa, nunca superadmin.
     */
    public function garantirAoAbrir(int $businessId): int
    {
        $user = auth()->user();
        if ($user === null || $user->can('superadmin') || (int) $user->business_id !== $businessId) {
            return 0;
        }

        return $this->garantir($businessId);
    }
}
