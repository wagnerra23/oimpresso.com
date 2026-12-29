// @memcofre
//   tela: /financeiro/dre
//   module: Financeiro
//   status: live
//   stories: US-FIN-014a, US-FIN-014d (balanco), US-FIN-014e (balancete), US-FIN-070 (custeio)
//   adrs: ui/0114, 0093, 0104, 0107, 0109
//   tests: Modules/Financeiro/Tests/Feature/DreControllerTest, DreBalancoBalanceteTest, tests/Browser/Financeiro/DreIndexTest
//
// Canon: prototipo-ui/cowork/Wagner/financeiro-telas-extras.jsx (TelaDRE linha 361-483)
// Visual-comparison: memory/requisitos/Financeiro/dre-visual-comparison.md (status: approved 2026-05-20)
// Charter: ./Index.charter.md (entregue via PR A #1266)
//
// Fase 4 deprecação legacy (2026-05-21): tabs Balanço + Balancete absorvem
// telas legacy `/account/balance-sheet` e `/account/trial-balance` (redirects
// 301 via PR #1283). Versão GERENCIAL — banner obrigatório.
//
// QA 2026-12-10 (regrade): demonstrativo chega por `Inertia::defer` (skeleton no lugar),
// tabela com semântica de tabela (caption, th scope), números no formato pt-BR,
// navegação entre meses (?anchor=YYYY-MM, já aceito pelo controller), estado vazio
// com saída e aviso de plano de contas no Alert do DS. Nenhum valor é recalculado:
// tudo que aparece vem pronto do DreService; aqui só muda a apresentação.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Grid, Inline } from '@/Components/layout';
import { Deferred, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { AlertTriangle, ChevronLeft, ChevronRight, Download } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { BalancoView, type BalancoData } from './_components/BalancoView';
import { BalanceteView, type BalanceteData } from './_components/BalanceteView';
import { CusteioView, type CusteioData } from './_components/CusteioView';
import AcoesDaTela from '@/Pages/Financeiro/_shared/AcoesDaTela';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import type { PageHeaderOverflowItem } from '@/Components/shared/PageHeaderTabs';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';

// ---------- Tipos das linhas (espelha DRE_LINES canon TelaDRE) ----------

interface LinhaH {
  type: 'h';
  label: string;
  kind: 'rec' | 'ded';
  v: number;
  prev: number;
  pct_rl: number;
  delta_pct: number;
}

interface LinhaI {
  type: 'i';
  label: string;
  indent: number;
  v: number;
  prev: number;
  pct_rl: number;
  delta_pct: number;
}

interface LinhaSubtotal {
  type: 'subtotal';
  label: string;
  v: number;
  prev: number;
  pct_rl: number;
  delta_pct: number;
  highlight?: boolean;
}

type Linha = LinhaH | LinhaI | LinhaSubtotal;

// Fase 4 (2026-05-21): tabs Demonstrativo / Balanço / Balancete
// US-FIN-070 (2026-10-21): + Custeio (RKW e ponto de equilíbrio), só leitura.
type AbaAtiva = 'demonstrativo' | 'balanco' | 'balancete' | 'custeio';

interface Meta {
  periodo_label: string;       // ex "Maio 2026"
  periodo_label_prev: string;  // ex "Abril 2026"
  anchor_mes?: string;         // ex "2026-05"
  prev_mes?: string;           // ex "2026-04"
  base_rl: number;             // Receita Líquida (=100% denominador)
  business_name: string;       // ex "Empresa Teste"
  aviso_sem_mapping: boolean;  // aviso se categorias sem hierarquia
}

interface MargemOperacional {
  atual_pct: number;
  meta_pct: number;            // 12.0 hardcode F1 (US-FIN-DRE-META backlog config tenant)
  prev_pct: number;
  delta_pp: number;
}

interface TopCategoria {
  label: string;
  valor: number;
  pct: number;
}

// ---------- Props vindas do DreController ----------
// meta/linhas/margem_operacional/top_categorias_receita chegam por Inertia::defer
// (2ª request depois do primeiro paint) — por isso opcionais aqui; só são lidas
// dentro do <Deferred>, quando já chegaram.

interface Props {
  meta?: Meta;
  linhas?: Linha[];
  margem_operacional?: MargemOperacional;
  top_categorias_receita?: TopCategoria[];
  // Fase 4 — opcionais (só preenche tab ativa)
  aba?: AbaAtiva;
  balanco?: BalancoData | null;
  balancete?: BalanceteData | null;
  custeio?: CusteioData | null;
}

// ---------- Helpers de APRESENTAÇÃO (nenhum recalcula valor) ----------

const fmtMoeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', minimumFractionDigits: 2 });
const fmtValor = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtPct1 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
const fmtPct0 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });
const fmtDelta = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0, signDisplay: 'exceptZero' });
const fmtPp = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1, signDisplay: 'exceptZero' });

const brl = (v: number): string => fmtMoeda.format(v ?? 0);

// Valor sem o símbolo da moeda (a legenda da tabela diz "em reais"). Até 2026-12-10 era
// `brl(v).replace('R$','')`, que deixava "- 1.234,00" (espaço entre o sinal e o número)
// em todo valor negativo — deduções, custos e despesas.
const valor = (v: number): string => fmtValor.format(v ?? 0);

// "12,5%" — vírgula decimal (pt-BR). Antes `toFixed(1)` mostrava "12.5%".
const pct = (v: number): string => `${fmtPct1.format(v ?? 0)}%`;

const FOCO =
  'outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-offset-1';

// Extrai "Mai/2026" de "Maio 2026" — cabeçalho das duas colunas de mês.
function shortMesAno(periodoLabel: string): string {
  const parts = periodoLabel.split(' ');
  const mes = parts[0]?.slice(0, 3) ?? '';
  const ano = parts[1]?.slice(-4) ?? '';
  return `${mes}/${ano}`;
}

function mesAtualYm(): string {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

function somarMes(ym: string, n: number): string {
  const [y = 0, m = 1] = ym.split('-').map(Number);
  const d = new Date(y, m - 1 + n, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

/** Parâmetros da URL atual que valem para toda a tela (mês e período). */
function paramsDaUrl(): URLSearchParams {
  const atual = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
  const p = new URLSearchParams();
  for (const k of ['anchor', 'periodo']) {
    const v = atual.get(k);
    if (v) p.set(k, v);
  }
  return p;
}

/** URL de exportação do MESMO mês que está na tela (antes ignorava o ?anchor). */
function urlExport(tipo: 'pdf' | 'xlsx' | 'csv', anchorMes?: string): string {
  // Só o mês: F1 só tem período "mes", e o href entra no render (a URL do browser não).
  return `/financeiro/dre/export-${tipo}${anchorMes ? `?anchor=${encodeURIComponent(anchorMes)}` : ''}`;
}

// ---------- Tab Switcher ----------

function TabSwitcher({ aba }: { aba: AbaAtiva }) {
  // Fase 4 — pill segmented control consistente com Fluxo/Index.tsx pattern.
  // router.visit preserva scroll + replace na URL (?aba=X) pra deep-link funcionar.
  const trocaAba = (alvo: AbaAtiva) => {
    if (alvo === aba) return;
    // D-14: partial reload — troca de aba só re-busca aba/balanco/balancete/custeio
    // (o demonstrativo é deferido e não é pedido de novo). O mês (?anchor) e o período
    // seguem na URL: antes a troca de aba os perdia e o Balancete voltava ao mês corrente.
    const p = paramsDaUrl();
    p.set('aba', alvo);
    router.visit(`/financeiro/dre?${p.toString()}`, {
      preserveScroll: true,
      replace: true,
      only: ['aba', 'balanco', 'balancete', 'custeio'],
    });
  };

  const items: { id: AbaAtiva; label: string; hint: string }[] = [
    { id: 'demonstrativo', label: 'Demonstrativo', hint: 'DRE' },
    { id: 'balanco', label: 'Balanço', hint: 'patrimonial' },
    { id: 'balancete', label: 'Balancete', hint: 'verificação' },
    { id: 'custeio', label: 'Custeio', hint: 'ponto de equilíbrio' },
  ];

  return (
    <nav aria-label="Visões do relatório" className="px-6 pt-3 pb-1 max-w-full overflow-x-auto">
      {/* FIN-1 (2026-09-23): paleta fixa → tokens do tema (mesmo mapa do card abaixo). */}
      <div className="inline-flex bg-[var(--bg-2)] rounded-md p-0.5 border border-[var(--border)]">
        {items.map((it) => (
          <button
            key={it.id}
            type="button"
            onClick={() => trocaAba(it.id)}
            className={
              `h-8 px-4 rounded text-[length:var(--fs-3)] flex items-center gap-2 transition tabular-nums whitespace-nowrap ${FOCO} ` +
              (aba === it.id
                ? 'bg-[var(--surface)] shadow-sm font-medium text-[var(--text)]'
                : 'text-[var(--text-dim)] hover:text-[var(--text)]')
            }
            aria-current={aba === it.id ? 'page' : undefined}
          >
            <span>{it.label}</span>
            <span
              // Era --text-mute no inativo, abaixo de 4,5:1 sobre --bg-2; agora --text-dim nos dois.
              className="hidden sm:inline text-[length:var(--fs-1)] uppercase tracking-wider text-[var(--text-dim)]"
            >
              {it.hint}
            </span>
          </button>
        ))}
      </div>
    </nav>
  );
}

// ---------- Skeleton do demonstrativo (enquanto o Inertia::defer chega) ----------

function DemonstrativoSkeleton() {
  return (
    <div role="status" aria-busy="true" aria-live="polite">
      <span className="sr-only">Carregando o demonstrativo do mês…</span>
      <div className="px-6 pt-4" aria-hidden="true">
        <div className="bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)] overflow-hidden">
          <Inline gap={3} className="px-5 py-3 border-b border-[var(--border)]">
            <div className="space-y-1.5">
              <Skeleton className="h-3 w-40" />
              <Skeleton className="h-5 w-28" />
            </div>
            <Skeleton className="ml-auto h-7 w-56" />
          </Inline>
          <div className="divide-y divide-[var(--border-2)]">
            {Array.from({ length: 12 }).map((_, i) => (
              <Inline key={i} gap={4} className="pl-6 pr-6 py-2">
                <Skeleton className="h-3.5" style={{ width: `${140 + ((i * 37) % 120)}px` }} />
                <Skeleton className="ml-auto h-3.5 w-24" />
                <Skeleton className="h-3.5 w-12" />
                <Skeleton className="h-3.5 w-24" />
                <Skeleton className="h-3.5 w-10" />
              </Inline>
            ))}
          </div>
        </div>
      </div>
      <Grid cols={1} gap={4} className="px-6 mt-4 mb-4 lg:grid-cols-2" aria-hidden="true">
        <Skeleton className="h-[148px] rounded-[11px]" />
        <Skeleton className="h-[148px] rounded-[11px]" />
      </Grid>
    </div>
  );
}

// ---------- Célula Δ (variação sobre o mês anterior) ----------

function CelulaDelta({ l, padY, extra, invertida }: { l: Linha; padY: string; extra?: string; invertida?: boolean }) {
  // Sem valor no mês anterior não há base de comparação: o backend devolve 0 nesse caso,
  // e "0%" ao lado de um valor novo dizia "não mudou". Mostra "—" e explica no title.
  const semBase = l.prev === 0;
  // UC-DRE-14: o sinal diz se a linha subiu ou caiu (despesa maior é +); a cor diz se foi bom para o resultado.
  const cor = invertida
    ? 'text-white'
    : semBase || l.v === l.prev
      ? 'text-[var(--text-dim)]'
      : l.v > l.prev
        ? 'text-[var(--pos)]'
        : 'text-[var(--neg)]';
  return (
    <td className={`px-2 ${padY} text-right ${cor} ${extra ?? ''}`} title={semBase ? 'Sem valor no mês anterior' : undefined}>
      {semBase ? (
        <>
          <span aria-hidden="true">—</span>
          <span className="sr-only">sem base no mês anterior</span>
        </>
      ) : (
        `${fmtDelta.format(l.delta_pct)}%`
      )}
    </td>
  );
}

// ---------- Demonstrativo (render só depois que o defer chegou) ----------

function Demonstrativo({
  meta,
  linhas,
  margem_operacional,
  top_categorias_receita,
}: {
  meta: Meta;
  linhas: Linha[];
  margem_operacional: MargemOperacional;
  top_categorias_receita: TopCategoria[];
}) {
  // F1: só "mes" funcional. Demais opções renderizam disabled com tooltip
  // "Em breve" (Q4 do visual-comparison; backlog US-FIN-DRE-PERIODOS).
  const [periodoTab] = useState<'mes' | 'trimestre' | 'ano' | '12m'>('mes');

  const anchor = meta.anchor_mes ?? mesAtualYm();
  const hoje = mesAtualYm();
  const noMesAtual = anchor >= hoje;
  const irParaMes = (ym: string) =>
    router.get('/financeiro/dre', ym === hoje ? {} : { anchor: ym }, { preserveScroll: true });

  const semMovimento = linhas.length > 0 && linhas.every((l) => l.v === 0 && l.prev === 0);
  const semReceita = meta.base_rl === 0;
  const colAtual = shortMesAno(meta.periodo_label);
  const colPrev = shortMesAno(meta.periodo_label_prev);

  return (
    <>
      {meta.aviso_sem_mapping && (
        <div className="px-6 pt-4">
          <Alert role="status" className="border-warning/40 bg-warning-soft text-foreground [&>svg]:text-warning-fg">
            <AlertTriangle />
            <AlertTitle className="line-clamp-none">Os lançamentos deste período não estão classificados</AlertTitle>
            <AlertDescription className="text-foreground/80">
              <p>
                A DRE separa receitas, custos e despesas pela conta do plano de contas escolhida em cada
                lançamento. Nenhum lançamento deste período tem uma conta que a DRE reconheça, por isso os
                valores aparecem zerados. Abra os lançamentos, escolha a conta do plano em cada um (dá para
                fazer vários de uma vez selecionando e usando a ação em lote) e volte aqui. Se mesmo assim
                continuar zerado, fale com o suporte.
              </p>
              <a
                href="/financeiro/unificado"
                className={`font-semibold text-foreground underline underline-offset-2 rounded-sm ${FOCO}`}
              >
                Classificar os lançamentos
              </a>
            </AlertDescription>
          </Alert>
        </div>
      )}

      {/* Card grande — Demonstração de Resultado hierárquica.
          FIN-1 (2026-09-23): paleta fixa stone-* / bg-white trocada pelos tokens do tema, espelhando
          TelaDRE (financeiro-telas-extras.jsx:455-530). Apelidos do protótipo (styles.css:6269-6274) →
          nome vigente na produção: --sunken=--bg-2 · --hairline=--border-2 · --text-2=--text-dim ·
          --text-3/4=--text-mute. Só className — valores e formatadores intactos. */}
      <section className="px-6 pt-4" aria-labelledby="dre-titulo">
        <div className="bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)] overflow-hidden">
          <Inline wrap className="px-5 py-3 border-b border-[var(--border)] gap-x-3 gap-y-2">
            <Inline gap={1} className="min-w-0">
              <Button
                variant="ghost"
                size="icon-sm"
                onClick={() => irParaMes(somarMes(anchor, -1))}
                aria-label={`Ver ${meta.periodo_label_prev}`}
                title="Mês anterior"
              >
                <ChevronLeft />
              </Button>
              <div className="min-w-0 px-1">
                <h2
                  id="dre-titulo"
                  className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] font-medium whitespace-nowrap"
                >
                  Demonstração de Resultado
                </h2>
                <div className="text-[length:var(--fs-5)] font-semibold mt-0.5 whitespace-nowrap">
                  {meta.periodo_label}
                </div>
              </div>
              <Button
                variant="ghost"
                size="icon-sm"
                onClick={() => irParaMes(somarMes(anchor, 1))}
                disabled={noMesAtual}
                aria-label="Ver o mês seguinte"
                title={noMesAtual ? 'Este é o mês atual' : 'Mês seguinte'}
              >
                <ChevronRight />
              </Button>
              {!noMesAtual && (
                <button
                  type="button"
                  onClick={() => irParaMes(hoje)}
                  className={`ml-1 text-[length:var(--fs-2)] text-[var(--text)] underline underline-offset-2 rounded-sm whitespace-nowrap ${FOCO}`}
                >
                  Voltar ao mês atual
                </button>
              )}
            </Inline>
            <Inline gap={2} wrap className="ml-auto">
              {/* Pill toggle Mês/Trimestre/Ano/12m — só Mês funcional F1 (Q4). */}
              <div
                role="group"
                aria-label="Período"
                className="inline-flex bg-[var(--bg-2)] rounded-md p-0.5 border border-[var(--border)]"
              >
                {(['Mês', 'Trimestre', 'Ano', '12m'] as const).map((p) => {
                  const ativo = p === 'Mês' && periodoTab === 'mes';
                  const disabled = p !== 'Mês';
                  return (
                    <button
                      key={p}
                      type="button"
                      disabled={disabled}
                      aria-pressed={ativo}
                      aria-label={disabled ? `${p === '12m' ? '12m (12 meses)' : p}, em breve` : undefined}
                      title={disabled ? 'Em breve' : undefined}
                      className={`h-7 px-3 rounded text-[length:var(--fs-3)] ${FOCO} ${
                        ativo
                          ? 'bg-[var(--surface)] shadow-sm font-medium text-[var(--text)]'
                          : 'text-[var(--text-dim)]'
                      } ${disabled ? 'opacity-60 cursor-not-allowed' : ''}`}
                    >
                      {p}
                    </button>
                  );
                })}
              </div>
              <a
                href={urlExport('pdf', meta.anchor_mes)}
                aria-label={`Baixar a DRE de ${meta.periodo_label} em PDF`}
                className={`h-[30px] px-3 rounded-[7px] border border-[var(--border)] bg-[var(--surface)] text-[length:var(--fs-3)] font-medium text-[var(--text-dim)] hover:bg-[var(--bg-2)] hover:text-[var(--text)] hover:border-[var(--text-mute)] inline-flex items-center gap-1.5 whitespace-nowrap ${FOCO}`}
              >
                <Download size={13} aria-hidden="true" /> PDF
              </a>
              <a
                href={urlExport('xlsx', meta.anchor_mes)}
                aria-label={`Baixar a DRE de ${meta.periodo_label} em Excel`}
                className={`h-[30px] px-3 rounded-[7px] border border-[var(--border)] bg-[var(--surface)] text-[length:var(--fs-3)] font-medium text-[var(--text-dim)] hover:bg-[var(--bg-2)] hover:text-[var(--text)] hover:border-[var(--text-mute)] inline-flex items-center gap-1.5 whitespace-nowrap ${FOCO}`}
              >
                <Download size={13} aria-hidden="true" /> Excel
              </a>
            </Inline>
          </Inline>

          {semMovimento && !meta.aviso_sem_mapping && (
            <div
              role="status"
              className="px-5 py-3 border-b border-[var(--border)] bg-[var(--bg-2)] flex flex-wrap items-center gap-x-3 gap-y-2 text-[length:var(--fs-3)]"
            >
              <span className="text-[var(--text)]">
                Nenhum título com competência em {meta.periodo_label.toLowerCase()} nem em{' '}
                {meta.periodo_label_prev.toLowerCase()}.
              </span>
              <span className="ml-auto flex items-center gap-2">
                <Button variant="outline" size="sm" onClick={() => irParaMes(somarMes(anchor, -1))}>
                  Ver {meta.periodo_label_prev.toLowerCase()}
                </Button>
                <Button variant="outline" size="sm" onClick={() => router.visit('/financeiro/unificado/novo')}>
                  Lançar título
                </Button>
              </span>
            </div>
          )}

          <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] text-[length:var(--fs-3)] tabular-nums">
              <caption className="sr-only">
                Demonstração de resultado de {meta.periodo_label}, comparada com {meta.periodo_label_prev}.
                Valores em reais. % RL é a participação sobre a receita líquida.
              </caption>
              <thead>
                <tr className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] border-b border-[var(--border)] bg-[var(--bg-2)]">
                  <th scope="col" className="pl-6 pr-2 py-2 text-left font-medium">Conta</th>
                  <th scope="col" className="px-2 py-2 text-right font-medium w-[140px]">
                    {colAtual}
                  </th>
                  <th scope="col" className="px-2 py-2 text-right font-medium w-[100px]">
                    <abbr title="Percentual sobre a receita líquida" className="no-underline">% RL</abbr>
                  </th>
                  <th scope="col" className="px-2 py-2 text-right font-medium w-[140px]">
                    {colPrev}
                  </th>
                  <th scope="col" className="px-2 py-2 text-right font-medium w-[80px]">
                    <span aria-hidden="true" title="Variação sobre o mês anterior. Em deduções, custos e despesas, + é gasto maior.">Δ</span>
                    <span className="sr-only">Variação sobre o mês anterior. Em deduções, custos e despesas, mais é gasto maior.</span>
                  </th>
                  <th scope="col" className="pl-2 pr-6 py-2 w-[160px]">
                    <span className="sr-only">Participação (gráfico)</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {linhas.map((l, i) => {
                  if (l.type === 'h') {
                    return (
                      <tr key={i} className="border-b border-[var(--border-2)]">
                        <th scope="row" className="pl-6 pr-2 py-2 text-left font-mono font-medium text-[var(--text)]">
                          {l.label}
                        </th>
                        <td className="px-2 py-2 text-right font-semibold">{valor(l.v)}</td>
                        <td className="px-2 py-2 text-right text-[var(--text-dim)]">{pct(l.pct_rl)}</td>
                        <td className="px-2 py-2 text-right text-[var(--text-dim)]">{valor(l.prev)}</td>
                        <CelulaDelta l={l} padY="py-2" />
                        <td className="pl-2 pr-6" aria-hidden="true"></td>
                      </tr>
                    );
                  }
                  if (l.type === 'i') {
                    const positive = l.v >= 0;
                    return (
                      <tr key={i} className="border-b border-[var(--border-2)] hover:bg-[var(--bg-2)]">
                        <th
                          scope="row"
                          className="pl-6 pr-2 py-1.5 text-left font-mono font-normal text-[var(--text-dim)]"
                          style={{ paddingLeft: 24 + l.indent * 16 }}
                        >
                          {l.label}
                        </th>
                        <td className="px-2 py-1.5 text-right text-[var(--text)]">{valor(l.v)}</td>
                        <td className="px-2 py-1.5 text-right text-[var(--text-dim)]">{pct(l.pct_rl)}</td>
                        <td className="px-2 py-1.5 text-right text-[var(--text-dim)]">{valor(l.prev)}</td>
                        <CelulaDelta l={l} padY="py-1.5" extra="text-[length:var(--fs-2)]" />
                        <td className="pl-2 pr-6 py-1.5" aria-hidden="true">
                          <div className="h-1 bg-[var(--bg-2)] rounded-full overflow-hidden">
                            <div
                              className={`h-full ${positive ? 'bg-[var(--pos)]' : 'bg-[var(--neg)]'}`}
                              style={{
                                width: `${Math.min(100, Math.abs(l.pct_rl) * 3)}%`,
                              }}
                            />
                          </div>
                        </td>
                      </tr>
                    );
                  }
                  // subtotal
                  const positive = l.v >= 0;
                  // Linha final destacada (Resultado operacional): .fin-ink do protótipo
                  // (financeiro.css:777-778), faixa de tinta ESCURA nos dois temas. Não usar
                  // --text/--surface: no escuro eles invertem e a faixa vira superfície clara
                  // (a catraca tema-escuro reprovou em 2026-12-10). Os literais saem quando o
                  // token --ink (#12215) estiver no main.
                  const inv = !!l.highlight;
                  return (
                    <tr
                      key={i}
                      className={`border-y-2 border-[var(--border)] ${
                        inv
                          ? 'bg-[oklch(0.24_0.012_80)] dark:bg-[oklch(0.32_0.014_80)] text-white'
                          : 'bg-[var(--bg-2)]'
                      }`}
                    >
                      <th
                        scope="row"
                        className={`pl-6 pr-2 py-2.5 text-left font-mono font-semibold ${inv ? 'text-white' : ''}`}
                      >
                        {l.label}
                      </th>
                      <td
                        className={`px-2 py-2.5 text-right font-bold text-[length:var(--fs-4)] ${
                          inv ? 'text-white' : positive ? 'text-[var(--pos)]' : 'text-[var(--neg)]'
                        }`}
                      >
                        {valor(l.v)}
                      </td>
                      <td
                        className={`px-2 py-2.5 text-right font-medium ${
                          inv ? 'text-white' : 'text-[var(--text-dim)]'
                        }`}
                      >
                        {pct(l.pct_rl)}
                      </td>
                      <td className={`px-2 py-2.5 text-right ${inv ? 'text-white' : 'text-[var(--text-dim)]'}`}>
                        {valor(l.prev)}
                      </td>
                      <CelulaDelta l={l} padY="py-2.5" extra="font-semibold" invertida={inv} />
                      <td className="pl-2 pr-6" aria-hidden="true"></td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      </section>

      {/* Bottom grid — Margem operacional + Top categorias receita (1 coluna abaixo de 1024px) */}
      <div className="px-6 mt-4 mb-4 grid grid-cols-1 lg:grid-cols-2 gap-4">
        <section
          aria-labelledby="dre-margem"
          className="bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)] p-5"
        >
          <h2 id="dre-margem" className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] font-medium">
            Margem operacional
          </h2>
          {semReceita ? (
            <p className="mt-2 text-[length:var(--fs-3)] text-[var(--text-dim)]">
              Sem receita líquida em {meta.periodo_label.toLowerCase()}: não há margem para calcular.
            </p>
          ) : (
            <>
              <div className="mt-1 text-[length:var(--fs-8)] font-semibold tracking-tight tabular-nums">
                {pct(margem_operacional.atual_pct)}
              </div>
              <div className="mt-2 text-[length:var(--fs-2)] text-[var(--text-dim)]">
                vs <span className="tabular-nums">{pct(margem_operacional.prev_pct)}</span> em{' '}
                {meta.periodo_label_prev.toLowerCase()} ·{' '}
                <span
                  className={`font-medium ${
                    margem_operacional.delta_pp >= 0 ? 'text-[var(--pos)]' : 'text-[var(--neg)]'
                  }`}
                >
                  {fmtPp.format(margem_operacional.delta_pp)} p.p.
                </span>
              </div>
              <div
                className="mt-4 h-2 bg-[var(--bg-2)] rounded-full overflow-hidden"
                role="img"
                aria-label={`Margem de ${pct(margem_operacional.atual_pct)} para uma meta de ${fmtPct0.format(margem_operacional.meta_pct)}%`}
              >
                <div
                  className="h-full bg-[var(--accent)]"
                  style={{
                    width: `${Math.max(0, Math.min(100, margem_operacional.atual_pct))}%`,
                  }}
                />
              </div>
              <div className="mt-1.5 flex justify-between text-[length:var(--fs-1)] text-[var(--text-dim)]" aria-hidden="true">
                <span>0%</span>
                <span>meta {fmtPct0.format(margem_operacional.meta_pct)}%</span>
                <span>100%</span>
              </div>
            </>
          )}
        </section>

        <section
          aria-labelledby="dre-top"
          className="bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)] p-5"
        >
          <h2 id="dre-top" className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] font-medium">
            Top categorias receita · {meta.periodo_label.toLowerCase()}
          </h2>
          {top_categorias_receita.length === 0 ? (
            <p className="mt-3 text-[length:var(--fs-3)] text-[var(--text-dim)]">
              Nenhuma receita operacional lançada em {meta.periodo_label.toLowerCase()}.
            </p>
          ) : (
            <ul className="mt-3 space-y-2.5">
              {top_categorias_receita.map((c) => (
                <li key={c.label}>
                  <div className="flex items-baseline justify-between gap-3 text-[length:var(--fs-3)]">
                    <span className="text-[var(--text)] min-w-0 truncate" title={c.label}>{c.label}</span>
                    <span className="tabular-nums font-medium whitespace-nowrap">
                      {brl(c.valor)}{' '}
                      <span className="text-[var(--text-dim)]">· {fmtPct0.format(c.pct)}%</span>
                    </span>
                  </div>
                  <div className="mt-1 h-1 bg-[var(--bg-2)] rounded-full overflow-hidden" aria-hidden="true">
                    <div
                      className="h-full bg-[var(--pos)]"
                      style={{ width: `${Math.max(0, Math.min(100, c.pct))}%` }}
                    />
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  );
}

// ---------- Page ----------

function FinanceiroDre({
  meta,
  linhas,
  margem_operacional,
  top_categorias_receita,
  aba,
  balanco,
  balancete,
  custeio,
}: Props) {
  const abaAtiva: AbaAtiva = aba ?? 'demonstrativo';
  const acoesDaTela: PageHeaderOverflowItem[] = [
    // B6 "botões honestos" (2026-05-31): só permanece a ação que tem
    // capacidade real AGORA. Reentram quando a capacidade existir.
    {
      key: 'exportar-csv',
      label: 'Exportar CSV',
      icon: <Download size={13} />,
      onClick: () => {
        // Rota real GET /financeiro/dre/export-csv (DreController::exportCsv,
        // StreamedResponse BOM UTF-8), do mesmo mês que está na tela.
        window.location.href = urlExport('csv', meta?.anchor_mes);
      },
      title: 'Baixar DRE em CSV (Excel BR)',
    },
  ];

  return (
    <div className="fin-curadoria vendas-aplus">
      {/* Wave 4 (2026-05-25): migrado pra <PageHeader> canon v3.8 */}
      <PageHeader
        title="Financeiro"
        suffix={
          ' · ' +
          (abaAtiva === 'balanco'
            ? 'Balanço Patrimonial'
            : abaAtiva === 'balancete'
              ? 'Balancete de Verificação'
              : abaAtiva === 'custeio'
                ? 'Custeio e ponto de equilíbrio'
                : 'DRE / Relatórios')
        }
        subtitle={
          meta ? (
            <>{meta.periodo_label} · {meta.business_name} · caixa unificado</>
          ) : (
            <span className="text-[var(--text-dim)]">Carregando o período…</span>
          )
        }
        below={<FinanceiroAbas active="dre" extraOverflowItems={acoesDaTela} />}
      >
        <div className="flex-shrink-0 flex items-center gap-1.5 ml-auto">
          <AcoesDaTela itens={acoesDaTela} />
          {/* FIN-1 (2026-09-23): rótulo "Novo título" = protótipo (TelaDRE / financeiro-page.jsx:224). */}
          <PageHeaderPrimary
            label="Novo título"
            onClick={() => router.visit('/financeiro/unificado/novo')}
          />
        </div>
      </PageHeader>

      <TabSwitcher aba={abaAtiva} />

      {abaAtiva === 'balanco' && <BalancoView balanco={balanco ?? null} />}
      {abaAtiva === 'balancete' && <BalanceteView balancete={balancete ?? null} />}
      {abaAtiva === 'custeio' && <CusteioView custeio={custeio ?? null} />}

      {abaAtiva === 'demonstrativo' && (
        <Deferred
          data={['meta', 'linhas', 'margem_operacional', 'top_categorias_receita']}
          fallback={<DemonstrativoSkeleton />}
        >
          <Demonstrativo
            meta={meta as Meta}
            linhas={linhas ?? []}
            margem_operacional={margem_operacional as MargemOperacional}
            top_categorias_receita={top_categorias_receita ?? []}
          />
        </Deferred>
      )}
    </div>
  );
}

FinanceiroDre.layout = (page: ReactNode) => (
  <AppShellV2
    title="Financeiro — DRE gerencial"
    breadcrumbItems={[
      { label: 'Financeiro', href: '/financeiro' },
      { label: 'DRE' },
    ]}
  >
    <div className="fin-cowork">{page}</div>
  </AppShellV2>
);

export default FinanceiroDre;
