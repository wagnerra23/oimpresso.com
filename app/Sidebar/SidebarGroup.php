<?php

declare(strict_types=1);

namespace App\Sidebar;

/**
 * Sidebar v3 — 5 grupos canônicos + 3 topo + fallback.
 *
 * ADR 0180 (2026-05-21): substitui as 11 keys legadas do v2 por 5 keys verbo-PT-BR
 * (VENDER · OPERAR · FINANÇAS · PESSOAS · SISTEMA) + 3 fixos no topo
 * (IA · ATENDIMENTO · EQUIPE). LEGACY_GROUP_MAP cobre migração faseada.
 *
 * Wagner regra 2026-05-19: DataController declara `group`, frontend não hardcode.
 */
enum SidebarGroup: string
{
    // ── Topo (sempre visível, sem header de grupo) ──────────────────────
    case Ia          = 'ia';
    case Atendimento = 'atendimento';
    case Equipe      = 'equipe';

    // ── 5 grupos canônicos ──────────────────────────────────────────────
    case Vender   = 'vender';
    case Operar   = 'operar';
    case Financas = 'financas';
    case Pessoas  = 'pessoas';
    case Sistema  = 'sistema';

    // ── Saúde e Rede (ADR 0462, emenda à ADR 0180 · [W] 2026-12-01) ──────────
    // `Rede` mantém o valor 'rede' (os DataControllers declaram assim), mas o rótulo na tela é
    // ASSOCIAÇÃO desde a ADR 0469 (sem papel de rede) — ver resources/js/Components/cockpit/Sidebar.tsx.
    // Grupos de vertical: só aparecem quando há item visível (pacote ativo +
    // permissão do usuário, decididos no modifyAdminMenu de cada módulo).
    case Saude = 'saude';
    case Rede  = 'rede';

    // ── Jurídico do escritório (ADR 0468 D3 · AdvPerícia, US-JURIDICO-013) ──
    // Só para empresa com o pacote `juridico_escritorio`. Mesmo hue de REDE: os dois
    // nunca aparecem na mesma empresa (o modo associação segue em REDE).
    case Juridico = 'juridico';

    // ── Restaurante ([W] 2026-12-22 · US-REST-002) ── só com o pacote `restaurante_module`.
    case Restaurante = 'restaurante';

    // ── Fallback (collapse fechado por default) ─────────────────────────
    case Mais = 'mais';

    /**
     * LEGACY_GROUP_MAP — converte keys do sidebar v2 pros 5 grupos v3.
     *
     * Permite migração modulo-a-modulo: DataControllers não-migrados
     * ainda declaram `'group' => 'office'|'fin-op'|...` e caem no grupo
     * canônico v3 correto via este mapeamento.
     */
    public static function fromLegacy(string $key): self
    {
        return match ($key) {
            // v2 → v3
            'office'                                        => self::Vender,
            'oficina', 'estoque'                            => self::Operar,
            'fin', 'fin-op', 'fin-analise', 'fin-config',
            'fiscal'                                        => self::Financas,
            'rh'                                            => self::Pessoas,
            'conhecimento', 'rel'                           => self::Ia,
            'governanca', 'plataforma'                      => self::Sistema,

            // v3 pass-through (já está canônico)
            default => self::tryFrom($key) ?? self::Mais,
        };
    }

    /**
     * Grupos canônicos v3 (sem topo nem fallback) — usado em validação
     * e em testes que querem garantir cobertura dos 5.
     */
    public static function canonical(): array
    {
        return [self::Vender, self::Operar, self::Financas, self::Pessoas, self::Sistema];
    }
}
