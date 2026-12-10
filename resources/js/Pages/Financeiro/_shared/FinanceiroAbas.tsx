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
//   - as 7 abas fixas entram da esquerda pra direita enquanto couberem; o resto
//     vai pro `⋯`, que fica sempre visível;
//   - tela secundária (Caixa, Extrato, Contabilidade…) ocupa um slot a mais no fim, e só
//     tira uma aba fixa do lugar quando não há espaço pra ela; na DRE o slot é o de
//     Relatórios (`financeiroAbaExtra`);
//   - largura das abas: medida em produção (ícone + rótulo, text-sm) e guardada abaixo.
//     (a conta e as larguras vivem em `financeiroMenu.ts`). Se o rótulo ou o estilo da aba mudar, re-meça — o custo de errar pra menos é o `⋯`
//     sair da tela de novo.
//
// A borda usa o token cheio (`border-border`) pelo mesmo motivo da Unificada: o /60
// sumia no tema escuro (smoke [W] 2026-07-07).

import { usePage } from '@inertiajs/react';
import { useLayoutEffect, useRef, useState } from 'react';
import FinanceiroSubNav, { type FinanceiroSubNavProps } from './FinanceiroSubNav';
import {
  FIN_ABAS_FIXAS, FIN_LARGURA_BARRA_1280, FINANCEIRO_SUBNAV_GHOSTS, abasDaBarra, financeiroAbaExtra, financeiroAbasQueCabem,
  type FinMenuEntry,
} from './financeiroMenu';

export default function FinanceiroAbas({ active, extraOverflowItems }: Pick<FinanceiroSubNavProps, 'active' | 'extraOverflowItems'>) {
  const ref = useRef<HTMLDivElement>(null);
  const [largura, setLargura] = useState<number | null>(null);
  const secundaria = financeiroAbaExtra(active);

  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return;
    setLargura(el.clientWidth);
    if (typeof ResizeObserver === 'undefined') return;
    const ro = new ResizeObserver(([e]) => setLargura(Math.floor(e?.contentRect.width ?? el.clientWidth)));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  // As fixas que esta pessoa tem (sem permissão, algumas saem — `abasDaBarra`): a conta usa a
  // largura das que de fato aparecem.
  const menu = (usePage().props as { shell?: { menu?: FinMenuEntry[] } }).shell?.menu;
  const keysFixas = new Set(FINANCEIRO_SUBNAV_GHOSTS.slice(0, FIN_ABAS_FIXAS).map((g) => g.key));
  const fixas = abasDaBarra(menu, active).map((g) => g.key).filter((k) => keysFixas.has(k));
  const visiveis = financeiroAbasQueCabem(largura || FIN_LARGURA_BARRA_1280, secundaria, fixas);

  return (
    <div ref={ref} className="mt-1 border-b border-border">
      <FinanceiroSubNav active={active} hidePrimary maxVisible={visiveis} extraOverflowItems={extraOverflowItems} />
    </div>
  );
}
