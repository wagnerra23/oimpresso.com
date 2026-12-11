// @memcofre
//   tela: /financeiro/fluxo
//   module: Financeiro
//   status: em-implementacao
//   stories: US-FIN-014 (fluxo-caixa-projetado), US-FIN-014c (fluxo-realizado)
//   rules: R-FIN-001 (multi-tenant), R-FIN-008 (limite-minimo-caixa)
//   adrs: ui/0114 (cockpit-v2), 0093 (multi-tenant Tier 0)
//   tests: Modules/Financeiro/Tests/Feature/FluxoControllerTest
//
// Origem: prototipo Cowork "Fluxo de Caixa" aprovado [W] 2026-05-09.
// Decisões Q1-Q4 aprovadas [W] 2026-05-14 (memory/requisitos/Financeiro/fluxo-visual-comparison.md).
// Fase 3 deprecação legacy 2026-05-21: tab Realizado absorve Cash Flow legacy
//  (`/account/cash-flow` → 301 → `/financeiro/fluxo?tab=realizado` via PR #1283).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Card } from '@/Components/ui/card';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Segmented } from '@/Components/ui/segmented';
import { Skeleton } from '@/Components/ui/skeleton';
import EmptyState from '@/Components/shared/EmptyState';
import { Deferred, Link, router } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useMemo, type ReactNode } from 'react';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';

// FIN-2 (2026-09-23): forma do TelaFluxo / FinFluxoRealizado do protótipo
// (financeiro-telas-extras.jsx:49-220 · financeiro-relatorios.jsx). Medido na FIN-0a e de
// novo antes desta onda: os cartões já seguiam o tema (Card = bg-card); o que divergia era a
// faixa de KPIs (4 caixas `fin-stat`, valores 28/22/22/22px → 1 cartão dividido, 28px nos 4),
// a paleta fixa das legendas/tabelas e o cabeçalho. Só forma: nenhuma conta muda.
// Apelidos do protótipo → nome vigente: --text-2=--text-dim · --text-3=--text-mute ·
// --hairline=--border-2 (prototipo styles.css:6269-6274). `.fin-ink` sem token na produção:
// valores literais do protótipo (financeiro.css:777-778), com a variante do tema escuro.
const FIN_INK = 'bg-[oklch(0.24_0.012_80)] dark:bg-[oklch(0.32_0.014_80)] text-white';

interface KpiItem {
  rotulo: string;
  valor: ReactNode;
  tom?: string;
  dica: ReactNode;
  escuro?: boolean;
}

function KpiFaixa({ itens }: { itens: KpiItem[] }) {
  return (
    <div className="px-6 pt-4">
      <Stack gap={0} className="bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)] overflow-hidden sm:flex-row divide-y sm:divide-y-0 sm:divide-x divide-[var(--border)]">
        {itens.map((k) => (
          <div key={k.rotulo} className={`flex-1 px-5 py-4 ${k.escuro ? FIN_INK : ''}`}>
            {/* QA 2026-12-10: rótulo a 11,5px (era 10,5 — abaixo do piso de 11px) e, no cartão
                escuro, branco a 75% em vez de --text-mute (cinza 0,555 sobre fundo 0,24 dava
                contraste ~3:1, abaixo do AA para texto pequeno). */}
            <div
              className={`text-[length:var(--fs-2)] uppercase tracking-wider font-medium ${
                k.escuro ? 'text-white/75' : 'text-[var(--text-dim)]'
              }`}
            >
              {k.rotulo}
            </div>
            <div
              className={`mt-1 text-[length:var(--fs-8)] leading-none font-semibold tracking-tight tabular-nums ${
                k.tom ?? (k.escuro ? '' : 'text-[var(--text)]')
              }`}
            >
              {k.valor}
            </div>
            <div
              className={`mt-2 text-[length:var(--fs-2)] ${
                k.escuro ? 'text-white/75' : 'text-[var(--text-dim)]'
              }`}
            >
              {k.dica}
            </div>
          </div>
        ))}
      </Stack>
    </div>
  );
}

interface Dia {
  data: string;
  data_label: string;
  is_today: boolean;
  is_past: boolean;
  entradas: number;
  saidas: number;
  liquido: number;
  saldo_acumulado: number;
  eventos: {
    id: number;
    kind: 'receivable' | 'payable';
    descricao: string;
    contraparte: string;
    categoria: string;
    valor: number;
  }[];
}

interface MesRealizado {
  mes: string;
  mes_label: string;
  ano: number;
  entradas: number;
  saidas: number;
  saldo: number;
  qtd_baixas: number;
  is_current: boolean;
}

interface Realizado {
  meta: {
    meses_janela: number;
    primeiro_mes: string;
    ultimo_mes: string;
    business_id: number;
  };
  totais: {
    entradas: number;
    saidas: number;
    saldo: number;
    qtd_baixas: number;
  };
  meses: MesRealizado[];
}

type TabAtiva = 'projetado' | 'realizado';

interface Props {
  saldo_hoje: number;
  saldo_30d: number;
  pior_dia: { saldo: number; data_label: string };
  margem_minima: number;
  conta: string;
  dias: Dia[];
  tab?: TabAtiva;
  realizado?: Realizado | null;
}

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);

const brlNoSign = (v: number) => brl(Math.abs(v)).replace('R$', '').trim();

// Texto visível só para leitor de tela (padrão do Tailwind).
const SR = 'sr-only';

const PROJETADO_PROPS = ['saldo_hoje', 'saldo_30d', 'pior_dia', 'margem_minima', 'conta', 'dias'];

function TabSwitcher({ tab }: { tab: TabAtiva }) {
  // Segmented do DS (o mesmo controle de Tipo/Origem da Cobrança). QA 2026-12-10: era um
  // par de <button aria-pressed> artesanal; o Segmented dá setas do teclado (roving focus)
  // e o estado selecionado anunciado pelo Radix. URL segue com ?tab=X (deep-link).
  const trocaTab = (alvo: string) => {
    if (alvo === tab || (alvo !== 'projetado' && alvo !== 'realizado')) return;
    // D-14: partial reload — troca de tab só re-busca tab/realizado
    // (as 6 props da projeção já chegaram pelo defer e não são pedidas de novo).
    router.visit(`/financeiro/fluxo?tab=${alvo}`, {
      preserveScroll: true,
      replace: true,
      only: ['tab', 'realizado'],
    });
  };

  const items: { id: TabAtiva; label: string; hint: string }[] = [
    { id: 'projetado', label: 'Projetado', hint: 'próximos 35 dias' },
    { id: 'realizado', label: 'Realizado', hint: 'últimos 12 meses' },
  ];

  return (
    <div className="px-6 pt-3 pb-1">
      <Segmented
        aria-label="Visão do fluxo de caixa"
        value={tab}
        onValueChange={trocaTab}
        options={items.map((it) => ({
          value: it.id,
          label: (
            <Inline asChild gap={2}>
              <span>
                <span>{it.label}</span>
                <span className="text-[length:var(--fs-2)] text-[var(--text-dim)]">{it.hint}</span>
              </span>
            </Inline>
          ),
        }))}
      />
    </div>
  );
}

/** Esqueleto da aba Projetado: mesma geometria da tela (faixa de KPIs, gráfico, eventos). */
function ProjetadoSkeleton() {
  return (
    <div role="status" aria-live="polite">
      <span className={SR}>Carregando a projeção do caixa…</span>
      <div className="px-6 pt-4">
        <Skeleton className="h-[108px] w-full rounded-[11px]" />
      </div>
      <Card className="mx-6 mt-4 p-5">
        <Skeleton className="h-4 w-64" />
        <Skeleton className="mt-4 h-[220px] w-full" />
      </Card>
      <Card className="mx-6 mt-4 mb-4 p-5">
        <Skeleton className="h-4 w-48" />
        <Skeleton className="mt-4 h-24 w-full" />
      </Card>
    </div>
  );
}

/** Esqueleto da aba Realizado. */
function RealizadoSkeleton() {
  return (
    <div role="status" aria-live="polite">
      <span className={SR}>Carregando as movimentações realizadas…</span>
      <div className="px-6 pt-4">
        <Skeleton className="h-[108px] w-full rounded-[11px]" />
      </div>
      <Card className="mx-6 mt-4 p-5">
        <Skeleton className="h-4 w-64" />
        <Skeleton className="mt-4 h-[200px] w-full" />
      </Card>
      <Card className="mx-6 mt-4 mb-4 p-5">
        <Skeleton className="h-4 w-48" />
        <Skeleton className="mt-4 h-40 w-full" />
      </Card>
    </div>
  );
}

/** Ação de saída dos estados vazios: os títulos vivem na Visão unificada. */
function AbrirTitulos({ rotulo }: { rotulo: string }) {
  return (
    <Button asChild size="sm" variant="outline">
      <Link href="/financeiro/unificado">{rotulo}</Link>
    </Button>
  );
}

function Legenda({ itens }: { itens: { rotulo: string; amostra: ReactNode }[] }) {
  return (
    <Inline asChild wrap justify="end" className="gap-x-3 gap-y-1 text-[length:var(--fs-2)] text-[var(--text-dim)]">
      <ul>
        {itens.map((it) => (
          <Inline asChild key={it.rotulo} className="gap-1.5">
            <li>
              {it.amostra}
              {it.rotulo}
            </li>
          </Inline>
        ))}
      </ul>
    </Inline>
  );
}

const amostra = (cls: string) => <span aria-hidden="true" className={`size-2.5 rounded-sm ${cls}`} />;

function ProjetadoView({
  saldo_hoje,
  saldo_30d,
  pior_dia,
  margem_minima,
  conta,
  dias,
}: Pick<Props, 'saldo_hoje' | 'saldo_30d' | 'pior_dia' | 'margem_minima' | 'conta' | 'dias'>) {
  const { minSaldo, maxSaldo } = useMemo(() => {
    const saldos = dias.map((d) => d.saldo_acumulado);
    return {
      minSaldo: Math.min(...saldos, 0),
      maxSaldo: Math.max(...saldos),
    };
  }, [dias]);

  const range = maxSaldo - minSaldo || 1;
  const limitTopPct = (1 - (margem_minima - minSaldo) / range) * 100;

  const proxEventos = dias.filter((d) => !d.is_past && d.eventos.length > 0).slice(0, 7);
  const qtdEventos = proxEventos.reduce((s, d) => s + d.eventos.length, 0);

  // Resumo do gráfico para leitor de tela (QA 2026-12-10). Só lê o que já está nas props
  // e na mesma condição de cor das barras (`saldo_acumulado < margem_minima`): nenhuma conta nova.
  const diasAbaixo = dias.filter((d) => d.saldo_acumulado < margem_minima).length;
  const resumoGrafico =
    dias.length === 0
      ? 'Sem dias para projetar.'
      : `Saldo previsto ao fim de cada dia, de ${dias[0]!.data_label} a ${dias[dias.length - 1]!.data_label}. ` +
        `Menor saldo: ${brl(pior_dia.saldo)} em ${pior_dia.data_label}. ` +
        (diasAbaixo === 0
          ? `Nenhum dia abaixo da margem mínima de ${brl(margem_minima)}.`
          : `${diasAbaixo} ${diasAbaixo === 1 ? 'dia fica' : 'dias ficam'} abaixo da margem mínima de ${brl(margem_minima)}.`);

  return (
    <>
      {/* Onda 18 (2026-05-19) #47 — biz sem ContaBancaria. QA 2026-12-10: Alert do DS no lugar
          da caixa com style inline e do símbolo de informação; alinhado às margens dos cartões (px-6). */}
      {conta === 'Sem conta cadastrada' && (
        <div className="px-6 pt-4">
          <Alert className="border-warning/30 bg-warning-soft text-foreground">
            <TriangleAlert />
            <AlertTitle>Nenhuma conta bancária cadastrada</AlertTitle>
            <AlertDescription className="text-foreground/80">
              <p>Sem o saldo de uma conta, a projeção abaixo começa do zero.</p>
              <Button asChild size="sm" variant="outline" className="mt-1">
                <Link href="/financeiro/contas-bancarias">Cadastrar conta bancária</Link>
              </Button>
            </AlertDescription>
          </Alert>
        </div>
      )}

      {/* FIN-2 — faixa única de KPIs (TelaFluxo :95-117). Expressões de valor idênticas às de
          antes; "Pior dia" ganha o tom de alerta que o charter já pedia ("tone amber"). */}
      <KpiFaixa
        itens={[
          { rotulo: 'Saldo hoje', escuro: true, valor: brl(saldo_hoje), dica: conta },
          {
            rotulo: 'Projeção 30 dias',
            valor: brl(saldo_30d),
            tom: saldo_30d >= saldo_hoje ? 'text-[var(--pos)]' : 'text-[var(--neg)]',
            dica: (
              <>
                {saldo_30d >= saldo_hoje ? 'alta' : 'queda'} de {brl(Math.abs(saldo_30d - saldo_hoje))} em relação a hoje
              </>
            ),
          },
          {
            rotulo: 'Pior dia previsto',
            valor: brl(pior_dia.saldo),
            tom: 'text-[var(--warn)]',
            dica: <>em {pior_dia.data_label}</>,
          },
          { rotulo: 'Margem mínima', valor: brl(margem_minima), dica: 'abaixo dela o dia fica em alerta' },
        ]}
      />

      <Card className="mx-6 mt-4 p-5">
        <Inline align="start" justify="between" gap={4} className="mb-3">
          <div className="min-w-0">
            <h2 className="text-[length:var(--fs-2)] uppercase tracking-wider text-[var(--text-dim)] font-medium">
              Saldo projetado · próximos 35 dias
            </h2>
            {/* Texto da produção mantido no sentido: as barras desenham o SALDO acumulado. O protótipo
                diz "movimento líquido do dia" e calcula `moveBar` sem desenhar — pedido de correção
                ao Design em CODE_NOTES.prompt-cowork-financeiro-2026-09-23.md (item 2). */}
            <p className="text-[length:var(--fs-4)] font-semibold mt-0.5">
              Cada barra é o saldo ao fim do dia; a linha tracejada é a margem mínima
            </p>
          </div>
          {/* QA 2026-12-10: a legenda anunciava "entrada" e "saída", que este gráfico não desenha.
              Agora lista as 4 cores que as barras usam de fato. */}
          <Legenda
            itens={[
              { rotulo: 'dias anteriores', amostra: amostra('bg-[var(--border)]') },
              { rotulo: 'hoje', amostra: amostra('bg-[var(--accent)]') },
              { rotulo: 'próximos dias', amostra: amostra('bg-[var(--text-mute)]') },
              { rotulo: 'abaixo da margem', amostra: amostra('bg-[var(--warn)]') },
            ]}
          />
        </Inline>

        <Inline align="stretch" className="mt-2">
          {/* Eixo do valor: topo e base da escala (os mesmos maxSaldo/minSaldo que dimensionam as barras). */}
          <div
            aria-hidden="true"
            className="w-24 shrink-0 h-[220px] flex flex-col justify-between text-right text-[length:var(--fs-2)] text-[var(--text-dim)] tabular-nums"
          >
            <span>{brl(maxSaldo)}</span>
            <span>{brl(minSaldo)}</span>
          </div>

          <div className="flex-1 min-w-0">
            <div
              role="img"
              aria-label={resumoGrafico}
              className="relative h-[220px] border-y border-[var(--border)]"
            >
              <div className="absolute left-0 right-0 border-t border-dashed border-[var(--warn)]" style={{ top: `${limitTopPct}%` }}>
                <span className="absolute -top-5 right-0 text-[length:var(--fs-2)] text-warning-fg font-medium bg-[var(--surface)] px-1">
                  {brl(margem_minima)} mínimo
                </span>
              </div>
              <div className="absolute inset-0 flex items-end gap-px">
                {dias.map((d) => {
                  const h = ((d.saldo_acumulado - minSaldo) / range) * 100;
                  const baixo = d.saldo_acumulado < margem_minima;
                  return (
                    <div key={d.data} className="flex-1 h-full flex flex-col justify-end relative group">
                      <div
                        className={`w-full ${
                          d.is_past ? 'bg-[var(--border)]' : d.is_today ? 'bg-[var(--accent)]' : 'bg-[var(--text-mute)]'
                        } ${baixo ? '!bg-[var(--warn)]' : ''}`}
                        style={{ height: `${h}%` }}
                      />
                      {d.eventos.length > 0 && (
                        <div className={`hidden group-hover:block absolute -top-14 left-1/2 -translate-x-1/2 z-10 ${FIN_INK} text-[length:var(--fs-2)] rounded px-2 py-1 whitespace-nowrap tabular-nums`}>
                          {d.data_label} · {brl(d.saldo_acumulado)}
                        </div>
                      )}
                    </div>
                  );
                })}
              </div>
            </div>

            <div aria-hidden="true" className="flex gap-px mt-1.5 text-[length:var(--fs-2)] text-[var(--text-dim)] tabular-nums">
              {dias.map((d, i) => (
                <div key={d.data} className={`flex-1 text-center whitespace-nowrap ${d.is_today ? 'font-bold text-[var(--text)]' : ''}`}>
                  {i % 5 === 0 || d.is_today ? d.data_label : ''}
                </div>
              ))}
            </div>
          </div>
        </Inline>

        {/* Alternativa em texto do gráfico (WCAG 1.1.1): os mesmos dias numa tabela, recolhida
            por padrão para não alongar a tela. Valores vêm prontos das props. */}
        <details className="mt-3 text-[length:var(--fs-3)]">
          <summary className="cursor-pointer w-fit rounded text-[var(--text-dim)] hover:text-[var(--text)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--accent)]">
            Ver os {dias.length} dias em tabela
          </summary>
          <div className="mt-2 max-h-[320px] overflow-y-auto rounded-md border border-[var(--border)]">
            <table className="w-full tabular-nums">
              <caption className={SR}>Saldo projetado dia a dia</caption>
              <thead className="sticky top-0 bg-[var(--bg-2)] text-[length:var(--fs-2)] uppercase tracking-wider text-[var(--text-dim)]">
                <tr>
                  <th scope="col" className="pl-4 pr-3 py-2 text-left font-medium">Dia</th>
                  <th scope="col" className="px-3 py-2 text-right font-medium">Entradas</th>
                  <th scope="col" className="px-3 py-2 text-right font-medium">Saídas</th>
                  <th scope="col" className="px-3 py-2 text-right font-medium">Saldo ao fim do dia</th>
                  <th scope="col" className="pr-4 py-2 text-left font-medium">Situação</th>
                </tr>
              </thead>
              <tbody>
                {dias.map((d) => (
                  <tr key={d.data} className="border-t border-[var(--border-2)]">
                    <th scope="row" className="pl-4 pr-3 py-1.5 text-left font-normal text-[var(--text)]">
                      {d.data_label}
                    </th>
                    <td className="px-3 py-1.5 text-right text-[var(--text)]">{brl(d.entradas)}</td>
                    <td className="px-3 py-1.5 text-right text-[var(--text)]">{brl(d.saidas)}</td>
                    <td className="px-3 py-1.5 text-right font-medium text-[var(--text)]">{brl(d.saldo_acumulado)}</td>
                    <td className="pr-4 py-1.5 text-[var(--text-dim)]">
                      {[
                        d.is_today ? 'hoje' : d.is_past ? 'já passou' : null,
                        d.saldo_acumulado < margem_minima ? 'abaixo da margem' : null,
                      ]
                        .filter(Boolean)
                        .join(' · ') || '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </details>
      </Card>

      <Card className="mx-6 mt-4 mb-4 overflow-hidden">
        <div className="px-5 py-3 border-b border-[var(--border)] flex items-center gap-3">
          <div className="min-w-0">
            <h2 className="text-[length:var(--fs-2)] uppercase tracking-wider text-[var(--text-dim)] font-medium whitespace-nowrap">
              Próximos eventos
            </h2>
            <p className="text-[length:var(--fs-4)] font-semibold mt-0.5 whitespace-nowrap">Nos próximos 7 dias</p>
          </div>
          <div className="ml-auto text-[length:var(--fs-2)] text-[var(--text-dim)] whitespace-nowrap shrink-0">
            {qtdEventos} {qtdEventos === 1 ? 'lançamento' : 'lançamentos'}
          </div>
        </div>
        {proxEventos.length === 0 ? (
          <EmptyState
            icon="calendar-check"
            className="py-8"
            title="Nenhum evento programado nos próximos 7 dias."
            description="Títulos a receber e a pagar que vencem nesta semana aparecem aqui."
            action={<AbrirTitulos rotulo="Ver contas a receber e a pagar" />}
          />
        ) : (
          <table className="w-full table-fixed text-[length:var(--fs-3)] tabular-nums">
            <caption className={SR}>Recebimentos e pagamentos dos próximos 7 dias</caption>
            {/* Cabeçalho só para leitor de tela: o visual segue o protótipo (sem thead visível). */}
            <thead className={SR}>
              <tr>
                <th scope="col">Dia</th>
                <th scope="col">Tipo</th>
                <th scope="col">Descrição</th>
                <th scope="col">Contraparte</th>
                <th scope="col">Categoria</th>
                <th scope="col">Valor</th>
                <th scope="col">Saldo ao fim do dia</th>
              </tr>
            </thead>
            <tbody>
              {proxEventos.flatMap((d) =>
                d.eventos.map((ev, j) => (
                  <tr
                    key={ev.id}
                    className={`border-b border-[var(--border-2)] hover:bg-[var(--bg-2)] ${
                      j === 0 ? 'border-t-2 border-t-[var(--border-2)]' : ''
                    }`}
                  >
                    <td className="pl-6 pr-3 py-2 w-[110px] text-[var(--text)]">
                      {j === 0 ? d.data_label : <span className={SR}>{d.data_label}</span>}
                    </td>
                    <td className="px-2 py-2 w-[38px]">
                      <span
                        className={`inline-grid place-items-center rounded size-[22px] ${
                          ev.kind === 'receivable' ? 'bg-success-soft text-success-fg' : 'bg-destructive-soft text-destructive-fg'
                        }`}
                      >
                        <span aria-hidden="true">{ev.kind === 'receivable' ? '↓' : '↑'}</span>
                        <span className={SR}>{ev.kind === 'receivable' ? 'Recebimento' : 'Pagamento'}</span>
                      </span>
                    </td>
                    <td className="px-2 py-2 font-medium text-[var(--text)] truncate" title={ev.descricao}>{ev.descricao}</td>
                    <td className="px-2 py-2 text-[var(--text-dim)] truncate" title={ev.contraparte}>{ev.contraparte}</td>
                    <td className="px-2 py-2 text-[var(--text-dim)] truncate" title={ev.categoria}>{ev.categoria}</td>
                    <td className="pr-6 py-2 w-[130px] text-right font-medium">
                      <span className={ev.kind === 'receivable' ? 'text-[var(--pos)]' : 'text-[var(--text)]'}>
                        {ev.kind === 'receivable' ? '+' : '−'} {brlNoSign(ev.valor)}
                      </span>
                    </td>
                    <td className="pr-6 py-2 text-right text-[var(--text)] font-medium w-[130px]">
                      {j === d.eventos.length - 1 ? brl(d.saldo_acumulado) : ''}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        )}
      </Card>
    </>
  );
}

function RealizadoView({ realizado }: { realizado: Realizado | null | undefined }) {
  // Hook ANTES do early return (Rules of Hooks). meses default [] pra evitar
  // spread em undefined; Math.max([], 1) = 1 (safe).
  const meses = useMemo(() => realizado?.meses ?? [], [realizado]);
  const maxAbs = useMemo(
    () => Math.max(...meses.map((m) => Math.max(m.entradas, m.saidas)), 1),
    [meses],
  );

  // O <Deferred> do pai só monta esta view com o payload pronto; null aqui só acontece se o
  // servidor mandar nulo com tab=realizado (não deveria). Mostra o esqueleto em vez de quebrar.
  if (!realizado) {
    return <RealizadoSkeleton />;
  }

  const { totais, meta } = realizado;
  const temMovimento = meses.some((m) => m.entradas > 0 || m.saidas > 0);
  const periodo = `${meses[0]?.mes_label ?? ''} a ${meses[meses.length - 1]?.mes_label ?? ''}`;
  const janela = `${meta.meses_janela} ${meta.meses_janela === 1 ? 'mês' : 'meses'}`;

  return (
    <>
      {/* FIN-2 — faixa única de KPIs (FinFluxoRealizado do protótipo). Valores idênticos aos de antes. */}
      <KpiFaixa
        itens={[
          {
            rotulo: `Saldo em ${janela}`,
            escuro: true,
            valor: brl(totais.saldo),
            tom: totais.saldo >= 0 ? 'text-[var(--pos)]' : 'text-[var(--neg)]',
            dica: <>de {periodo}</>,
          },
          { rotulo: 'Entradas', valor: brl(totais.entradas), tom: 'text-[var(--pos)]', dica: 'recebimentos confirmados' },
          { rotulo: 'Saídas', valor: brl(totais.saidas), tom: 'text-[var(--neg)]', dica: 'pagamentos confirmados' },
          { rotulo: 'Baixas registradas', valor: totais.qtd_baixas, dica: 'no período' },
        ]}
      />

      {/* Gráfico de barras gêmeas por mês (entradas vs saídas lado a lado) */}
      <Card className="mx-6 mt-4 p-5">
        <Inline align="start" justify="between" gap={4} className="mb-3">
          <div className="min-w-0">
            <h2 className="text-[length:var(--fs-2)] uppercase tracking-wider text-[var(--text-dim)] font-medium">
              Movimentações realizadas · últimos {janela}
            </h2>
            <p className="text-[length:var(--fs-4)] font-semibold mt-0.5">
              Entradas e saídas confirmadas de cada mês, lado a lado
            </p>
          </div>
          <Legenda
            itens={[
              { rotulo: 'entradas', amostra: amostra('bg-[var(--pos)]') },
              { rotulo: 'saídas', amostra: amostra('bg-[var(--neg)]') },
            ]}
          />
        </Inline>

        <Inline align="stretch" className="mt-2">
          <div
            aria-hidden="true"
            className="w-24 shrink-0 h-[200px] flex flex-col justify-between text-right text-[length:var(--fs-2)] text-[var(--text-dim)] tabular-nums"
          >
            <span>{temMovimento ? brl(maxAbs) : ''}</span>
            <span>{brl(0)}</span>
          </div>

          <div className="flex-1 min-w-0">
            <div
              role="img"
              aria-label={`Entradas e saídas confirmadas por mês, de ${periodo}. Os valores de cada mês estão na tabela "Detalhe por mês", logo abaixo.`}
              className="relative h-[200px] border-y border-[var(--border)] flex items-end gap-1"
            >
              {meses.map((m) => {
                const hEnt = (m.entradas / maxAbs) * 100;
                const hSai = (m.saidas / maxAbs) * 100;
                return (
                  <div key={m.mes} className="flex-1 h-full flex items-end gap-0.5 relative group">
                    <div
                      className={`flex-1 bg-[var(--pos)] ${m.is_current ? '' : 'opacity-80'}`}
                      style={{ height: `${hEnt}%` }}
                      title={`${m.mes_label}: entradas ${brl(m.entradas)}`}
                    />
                    <div
                      className={`flex-1 bg-[var(--neg)] ${m.is_current ? '' : 'opacity-80'}`}
                      style={{ height: `${hSai}%` }}
                      title={`${m.mes_label}: saídas ${brl(m.saidas)}`}
                    />
                    <div className={`hidden group-hover:block absolute -top-16 left-1/2 -translate-x-1/2 z-10 ${FIN_INK} text-[length:var(--fs-2)] rounded px-2 py-1 whitespace-nowrap tabular-nums`}>
                      {m.mes_label} · saldo {brl(m.saldo)}
                    </div>
                  </div>
                );
              })}
            </div>

            <div aria-hidden="true" className="flex gap-1 mt-1.5 text-[length:var(--fs-2)] text-[var(--text-dim)] tabular-nums">
              {meses.map((m) => (
                <div
                  key={m.mes}
                  className={`flex-1 text-center whitespace-nowrap ${m.is_current ? 'font-bold text-[var(--text)]' : ''}`}
                >
                  {m.mes_label}
                </div>
              ))}
            </div>
          </div>
        </Inline>
      </Card>

      {/* Tabela detalhada mês × entradas × saídas × saldo */}
      <Card className="mx-6 mt-4 mb-4 overflow-hidden">
        <div className="px-5 py-3 border-b border-[var(--border)] flex items-center gap-3">
          <div className="min-w-0">
            <h2 className="text-[length:var(--fs-2)] uppercase tracking-wider text-[var(--text-dim)] font-medium whitespace-nowrap">
              Detalhe por mês
            </h2>
            <p className="text-[length:var(--fs-4)] font-semibold mt-0.5 whitespace-nowrap">
              {meses.length} {meses.length === 1 ? 'mês' : 'meses'}
            </p>
          </div>
          <div className="ml-auto text-[length:var(--fs-2)] text-[var(--text-dim)] whitespace-nowrap shrink-0">
            {totais.qtd_baixas} {totais.qtd_baixas === 1 ? 'baixa registrada' : 'baixas registradas'}
          </div>
        </div>

        {totais.qtd_baixas === 0 ? (
          <EmptyState
            icon="receipt"
            className="py-8"
            title={`Nenhuma baixa registrada nos últimos ${janela}.`}
            description="Quando um título for recebido ou pago, o valor entra aqui no mês da baixa."
            action={<AbrirTitulos rotulo="Ver contas a receber e a pagar" />}
          />
        ) : (
          <table className="w-full text-[length:var(--fs-3)] tabular-nums">
            <caption className={SR}>Entradas, saídas e saldo de cada mês, com o total do período</caption>
            <thead>
              <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-[length:var(--fs-2)] uppercase tracking-wider text-[var(--text-dim)]">
                <th scope="col" className="pl-6 pr-3 py-2 text-left font-medium">Mês</th>
                <th scope="col" className="px-3 py-2 text-right font-medium">Entradas</th>
                <th scope="col" className="px-3 py-2 text-right font-medium">Saídas</th>
                <th scope="col" className="px-3 py-2 text-right font-medium">Saldo</th>
                <th scope="col" className="pr-6 py-2 text-right font-medium">Baixas</th>
              </tr>
            </thead>
            <tbody>
              {meses.map((m) => (
                <tr
                  key={m.mes}
                  className={`border-b border-[var(--border-2)] hover:bg-[var(--bg-2)] ${
                    m.is_current ? 'bg-[var(--bg-2)]' : ''
                  }`}
                >
                  <th scope="row" className={`pl-6 pr-3 py-2 text-left text-[var(--text)] ${m.is_current ? 'font-semibold' : 'font-normal'}`}>
                    {m.mes_label}
                    {m.is_current && (
                      <span className="ml-2 text-[length:var(--fs-2)] uppercase tracking-wider text-[var(--text-dim)]">atual</span>
                    )}
                  </th>
                  <td className="px-3 py-2 text-right text-[var(--pos)] font-medium">
                    {m.entradas > 0 ? '+ ' + brlNoSign(m.entradas) : '—'}
                  </td>
                  <td className="px-3 py-2 text-right text-[var(--neg)] font-medium">
                    {m.saidas > 0 ? '− ' + brlNoSign(m.saidas) : '—'}
                  </td>
                  <td
                    className={`px-3 py-2 text-right font-semibold ${
                      m.saldo > 0 ? 'text-[var(--pos)]' : m.saldo < 0 ? 'text-[var(--neg)]' : 'text-[var(--text)]'
                    }`}
                  >
                    {brl(m.saldo)}
                  </td>
                  <td className="pr-6 py-2 text-right text-[var(--text-dim)]">{m.qtd_baixas}</td>
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr className="border-t-2 border-t-[var(--border)] bg-[var(--bg-2)] font-semibold">
                <th scope="row" className="pl-6 pr-3 py-2 text-left text-[var(--text)]">Total de {janela}</th>
                <td className="px-3 py-2 text-right text-[var(--pos)]">+ {brlNoSign(totais.entradas)}</td>
                <td className="px-3 py-2 text-right text-[var(--neg)]">− {brlNoSign(totais.saidas)}</td>
                <td
                  className={`px-3 py-2 text-right ${
                    totais.saldo >= 0 ? 'text-[var(--pos)]' : 'text-[var(--neg)]'
                  }`}
                >
                  {brl(totais.saldo)}
                </td>
                <td className="pr-6 py-2 text-right text-[var(--text)]">{totais.qtd_baixas}</td>
              </tr>
            </tfoot>
          </table>
        )}
      </Card>
    </>
  );
}

function FinanceiroFluxo(props: Props) {
  const tab: TabAtiva = props.tab ?? 'projetado';

  const mesesJanela = props.realizado?.meta.meses_janela ?? 12;
  const headerSub =
    tab === 'realizado'
      ? `Realizado nos últimos ${mesesJanela} ${mesesJanela === 1 ? 'mês' : 'meses'}`
      : 'Projeção de 35 dias';

  return (
    <div className="fin-curadoria vendas-aplus">
      {/* Onda 12.8 (2026-05-19) — header canon paridade Unificado */}
      {/* Wave 4 (2026-05-25): migrado pra <PageHeader> canon v3.8 */}
      {/* FIN-2: título "Financeiro · Fluxo de caixa" = protótipo (medido na FIN-0a) e igual ao
          padrão do DRE. A indicação da aba, que o charter exige no header ("Projeção de 35 dias" vs
          "Realizado nos últimos 12 meses"), passa para o subtítulo. Primário "Novo título" = protótipo e
          DRE/Dashboard: só navega para /financeiro/unificado/novo — a tela segue read-only
          (Non-Goal do charter: "mutações via /financeiro/unificado"). */}
      <PageHeader
        title="Financeiro"
        suffix=" · Fluxo de caixa"
        subtitle={
          <>
            {headerSub} ·{' '}
            {tab === 'realizado'
              ? 'entradas e saídas confirmadas, por mês'
              : 'saldo, entradas e saídas dia a dia'}
          </>
        }
        below={<FinanceiroAbas active="fluxo" />}
      >
        <div className="flex-shrink-0 flex items-center gap-1.5 ml-auto">
          <PageHeaderPrimary
            label="Novo título"
            onClick={() => router.visit('/financeiro/unificado/novo')}
          />
        </div>
      </PageHeader>

      <TabSwitcher tab={tab} />

      {/* QA 2026-12-10: as props das duas abas são Inertia::defer no controller (regra Tier 0
          de props caras). O 1º paint traz header e abas; o esqueleto ocupa o lugar dos dados
          até a 2ª request voltar. */}
      {tab === 'projetado' ? (
        <Deferred data={PROJETADO_PROPS} fallback={<ProjetadoSkeleton />}>
          <ProjetadoView
            saldo_hoje={props.saldo_hoje}
            saldo_30d={props.saldo_30d}
            pior_dia={props.pior_dia}
            margem_minima={props.margem_minima}
            conta={props.conta}
            dias={props.dias}
          />
        </Deferred>
      ) : (
        <Deferred data="realizado" fallback={<RealizadoSkeleton />}>
          <RealizadoView realizado={props.realizado ?? null} />
        </Deferred>
      )}
    </div>
  );
}

FinanceiroFluxo.layout = (page: ReactNode) => (
  <AppShellV2
    title="Financeiro — Fluxo de caixa"
    breadcrumbItems={[{ label: 'Financeiro', href: '/financeiro' }, { label: 'Fluxo de caixa' }]}
  >
    <div className="fin-cowork">{page}</div>
  </AppShellV2>
);

export default FinanceiroFluxo;
