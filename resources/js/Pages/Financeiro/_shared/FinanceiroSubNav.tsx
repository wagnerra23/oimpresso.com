// FinanceiroSubNav (ADR 0180 Fase 5 — extraído como shared 2026-05-21)
//
// Lê primary/ghosts da entry do grupo FINANÇAS DONA do `active` do shell.menu (Inertia
// shared prop populado via LegacyMenuAdapter — Fase 4 piloto declarou attrs no
// Modules/Financeiro/Http/Controllers/DataController). A seleção da entry vive em
// ./financeiroMenu (pickFinanceiroEntry — pós-split ADR 0180 são 4 entries). Renderiza
// ghost tabs ARIA tablist abaixo do header `os-page-h` custom da tela.
//
// Active prop = key do ghost atual (ex 'unificado' em Unificado/Index.tsx,
// 'dre' em Dre/Index.tsx, etc). Fallback: nada renderiza
// se shell.menu não tem entry "Financeiro" com ghosts (ex usuário sem permissão
// financeiro.access ou Modules/Financeiro desinstalado).
//
// Pattern aprovado por Wagner 2026-05-21 (PR #1365 — Unificado piloto):
// ghost tabs (esquerda) + ⋯ Mais (overflow) + primary `+ Novo título` (direita).
// Caller pode passar `hidePrimary` pra renderizar o primary separadamente.

import { usePage } from '@inertiajs/react';
import PageHeaderTabs, { type PageHeaderOverflowItem } from '@/Components/shared/PageHeaderTabs';
import { pickFinanceiroEntry, abaDaTela, abasDaBarra, type FinMenuEntry } from './financeiroMenu';

export interface FinanceiroSubNavProps {
  active: string;
  /** Ações features-específicas (Resumir/Fechamento/Apresentar/etc) que vão pro overflow `⋯ Mais` */
  extraOverflowItems?: PageHeaderOverflowItem[];
  /** Quando true, omite primary (renderiza só ghosts + overflow). Caller renderiza primary separado à direita. */
  hidePrimary?: boolean;
  /**
   * Abas visíveis antes do overflow `⋯`. Toda tela do Financeiro usa a barra em linha
   * própria (`FinanceiroAbas`), que calcula quantas cabem e passa aqui. O default 5 é
   * só pra quem renderizar a subnav direto, na linha do título.
   */
  maxVisible?: number;
}

export default function FinanceiroSubNav({ active, extraOverflowItems, hidePrimary, maxVisible = 5 }: FinanceiroSubNavProps) {
  const sharedShell = (usePage().props as any)?.shell as { menu?: FinMenuEntry[] } | undefined;

  const finItem = pickFinanceiroEntry(sharedShell?.menu, active);

  const abas = abasDaBarra(sharedShell?.menu, active);
  if (!finItem?.ghosts?.length || abas.length === 0) return null;

  // Abas por assunto ([W] 2026-12-10, supersede a barra única da ADR 0313): a barra mostra as
  // abas do assunto da tela (Financeiro ou Banco) — ver `abasDaBarra`. O Caixa não tem barra.
  // `pickFinanceiroEntry` resolve a entry ativa pro PRIMARY contextual por página
  // (Novo título / Abrir caixa) e como gate de permissão (sem entry FINANÇAS → null acima).
  // ADR 0180 Fase 5 tweak2: primary pode renderizar SEPARADO pelo caller
  // (`hidePrimary=true`); ações features-específicas entram no overflow `⋯`.
  return (
    <PageHeaderTabs
      primary={hidePrimary ? undefined : finItem.primary}
      ghosts={abas}
      // Tela de grupo (DRE, Categorias de despesa…) marca a aba do grupo (ADR 0494).
      activeGhostKey={abaDaTela(active)}
      group="financas"
      maxVisible={maxVisible}
      extraOverflowItems={extraOverflowItems}
    />
  );
}
