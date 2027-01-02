// SellsTabelaUnificada — tabela base que unifica Lista (KB-9.75 Cowork) e Grade
// Avançada num só componente, controlada por `visibleColumns: ColumnId[]`.
//
// ADR 0178 (memory/decisions/0178-sells-unified-tabs-visao-supersede-0136.md)
// Onda Unificação PR3/6 — extract puro deste PR. Não é montado em Index.tsx
// neste PR (Index continua usando markup inline da Lista + SellsGradeAvancada).
// PR4 faz Index renderizar este componente quando `?unificada=1` + connect a
// `visao` → conjunto de colunas pré-set; PR5 (cutover) torna default; PR6
// (cleanup) deleta SellsGradeAvancada legacy.
//
// Helpers visuais (PipelineDots, FiscalBadgesCell, SaleSlaPill, classifyPill,
// avatarPaletteFor) importados de `Index.tsx` (re-exportados neste mesmo PR
// adicionando `export`). Evita duplicação de ~70 LOC.

import { useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { printSaleReceipt } from '@/Lib/printSaleReceipt';
import { Archive, CircleSlash, Copy, CreditCard, DollarSign, Edit, Eye, FileText, MoreVertical, Printer, Trash2, Undo2 } from 'lucide-react';
import {
  PipelineDots,
  FiscalBadgesCell,
  SaleSlaPill,
  classifyPill,
  avatarPaletteFor,
} from '../Index';
import QuickPaymentPopover from './QuickPaymentPopover';
import { temPrazoAMostrar } from './prazoPagamento';
import VdSource, { type VdSourceKind } from './VdSource';
import MercosulPlate from '@/Components/shared/MercosulPlate';
import { Checkbox } from '@/Components/ui/checkbox';
import { Inline } from '@/Components/layout';
import { COL_HEADERS } from './colunasRotulos';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';

// ──────────────────────────────────────────────────────────────
// TIPOS — sub-conjunto do SaleRow do Index.tsx (mantido independente
// pra evitar circular imports; sincronizar quando shape mudar)
// ──────────────────────────────────────────────────────────────

type SlaKind = 'fresh' | 'warning' | 'overdue' | 'paid';
type PaymentStatus = 'paid' | 'due' | 'partial' | string;
type FiscalStatus = 'pendente' | 'autorizada' | 'rejeitada' | 'denegada' | 'cancelada' | null;
type PillKey = 'todas' | 'paga' | 'pendente' | 'faturada' | 'cancelada' | 'rascunho';

export interface SaleRow {
  id: number;
  transaction_date: string;
  display_date: string | null;
  invoice_no: string;
  final_total: number;
  total_paid: number;
  payment_status: PaymentStatus;
  /** Entrega sem cobrança (UC-SIDX-48): não está pendente, não tem o que receber. */
  bonificacao?: boolean;
  abatida_por_devolucao?: boolean;
  /** Falso = a etapa tem cancelamento, mas não para esta pessoa. */
  pode_cancelar?: boolean;
  /** 'final' | 'draft' (pílula Rascunhos). */
  status?: string;
  customer_name: string | null;
  customer_secondary: string | null;
  location_name: string | null;
  is_overdue: boolean;
  fiscal_status: FiscalStatus;
  fiscal_modelo: '55' | '65' | null;
  current_stage_key: string | null;
  is_grouped_invoice: boolean;
  sla_kind: SlaKind;
  days_to_due: number | null;
  pay_term_number: number | null;
  pay_term_type: 'days' | 'months' | null;
  pipeline_step: number | null;
  pipeline_total: number | null;
  pipeline_label: string | null;
  pipeline_color: string | null;
  seller_id: number | null;
  seller_name: string | null;
  seller_abbr: string | null;
  seller_origin: string;
  items_summary: string | null;
  items_count: number;
  payment_method_label: string | null;
  installments: number;
  /** UC-VLOJ-725 — o rótulo já diz todas as formas ("Dinheiro + Vale-presente"): não leva o "2×". */
  formas_diferentes?: boolean;
  payment_methods_count?: number;
  commission_agent_id?: number | null;
  commission_agent_name?: string | null;
  // Integração Vendas × Oficina (Onda 3 · ADR 0192) — backend devolve no payload
  // /sells-list-json desde Onda 2. source default 'balcao' retroativo.
  source?: VdSourceKind | string;
  source_label?: string;
  os_ref?: string | null;
  /** ADR 0251 — placa do veículo (venda direta de oficina). null = sem veículo. */
  vehicle_plate?: string | null;
  /** Venda com devolução (existe sell_return apontando pra ela). Restaura a
   *  setinha de retorno perdida no rewrite Cowork #1032 (incidente 2026-07-03). */
  has_return?: boolean;
  /** false = sem permissão de devolução: o menu da linha não oferece "Devolução" (UC-DVREG-28). */
  pode_devolver?: boolean;
  /** Falso = a pessoa não edita, ou não exclui, esta venda (UC-SIDX-49). Ausente = mostra, como sempre foi. */
  pode_editar?: boolean;
  pode_excluir?: boolean;
  /** P-031 — venda de onde esta foi duplicada. null/ausente = não duplicada. */
  duplicated_from?: { id: number; invoice_no: string } | null;
  /** P-032 — quanto já voltou de quanto saiu (acumulado por linha). null = sem devolução. */
  devolucao?: { devolvida: number; vendida: number; total: boolean } | null;
}

/** P-032 — "Devolvida" ou "Devolução parcial · 2 de 3" (quantidades somadas das linhas). */
function rotuloDevolucao(d: { devolvida: number; vendida: number; total: boolean } | null | undefined): string | null {
  if (!d || d.devolvida <= 0) return null;
  if (d.total) return 'Devolvida';
  const fmt = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
  return `Devolução parcial · ${fmt(d.devolvida)} de ${fmt(d.vendida)}`;
}

// Identificadores canônicos das colunas. Ordem desta enumeração = ordem default
// quando `visibleColumns` lista todas. PR4 vai expor 3 presets por `visao`.
export type ColumnId =
  | 'check'
  | 'invoice'
  | 'date'
  | 'client'
  | 'seller'
  | 'source'
  | 'pipeline'
  | 'fiscal'
  | 'payment'
  | 'location'
  | 'paid'
  | 'due'
  | 'total'
  | 'status'
  | 'commission';

// 3 presets canônicos (ADR 0178) — exportados pra PR4 importar.
// Onda 3 (ADR 0192) — coluna 'source' entre 'seller' e 'pipeline' nas visões
// Operacional/Produção (cross-source signal). Financeira NÃO ganha — foco é
// $$/comissão, não origem (decisão pragmática: 10 cols já no limite 1280px).
export const COLUMNS_OPERACIONAL: ColumnId[] = [
  'check', 'invoice', 'date', 'client', 'seller', 'source', 'pipeline', 'fiscal', 'payment', 'total', 'status',
];
export const COLUMNS_FINANCEIRA: ColumnId[] = [
  'check', 'invoice', 'date', 'client', 'total', 'paid', 'due', 'payment', 'status', 'commission',
];
export const COLUMNS_PRODUCAO: ColumnId[] = [
  'check', 'invoice', 'date', 'client', 'location', 'source', 'pipeline', 'payment', 'total', 'status',
];

// ──────────────────────────────────────────────────────────────
// HELPERS — formatação BRL/data/hora (duplicados localmente; helpers maiores
// vêm via re-export do Index.tsx)
// ──────────────────────────────────────────────────────────────
const fmt = (n: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n);

const fmtDateDM = (iso: string | null) => {
  if (!iso) return '—';
  const m = iso.match(/^(\d{4})-(\d{2})-(\d{2})/);
  return m ? `${m[3]}/${m[2]}` : iso.slice(0, 5);
};

const fmtTime = (iso: string | null) => {
  if (!iso) return '';
  const m = iso.match(/(\d{2}):(\d{2})/);
  return m ? `${m[1]}:${m[2]}` : '';
};

const PILL_STYLE: Record<PillKey, { bg: string; fg: string; label: string }> = {
  todas: { bg: 'var(--vd-neutral-soft)', fg: 'var(--vd-neutral)', label: '—' },
  // DS v6 (PR3 slice 1) — status pills consomem tokens semânticos canônicos
  // (cockpit.css: --pos/--warn/--neg + -soft), espelham gabarito-vendas c-pill.
  paga: { bg: 'var(--pos-soft)', fg: 'var(--pos)', label: 'Paga' },
  pendente: { bg: 'var(--warn-soft)', fg: 'var(--warn)', label: 'Pendente' },
  // Faturada = tom INFO (azul), como no protótipo (data-vendas.jsx: hue 240) e no Badge `info`
  // do DS. Era --accent sobre --accent-soft: roxo sobre roxo (~4,4:1 no dark) e da mesma cor do
  // botão primário, então a pílula se confundia com ação.
  faturada: { bg: 'var(--color-info-soft)', fg: 'var(--color-info-fg)', label: 'Faturada' },
  cancelada: { bg: 'var(--neg-soft)', fg: 'var(--neg)', label: 'Cancelada' },
  rascunho: { bg: 'var(--vd-neutral-soft)', fg: 'var(--vd-neutral)', label: 'Rascunho' },
};

// ──────────────────────────────────────────────────────────────
// COLUMN DEFS — header + cell por ColumnId
// ──────────────────────────────────────────────────────────────
// Rótulos e larguras em colunasRotulos.ts (também usados pela janela Colunas).

// ──────────────────────────────────────────────────────────────
// PROPS
// ──────────────────────────────────────────────────────────────
interface SellsTabelaUnificadaProps {
  rows: SaleRow[];
  loading: boolean;
  visibleColumns: ColumnId[];
  selectedIds: Set<number>;
  favSet: Set<number>;
  focusIdx: number;
  filteredCount: number;
  rowsRef: React.MutableRefObject<Array<HTMLTableRowElement | null>>;
  onToggleSel: (id: number) => void;
  onToggleAll: () => void;
  onRowClick: (id: number, ri: number) => void;
  onPaySuccess: () => void;
  /**
   * Onda 3 (ADR 0192) — callback quando user clica em `↗ #OS-NNNN` na pill VdSource.
   * Default: navega pra `/repair/producao-oficina?os=OS-NNNN`. Onda 5 (Repair drawer)
   * intercepta pra abrir o drawer da OS direto.
   */
  onPickOs?: (osRef: string) => void;
  /** "Adicionar pagamento" no menu da linha: abre a gaveta na aba Pagamento (UC-SIDX-52). */
  onPagarVenda?: (id: number, indice: number) => void;
  /** "Cancelar venda…" no menu da linha (UC-SIDX-43). */
  onCancelarVenda?: (id: number, indice: number) => void;
}

// No celular cada venda vira um cartão (UC-SIDX-50): número com a data embaixo, total e menu na primeira linha (só o
// número quebra, então total e menu nunca descem), o cliente inteiro na segunda, situação e pagamento na terceira. Antes a tabela pedia rolar para o lado e o cliente saía da tela.
// `!` onde a regra de sells-cowork.css, fora de camada, venceria a classe. No computador segue a tabela.
const CARTAO_NO_CELULAR =
  ' max-sm:flex max-sm:flex-wrap max-sm:items-center max-sm:gap-x-2.5 max-sm:gap-y-1.5 max-sm:border-b max-sm:border-[var(--border)] max-sm:px-3 max-sm:py-3 max-sm:last:border-b-0 max-sm:[&>td]:border-b-0! max-sm:[&>td]:bg-transparent! max-sm:[&>td]:p-0! max-sm:[&>td]:shadow-none! max-sm:[&:has(>.vd-paid)>.vd-pay]:basis-[calc(100%-7rem)]';
const VALOR_COM_ROTULO = 'max-sm:order-11 max-sm:text-xs! max-sm:text-muted-foreground';

// ──────────────────────────────────────────────────────────────
// COMPONENT
// ──────────────────────────────────────────────────────────────
export default function SellsTabelaUnificada({
  rows,
  loading,
  visibleColumns,
  selectedIds,
  favSet,
  focusIdx,
  filteredCount,
  rowsRef,
  onToggleSel,
  onToggleAll,
  onRowClick,
  onPaySuccess,
  onPickOs,
  onPagarVenda,
  onCancelarVenda,
}: SellsTabelaUnificadaProps): ReactNode {
  const colSpan = visibleColumns.length + 1; // + coluna Ações

  // Default handler: navega pra /repair/producao-oficina com ?os=OS-NNNN.
  // Onda 5 (Worker B) intercepta no Repair pra abrir drawer da OS direto.
  const handlePickOs = (osRef: string): void => {
    if (onPickOs) {
      onPickOs(osRef);
      return;
    }
    if (typeof window !== 'undefined') {
      window.location.href = `/repair/producao-oficina?os=${encodeURIComponent(osRef)}`;
    }
  };

  return (
    <div className="os-table-wrap max-sm:px-4!">
      {/* UC-SIDX-12 — a tabela se anuncia (caption), diz quando está carregando (aria-busy) e cada
          cabeçalho declara que é de coluna (scope). Sem isso o leitor de tela lê só células soltas. */}
      <table className="os-table vendas-table vd-aplus-table max-sm:block" aria-busy={loading || undefined}>
        <caption className="sr-only">
          Vendas — {filteredCount} {filteredCount === 1 ? 'venda' : 'vendas'} na visão atual
        </caption>
        <thead className="max-sm:block">
          <tr className="max-sm:block max-sm:[&>th:not(:first-child)]:hidden">
            {visibleColumns.map((id) => {
              const h = COL_HEADERS[id];
              if (id === 'check') {
                return (
                  <th key={id} scope="col" className="max-sm:block max-sm:w-auto! max-sm:px-3! max-sm:py-2!" style={h.style ?? { width: h.width }}>
                    <Inline gap={2} className="items-center">
                      <Checkbox
                        checked={filteredCount > 0 && selectedIds.size === filteredCount}
                        onCheckedChange={onToggleAll}
                        aria-label="Selecionar todas"
                      />
                      <span aria-hidden className="sm:hidden">Selecionar todas</span>
                    </Inline>
                  </th>
                );
              }
              return (
                <th
                  key={id}
                  scope="col"
                  className={h.className}
                  style={h.width ? { width: h.width } : undefined}
                >
                  {h.label}
                </th>
              );
            })}
            {/* Coluna própria do menu ⋮, como no protótipo (vendas-page.jsx). Até 2026-11-21 o menu
                ficava dentro da célula de Status. */}
            <th scope="col" style={{ width: 40 }}><span className="sr-only">Ações</span></th>
          </tr>
        </thead>
        <tbody className="max-sm:block">
          {loading &&
            Array.from({ length: 6 }).map((_, i) => (
              <tr key={`sk${i}`} className="vd-sk-row max-sm:block">
                <td colSpan={colSpan} className="max-sm:block">
                  <div className="vd-sk-bar" style={{ animationDelay: `${i * 60}ms` }} />
                </td>
              </tr>
            ))}
          {!loading &&
            rows.map((v, ri) => {
              const sel = selectedIds.has(v.id);
              const isFocused = ri === focusIdx;
              const isFav = favSet.has(v.id);
              const isUrgent = v.sla_kind === 'overdue';
              const pill = classifyPill(v);
              const ps = v.bonificacao && pill === 'pendente' ? { ...PILL_STYLE.paga, label: 'Bonificação' } : (PILL_STYLE[pill] ?? PILL_STYLE.todas);
              const due = v.bonificacao ? 0 : Math.max(0, v.final_total - v.total_paid);
              // Onda 3 (ADR 0192) — stripe sutil border-left azul quando origem=oficina
              const isFromOficina = v.source === 'oficina';
              return (
                <tr
                  key={v.id}
                  ref={(el) => { rowsRef.current[ri] = el; }}
                  className={
                    'os-row' +
                    (isUrgent ? ' urgent' : '') +
                    (sel ? ' selected' : '') +
                    (isFocused ? ' row-focused' : '') +
                    (isFromOficina ? ' vd-row-oficina max-sm:shadow-[inset_2px_0_0_var(--vd-src-oficina)]' : '') +
                    CARTAO_NO_CELULAR
                  }
                  data-source={v.source ?? 'balcao'}
                  onClick={() => onRowClick(v.id, ri)}
                >
                  {visibleColumns.map((id) => renderCell(id, v, { dataSobONumero: visibleColumns.includes('invoice') && visibleColumns.includes('date'), sel, isFav, ps, due, onToggleSel, onPaySuccess, onPickOs: handlePickOs, onView: () => onRowClick(v.id, ri) }))}
                  <td className="max-sm:order-5 max-sm:[&_.vd-row-act]:size-9!" onClick={(e) => e.stopPropagation()}>
                    <AcoesDaVenda row={v} onView={() => onRowClick(v.id, ri)} onChange={onPaySuccess} onPagar={onPagarVenda && (() => onPagarVenda(v.id, ri))} onCancelar={onCancelarVenda && (() => onCancelarVenda(v.id, ri))} />
                  </td>
                </tr>
              );
            })}
        </tbody>
      </table>
    </div>
  );
}

// ──────────────────────────────────────────────────────────────
// CELL RENDERERS — switch por ColumnId
// ──────────────────────────────────────────────────────────────
interface CellCtx {
  /** No celular a data vai embaixo do número, na mesma célula, para sobrar lugar ao total. */
  dataSobONumero: boolean;
  sel: boolean;
  isFav: boolean;
  ps: { bg: string; fg: string; label: string };
  due: number;
  onToggleSel: (id: number) => void;
  onPaySuccess: () => void;
  onPickOs: (osRef: string) => void;
  /** Abre o drawer de detalhes da venda (mesmo destino do clique na linha). */
  onView: () => void;
}

// Renderiza célula por ColumnId. Helpers maiores (PipelineDots etc) vêm via
// re-export do Index.tsx; pequenos (formatBRL, fmtDateDM) ficam locais.
function renderCell(id: ColumnId, v: SaleRow, ctx: CellCtx): ReactNode {
  switch (id) {
    case 'check':
      return (
        <td key={id} className="vd-chk max-sm:order-1 max-sm:w-auto!" onClick={(e) => e.stopPropagation()}>
          <Checkbox
            checked={ctx.sel}
            onCheckedChange={() => ctx.onToggleSel(v.id)}
            aria-label={`Selecionar venda ${v.invoice_no}`}
          />
        </td>
      );
    case 'invoice':
      return (
        <td key={id} className="vd-id max-sm:order-2 max-sm:min-w-0 max-sm:flex-1 max-sm:[overflow-wrap:anywhere]">
          {ctx.isFav && <span className="vd-fav" title="Favorita (B)">★</span>}
          #{v.invoice_no}
          {v.has_return && (
            <span
              className="vd-return-flag"
              title="Venda com devolução"
              aria-label="Venda com devolução"
            >
              <Undo2 size={12} aria-hidden />
            </span>
          )}
          {v.duplicated_from && (
            <span className="block text-[11px] font-normal text-muted-foreground" data-testid="vd-duplicada-de">
              Duplicada de #{v.duplicated_from.invoice_no}
            </span>
          )}
          {ctx.dataSobONumero && (
            <span className="block font-sans text-xs font-normal text-muted-foreground sm:hidden" data-testid="vd-data-no-celular">
              {fmtDateDM(v.display_date ?? v.transaction_date)} {fmtTime(v.display_date ?? v.transaction_date)}
            </span>
          )}
        </td>
      );
    case 'date':
      return (
        <td key={id} className={`vd-date ${ctx.dataSobONumero ? 'max-sm:hidden' : 'max-sm:order-3'}`}>
          <div>{fmtDateDM(v.display_date ?? v.transaction_date)}</div>
          <div className="vd-time">{fmtTime(v.display_date ?? v.transaction_date)}</div>
        </td>
      );
    case 'client':
      // Largura mínima por dentro: sem ela a tabela espremia o cliente a 60 px e o nome quebrava em três linhas.
      return (
        <td key={id} className="vd-client max-sm:order-6 max-sm:basis-full">
          <div className="vd-client-name sm:min-w-[clamp(110px,20vw-130px,170px)]">{v.customer_name ?? '—'}</div>
          {v.items_summary && <div className="vd-notes">{v.items_summary}</div>}
          {/* ADR 0251 — placa do veículo (venda direta de oficina) na consulta. */}
          {v.vehicle_plate && (
            <div className="mt-1">
              <MercosulPlate plate={v.vehicle_plate} size="sm" />
            </div>
          )}
        </td>
      );
    case 'seller':
      return (
        <td key={id} className="max-sm:hidden">
          {/* O flex fica dentro: na própria célula ele tira a célula da linha (solta no alto, com a borda quebrada). */}
          {v.seller_abbr ? (
            <div className="vd-seller-cell">
              <span className={`vd-av vd-av-${avatarPaletteFor(v.seller_id)}`}>{v.seller_abbr}</span>
              <span className="vd-seller-info">
                <b>{(v.seller_name ?? '').split(' ')[0]}</b>
                <small>{v.seller_origin}</small>
              </span>
            </div>
          ) : (
            <span style={{ opacity: 0.5 }}>—</span>
          )}
        </td>
      );
    case 'source':
      // Onda 3 (ADR 0192) — pill colorida Balcão/Oficina/Online + link ↗ #OS-NNNN clicável.
      // Defesa: se backend não devolveu source (rota legacy), default 'balcao' (zero crash).
      return (
        <td key={id} className="vd-col-source max-sm:hidden" onClick={(e) => e.stopPropagation()}>
          <VdSource
            source={v.source ?? 'balcao'}
            sourceLabel={v.source_label ?? 'Balcão'}
            osRef={v.os_ref ?? null}
            onPickOs={ctx.onPickOs}
          />
        </td>
      );
    case 'pipeline':
      return <td key={id} className="max-sm:order-9 max-sm:ml-auto"><PipelineDots row={v as never} /></td>;
    case 'fiscal':
      return <td key={id} className={v.fiscal_status ? 'max-sm:order-8' : 'max-sm:hidden'}><FiscalBadgesCell row={v as never} /></td>;
    case 'payment':
      return (
        <td key={id} className="vd-pay max-sm:order-8">
          <div className="vd-pay-top">
            {/* Sem nenhum pagamento a célula diz isso por extenso (era "—" + "● —"). Paga sem forma conhecida é a que
                entrou por uma parcela de agrupamento: o lugar de ver é o Financeiro. */}
            {v.payment_method_label ? (
              <span>{!v.formas_diferentes && (v.payment_methods_count ?? 0) > 1 ? `${v.payment_method_label} e mais ${(v.payment_methods_count ?? 0) - 1}` : v.payment_method_label}</span>
            ) : v.total_paid > 0 ? (
              <span>{v.abatida_por_devolucao ? 'Abatida por devolução' : 'No Financeiro'}</span>
            ) : (
              <span className="vd-pay-none">{v.bonificacao ? 'Sem cobrança' : 'Sem pagamento'}</span>
            )}
            {/* São pagamentos gravados, não parcelas: "2×" lia-se como compra em duas vezes. */}
            {v.installments > 1 && !v.formas_diferentes && <span className="vd-inst">{v.installments} pagamentos</span>}
          </div>
          {temPrazoAMostrar(v) && (
            <div className="vd-pay-sla"><SaleSlaPill row={v as never} compact /></div>
          )}
        </td>
      );
    case 'location':
      return <td key={id} className={`vd-loc ${VALOR_COM_ROTULO}`}>{v.location_name ?? '—'}</td>;
    case 'paid':
      return <td key={id} className={`vd-paid ${VALOR_COM_ROTULO} max-sm:before:content-['Pago_']`} style={{ textAlign: 'right' }}>{fmt(v.total_paid)}</td>;
    case 'due':
      return <td key={id} className={`vd-due ${VALOR_COM_ROTULO} max-sm:before:content-['A_receber_']`} style={{ textAlign: 'right' }}>{fmt(ctx.due)}</td>;
    case 'total':
      return <td key={id} className="vd-total max-sm:order-4 max-sm:ml-auto max-sm:whitespace-nowrap">{fmt(v.final_total)}</td>;
    case 'status':
      return (
        <td key={id} className="max-sm:contents">
          <span className="os-stage max-sm:order-7" style={{ background: ctx.ps.bg, color: ctx.ps.fg }}>{ctx.ps.label}</span>
          {rotuloDevolucao(v.devolucao) && (
            <span className="block text-[11px] text-muted-foreground max-sm:order-10 max-sm:basis-full" data-testid="vd-devolucao">
              {rotuloDevolucao(v.devolucao)}
            </span>
          )}
          <div className="vd-row-actions max-sm:hidden!" onClick={(e) => e.stopPropagation()}>
            {v.payment_status !== 'paid' && v.status !== 'draft' && !v.bonificacao && (
              <QuickPaymentPopover
                saleId={v.id}
                invoiceNo={v.invoice_no}
                dueAmount={ctx.due}
                onSuccess={ctx.onPaySuccess}
                trigger={
                  <button className="vd-row-act" title="Registrar pagamento" type="button">
                    <DollarSign size={11} />
                  </button>
                }
              />
            )}
            {v.fiscal_status === 'autorizada' && (
              <button className="vd-row-act" title="Baixar DANFE PDF" type="button"><Archive size={11} /></button>
            )}
            {v.fiscal_status === 'autorizada' && (
              <button className="vd-row-act" title="Baixar XML" type="button"><FileText size={11} /></button>
            )}
            <BotaoImprimirRecibo row={v} />
          </div>
        </td>
      );
    case 'commission':
      return (
        <td key={id} className={`vd-commission ${v.commission_agent_name ? `${VALOR_COM_ROTULO} max-sm:before:content-['Comissão_']` : 'max-sm:hidden'}`}>
          {v.commission_agent_name ? (
            <span
              className="vd-commission-name"
              title={v.commission_agent_name}
              style={{ display: 'inline-block', maxWidth: 108, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', verticalAlign: 'middle' }}
            >
              {v.commission_agent_name.length > 12 ? v.commission_agent_name.slice(0, 12) + '…' : v.commission_agent_name}
            </span>
          ) : (
            <span style={{ opacity: 0.5 }}>—</span>
          )}
        </td>
      );
  }
}

// ──────────────────────────────────────────────────────────────
// AcoesDaVenda — dropdown "Ações" por linha (paridade Blade).
// Restaurado do commit d6f4dddcdc (perdido no rewrite Cowork KB-9.75 #1032).
// Ver/Editar/Adicionar pagamento/Imprimir/Devolução/Excluir. As ações são
// enforcadas no backend (403/permissão); Devolução → /vendas/devolucoes/venda/{id}
// por visita Inertia (SellReturn/Add — carga completa cairia no Blade legado). onView abre o drawer; onChange faz refetch.
// ──────────────────────────────────────────────────────────────
/**
 * UC-SIDX-09 — ícone "Imprimir recibo (R)" da linha. Era um botão sem `onClick` (T6 do teste de
 * usabilidade por tarefa): o clique se perdia e a reimpressão exigia abrir a venda. Usa a mesma
 * ação do detalhe da venda (`Show.tsx::handlePrint` → `printSaleReceipt` em `/sells/{id}/print`),
 * com o mesmo aviso quando o servidor não devolve o recibo.
 */
export function BotaoImprimirRecibo({ row }: { row: SaleRow }) {
  const [imprimindo, setImprimindo] = useState(false);
  const imprimir = async () => {
    if (imprimindo) return;
    setImprimindo(true);
    try {
      await printSaleReceipt({ printUrl: `/sells/${row.id}/print`, invoiceNo: row.invoice_no });
    } catch (err) {
      console.error('Falha ao imprimir venda', err);
      window.alert(err instanceof Error ? err.message : 'Erro ao gerar o recibo.');
    } finally {
      setImprimindo(false);
    }
  };
  return (
    <button
      className="vd-row-act"
      title="Imprimir recibo (R)"
      aria-label="Imprimir recibo"
      type="button"
      disabled={imprimindo}
      onClick={imprimir}
    >
      <Printer size={11} />
    </button>
  );
}

export function AcoesDaVenda({
  row,
  onView,
  onChange,
  onPagar,
  onCancelar,
}: {
  row: SaleRow;
  onView: () => void;
  onChange: () => void;
  /** Abre a gaveta na aba Pagamento (UC-SIDX-52). Sem ele, abre a venda. */
  onPagar?: () => void;
  /** Abre a gaveta já na confirmação de cancelar (UC-SIDX-43). Sem ele, o item não aparece. */
  onCancelar?: () => void;
}) {
  const isPaid = row.payment_status === 'paid';
  // Rascunho: "Continuar venda" no lugar de Editar; sem pagamento e sem devolução,
  // que só existem para venda final (mesmo menu do Blade `sale_pos/draft`).
  const isDraft = row.status === 'draft';
  const rotulo = isDraft ? 'o rascunho' : 'a venda';

  const handleDelete = async () => {
    if (!confirm(`Excluir ${rotulo} ${row.invoice_no}? Essa ação não pode ser desfeita.`)) return;
    try {
      const meta = document.querySelector('meta[name="csrf-token"]');
      const csrf = meta?.getAttribute('content') ?? '';
      const res = await fetch(`/sells/${row.id}`, {
        method: 'DELETE',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrf,
        },
        credentials: 'same-origin',
      });
      // O destroy responde 200 com {success:false, msg} quando recusa (ex.: venda com
      // devolução). Olhar só o status deixava a linha na tela sem explicação.
      const json = await res.json().catch(() => null);
      if (!res.ok || json?.success === false) {
        alert(json?.msg ?? `Falha ao excluir ${rotulo}.`);
        return;
      }
      onChange();
    } catch (e) {
      alert('Erro ao excluir: ' + String((e as Error)?.message || e));
    }
  };

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <button
          type="button"
          className="vd-row-act"
          aria-label="Ações da venda"
          title="Ações"
          onClick={(e) => e.stopPropagation()}
        >
          <MoreVertical size={11} />
        </button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-52" onClick={(e) => e.stopPropagation()}>
        <DropdownMenuItem onClick={onView}>
          <Eye size={14} className="mr-2" />
          Ver detalhes
        </DropdownMenuItem>
        {row.pode_editar !== false && <DropdownMenuItem asChild>
          <a href={`/sells/${row.id}/edit`}>
            <Edit size={14} className="mr-2" />
            {isDraft ? 'Continuar venda' : 'Editar'}
          </a>
        </DropdownMenuItem>}
        {!isPaid && !isDraft && !row.bonificacao && (
          <DropdownMenuItem onClick={onPagar ?? onView}>
            <CreditCard size={14} className="mr-2" />
            Adicionar pagamento
          </DropdownMenuItem>
        )}
        {/* /sells/{id}/print só responde a AJAX: o link com target="_blank" abria aba em branco
            (queixa ROTA LIVRE 2026-12-18). Mesmo caminho do ícone da linha (BotaoImprimirRecibo). */}
        <DropdownMenuItem
          onClick={() => {
            printSaleReceipt({ printUrl: `/sells/${row.id}/print`, invoiceNo: row.invoice_no }).catch((err) => {
              console.error('Falha ao imprimir venda', err);
              window.alert(err instanceof Error ? err.message : 'Erro ao gerar o recibo.');
            });
          }}
        >
          <Printer size={14} className="mr-2" />
          Imprimir nota
        </DropdownMenuItem>
        {/* P-031/P-035 — copia para um rascunho que guarda a origem (SellController::duplicateSell). */}
        <DropdownMenuItem asChild>
          <a href={`/sells/duplicate/${row.id}`}>
            <Copy size={14} className="mr-2" />
            Duplicar
          </a>
        </DropdownMenuItem>
        {!isDraft && row.pode_devolver !== false && (
        <DropdownMenuItem asChild>
          <Link href={`/vendas/devolucoes/venda/${row.id}`}>
            <Undo2 size={14} className="mr-2" />
            Devolução
          </Link>
        </DropdownMenuItem>
        )}
        {/* Só a venda que segue as etapas tem o que cancelar por aqui; as outras seguem como sempre. */}
        {onCancelar && !isDraft && row.status !== 'cancelled' && row.current_stage_key && row.pode_cancelar !== false && (
          <DropdownMenuItem variant="destructive" onClick={onCancelar}>
            <CircleSlash size={14} className="mr-2" />
            Cancelar venda…
          </DropdownMenuItem>
        )}
        {row.pode_excluir !== false && <DropdownMenuItem variant="destructive" onClick={handleDelete}>
          <Trash2 size={14} className="mr-2" />
          {isDraft ? 'Excluir rascunho' : 'Excluir'}
        </DropdownMenuItem>}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
