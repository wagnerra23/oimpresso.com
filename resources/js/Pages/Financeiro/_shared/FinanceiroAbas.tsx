// FinanceiroAbas — a barra de abas do Financeiro em LINHA PRÓPRIA, abaixo do título.
//
// É a forma que a Visão unificada adotou em 2026-06-29 (ADR 0313, #3417): as abas do
// protótipo numa faixa full-width com border-bottom, e o resto no `⋯ Mais`. As outras
// telas ficaram com a barra INLINE na linha do título e `maxVisible` 5 — só cabiam 4
// abas fixas + a da tela atual, e Conciliação, DRE, Plano de contas e Impostos entravam
// e saíam da barra conforme a tela (medido em produção 2026-12-09, 19 telas).
// Uso: `<PageHeader ... below={<FinanceiroAbas active="x" />}>`.
//
// QUANTAS ABAS: as que CABEM, não 8 fixas. Medido em 2026-12-09 a 1280px: a Unificada
// com 8 fixas tinha a barra a 1082px num espaço de 965 — "Impostos e obrigações" terminava
// em 1328px e o `⋯ Mais` em 1362, FORA da tela (o shell corta o excedente). A regra:
//   - as 8 abas do protótipo entram da esquerda pra direita enquanto couberem; o resto
//     vai pro `⋯`, que fica sempre visível;
//   - tela secundária (Caixa, Extrato, Contabilidade…) ocupa um slot a mais no fim, e só
//     tira uma aba fixa do lugar quando não há espaço pra ela;
//   - largura das abas: medida em produção (ícone + rótulo, text-sm) e guardada abaixo.
//     Se o rótulo ou o estilo da aba mudar, re-meça — o custo de errar pra menos é o `⋯`
//     sair da tela de novo.
//
// A borda usa o token cheio (`border-border`) pelo mesmo motivo da Unificada: o /60
// sumia no tema escuro (smoke [W] 2026-07-07).

import { useLayoutEffect, useRef, useState } from 'react';
import FinanceiroSubNav, { type FinanceiroSubNavProps } from './FinanceiroSubNav';
import { FINANCEIRO_SUBNAV_GHOSTS } from './financeiroMenu';

/** Abas do protótipo (financeiro-page.jsx): as 8 primeiras de FINANCEIRO_SUBNAV_GHOSTS. */
const ABAS_FIXAS = 8;
/** Largura de cada aba fixa em px, na ordem — medida em produção 2026-12-09. */
const LARGURA_FIXAS = [110, 103, 115, 130, 114, 142, 140, 180];
/** Aba secundária (rótulo até ~22 caracteres, ex. "Categorias de despesa"). */
const LARGURA_SECUNDARIA = 190;
const GAP = 2;
const LARGURA_MAIS = 32;
/** Espaço da barra a 1280px com a sidebar aberta — usado antes da 1ª medição. */
const LARGURA_1280 = 965;

/** Quantas abas mostrar antes do `⋯`, dado o espaço disponível. Exportada pro teste. */
export function abasVisiveis(largura: number, secundaria: boolean): number {
  const extra = secundaria ? LARGURA_SECUNDARIA + GAP : 0;
  let usado = LARGURA_MAIS;
  let cabem = 0;
  for (let i = 0; i < ABAS_FIXAS; i++) {
    const w = LARGURA_FIXAS[i] ?? 0;
    if (usado + w + GAP + extra > largura) break;
    usado += w + GAP;
    cabem++;
  }
  // `PageHeaderTabs` põe a aba ativa de fora no ÚLTIMO slot visível: com tela secundária,
  // um slot a mais é o dela. Mínimo 1 pra nunca esconder a aba ativa.
  return Math.max(1, secundaria ? cabem + 1 : cabem);
}

export default function FinanceiroAbas({ active, extraOverflowItems }: Pick<FinanceiroSubNavProps, 'active' | 'extraOverflowItems'>) {
  const ref = useRef<HTMLDivElement>(null);
  const [largura, setLargura] = useState<number | null>(null);
  const secundaria = FINANCEIRO_SUBNAV_GHOSTS.findIndex((g) => g.key === active) >= ABAS_FIXAS;

  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return;
    setLargura(el.clientWidth);
    if (typeof ResizeObserver === 'undefined') return;
    const ro = new ResizeObserver(([e]) => setLargura(Math.floor(e?.contentRect.width ?? el.clientWidth)));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  const visiveis = abasVisiveis(largura || LARGURA_1280, secundaria);

  return (
    <div ref={ref} className="mt-1 border-b border-border">
      <FinanceiroSubNav active={active} hidePrimary maxVisible={visiveis} extraOverflowItems={extraOverflowItems} />
    </div>
  );
}
