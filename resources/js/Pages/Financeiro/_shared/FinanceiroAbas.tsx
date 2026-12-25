// FinanceiroAbas — a barra de abas do Financeiro em LINHA PRÓPRIA, abaixo do título.
//
// É a forma que a Visão unificada adotou em 2026-06-29 (ADR 0313, #3417): as abas do
// protótipo numa faixa full-width com border-bottom, e o resto no `⋯ Mais`. As outras
// telas ficaram com a barra INLINE na linha do título e `maxVisible` 5 — só cabiam 4
// abas fixas + a da tela atual, e Conciliação, DRE, Plano de contas e Impostos entravam
// e saíam da barra conforme a tela (medido em produção 2026-12-09, 19 telas).
// Uso: `<PageHeader ... below={<FinanceiroAbas active="x" />}>`.
//
// QUANTAS ABAS: as que CABEM. Medido em 2026-12-09 a 1280px: com 8 abas fixas a barra tinha
// 1082px num espaço de 965 e o `⋯ Mais` saía da tela (o shell corta o excedente). As abas entram
// da esquerda pra direita enquanto couberem e o resto vai pro `⋯`; a aba aberta de fora toma o
// último slot. A conta e a largura estimada de cada aba vivem em `financeiroMenu.ts`.
//
// ABAS POR ASSUNTO ([W] 2026-12-10): a barra mostra as abas do assunto da tela (Financeiro ou
// Banco) e, no Financeiro, o botão "Configurar" à direita leva a Plano de contas, Categorias,
// Gateway e Contador. O Caixa não tem barra.
//
// GRUPOS (ADR 0494, [W] 2026-12-10): a aba "Relatórios" junta Fluxo de caixa, DRE e Resumo do
// período; o item "Categorias" do Configurar junta as financeiras e as de despesa. Numa tela de
// grupo, uma segunda linha abaixo da barra leva às outras telas dele (`telasDoGrupo`).
//
// A borda usa o token cheio (`border-border`) pelo mesmo motivo da Unificada: o /60
// sumia no tema escuro (smoke [W] 2026-07-07).

import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Settings } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Icon } from '@/Components/Icon';
import { Inline } from '@/Components/layout';
import {
  DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { cn } from '@/Lib/utils';
import { useAbasNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import PageHeaderTabs, { type PageHeaderOverflowItem } from '@/Components/shared/PageHeaderTabs';
import FinanceiroSubNav, { type FinanceiroSubNavProps } from './FinanceiroSubNav';
import {
  FIN_LARGURA_BARRA_1280, LARGURA_CONFIGURAR, abaDaTela, abasDaBarra, configurarDaBarra, ehConfiguracao,
  financeiroAbasQueCabem, telasDoGrupo, type FinMenuEntry,
} from './financeiroMenu';

/** Menu por ramo: as ações que ficavam no `⋯` das abas, ao lado do botão principal. Fora dele, nada. */
export function AcoesDaTela({ itens }: { itens: PageHeaderOverflowItem[] }) {
  return useAbasNoShell() && itens.length > 0 ? <PageHeaderTabs className="shrink-0" extraOverflowItems={itens} rotuloDoMais="Mais ações" /> : null;
}

export default function FinanceiroAbas({ active, extraOverflowItems }: Pick<FinanceiroSubNavProps, 'active' | 'extraOverflowItems'>) {
  const ref = useRef<HTMLDivElement>(null);
  const [largura, setLargura] = useState<number | null>(null);

  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return;
    setLargura(el.clientWidth);
    if (typeof ResizeObserver === 'undefined') return;
    const ro = new ResizeObserver(([e]) => setLargura(Math.floor(e?.contentRect.width ?? el.clientWidth)));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  const noShell = useAbasNoShell();
  const menu = (usePage().props as { shell?: { menu?: FinMenuEntry[] } }).shell?.menu;
  const abas = abasDaBarra(menu, active);
  const configurar = configurarDaBarra(menu, active);
  const reservado = configurar.length > 0 ? LARGURA_CONFIGURAR : 0;
  const visiveis = financeiroAbasQueCabem(largura || FIN_LARGURA_BARRA_1280, abas, active, reservado);
  const emConfiguracao = ehConfiguracao(active);
  const doGrupo = telasDoGrupo(menu, active);
  const grupo = abas.concat(configurar).find((g) => g.key === abaDaTela(active));

  // Menu por ramo: as telas do Financeiro estão na barra do lugar, e as ações vão para o cabeçalho (`AcoesDaTela`).
  if (noShell) return null;
  if (abas.length === 0 && configurar.length === 0) return null;

  return (
    <>
    <Inline ref={ref} gap={2} align="end" className="mt-1 border-b border-border">
      <div className="min-w-0 flex-1">
        <FinanceiroSubNav active={active} hidePrimary maxVisible={visiveis} extraOverflowItems={extraOverflowItems} />
      </div>
      {configurar.length > 0 && (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button
              type="button"
              className={cn(
                'mb-1 inline-flex shrink-0 items-center gap-1.5 rounded-md px-2 py-1.5 text-sm',
                'hover:bg-accent hover:text-accent-foreground',
                'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                emConfiguracao ? 'font-medium text-foreground' : 'text-muted-foreground',
              )}
              aria-current={emConfiguracao ? 'page' : undefined}
            >
              <Settings size={14} aria-hidden />
              Configurar
              <ChevronDown size={14} aria-hidden />
            </button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" className="min-w-52">
            {configurar.map((g) => (
              <DropdownMenuItem key={g.key} asChild>
                <Link href={g.href} aria-current={g.key === abaDaTela(active) ? 'page' : undefined}>
                  {g.icon && <Icon name={g.icon} size={13} className="mr-2 shrink-0" aria-hidden />}
                  {g.label}
                </Link>
              </DropdownMenuItem>
            ))}
          </DropdownMenuContent>
        </DropdownMenu>
      )}
    </Inline>
    {doGrupo.length > 0 && (
      <nav aria-label={grupo ? `Telas de ${grupo.label}` : 'Telas do grupo'}>
        <Inline gap={1} className="mt-2">
          {doGrupo.map((t) => {
            const atual = t.key === active;
            return (
              <Link
                key={t.key}
                href={t.href}
                aria-current={atual ? 'page' : undefined}
                className={cn(
                  'inline-flex items-center rounded-md px-2.5 py-1 text-sm',
                  'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                  atual ? 'bg-accent font-medium text-accent-foreground' : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                )}
              >
                {t.label}
              </Link>
            );
          })}
        </Inline>
      </nav>
    )}
    </>
  );
}
