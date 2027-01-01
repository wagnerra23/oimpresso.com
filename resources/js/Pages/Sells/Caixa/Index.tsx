// Sells/Caixa/Index — cópia visual KB-9.75 da Cowork VendasCaixaPage.
// Onda 6 (ADR 0192 A1 KB-9.75) — Caixa do dia Inertia em /vendas/caixa COEXISTE
// com /cash-register/* Blade legacy (decisão Wagner 2026-05-25 ~15h, pattern
// Cliente Wave A-G drawer 760 · rollback trivial).
// Refs:
//  - prototipo-ui/cowork/Wagner/vendas-extras.jsx · função VendasCaixaPage (linhas 123-354)
//  - memory/requisitos/Sells/Caixa-r1-visual-comparison.md (15 dimensões)
//  - resources/js/Pages/Sells/Caixa/Index.charter.md (rascunho)
//  - ADR 0192 · 0104 MWART · 0107 visual gate · 0114 Cowork loop · 0143 FSM

import AppShellV2 from '@/Layouts/AppShellV2';
import { Button } from '@/Components/ui/button';
import { Stack } from '@/Components/layout';
import { useCallback, useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { usePage, router, Deferred } from '@inertiajs/react';
import AbasVendas from '../_components/AbasVendas';
import { MovimentoDoCaixa } from './_components/MovimentoDoCaixa';
import { parseDecimalPtBR, formatDecimalPtBR } from '@/Lib/numberPtBR';
import {
  Printer, CheckCircle2,
  Banknote, CreditCard, FileText, Landmark, Wallet, ReceiptText,
} from 'lucide-react';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade backend SellController@inertiaCaixa
// ──────────────────────────────────────────────────────────────
interface PorFormaPagamento {
  key: string;
  label: string;
  icon: string;
  clearing: string;
  count: number;
  total: number;
}

interface OsRef {
  id: number;
  invoice_no: string;
  os_ref: string;
}

interface PorOrigem {
  source: 'balcao' | 'oficina' | 'online' | string;
  label: string;
  count: number;
  total: number;
  refs: OsRef[];
}

// Thread 07 venda-menu — turno aberto (SellController::buildCaixaTurnoPayload).
// Totais = CashRegisterUtil::getRegisterDetails (o mesmo do Blade payment_details).
interface TurnoForma {
  key: string;
  label: string;
  vendas: number;
  despesas: number;
  devolucoes: number;
}

interface TurnoMovimento {
  id: number;
  hora: string;
  tipo: string;
  tipoLabel: string;
  formaLabel: string;
  sentido: 'credit' | 'debit' | string;
  valor: number;
  vendaId: number | null;
  invoiceNo: string | null;
}

interface Turno {
  id: number;
  abertoEm: string;
  local: string | null;
  trocoInicial: number;
  totalVendas: number;
  /** Vale-presente, sinal e crédito: não é venda e fica fora das formas, em linha própria (UC-VLOJ-716 e 800). */
  semVenda?: number;
  /** Conta recebida em dinheiro no Financeiro com este caixa aberto, menos o que foi desfeito (UC-SCAIXA-26). */
  doFinanceiro?: number;
  /** Soma das linhas da tabela, sem descontar a devolução das vendas (UC-VLOJ-800). */
  somaVendas?: number;
  somaDevolucoes?: number;
  totalDespesas: number;
  totalDevolucoes: number;
  esperadoDinheiro: number;
  cartoes: number;
  cheques: number;
  userId: number;
  porForma: TurnoForma[];
  movimentos: TurnoMovimento[];
  /** Recebido em venda de outra loja: gravado, e fora desta gaveta (UC-VLOJ-730). */
  foraDoTurno?: { loja: string; forma: string; valor: number }[];
  /** US-FIN-099 — funções ligadas na empresa (nascem desligadas). */
  recursos?: { caixa_movimentos?: boolean; caixa_conferencia?: boolean };
}

interface CaixaPageProps {
  // Agregações do dia: deferidas no controller (grupo 'dia'). undefined até chegarem.
  porFormaPagamento?: PorFormaPagamento[];
  porOrigem?: PorOrigem[];
  totalDia?: number;
  countDia?: number;
  aReceberDia?: number;
  caixaAberto: boolean;
  cashRegisterId: number | null;
  dateSelected: string; // 'Y-m-d'
  turno?: Turno | null; // deferred
  /** Lojas em que a pessoa pode abrir o turno. */
  locais?: { id: number; nome: string }[];
  permissions: {
    view: boolean;
    open?: boolean;
    close: boolean;
  };
}

// ──────────────────────────────────────────────────────────────
// HELPERS
// ──────────────────────────────────────────────────────────────
const fmtBRL = (n: number): string =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n || 0);

// Props deferidas do dia (SellController@inertiaCaixa). O <Deferred> mostra o fallback
// até as 4 chegarem; nenhum número é exibido antes disso.
const DIA_PROPS = ['porFormaPagamento', 'porOrigem', 'totalDia', 'countDia', 'aReceberDia'];

const KpiCarregando = () => (
  <span className="os-kpi-value vc-muted" aria-busy="true">…</span>
);

const fmtDateBr = (ymd: string): string => {
  const parts = ymd.split('-');
  return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : ymd;
};

// ──────────────────────────────────────────────────────────────
// COMPONENTE PRINCIPAL
// ──────────────────────────────────────────────────────────────
export default function SellsCaixaIndex() {
  const { props } = usePage<{ props: CaixaPageProps }>() as unknown as { props: CaixaPageProps };
  const {
    caixaAberto,
    cashRegisterId,
    dateSelected,
    permissions,
    turno,
  } = props;
  const porFormaPagamento = useMemo(() => props.porFormaPagamento ?? [], [props.porFormaPagamento]);
  const porOrigem = props.porOrigem ?? [];
  const totalDia = props.totalDia ?? 0;
  const countDia = props.countDia ?? 0;

  const [date, setDate] = useState<string>(dateSelected);

  // Onda 6 (ADR 0192) — dispatch CustomEvent cross-módulo pra abrir Sells/Index drawer.
  // Listener registrado em Sells/Index Onda 4 (commit e40289010 linha 928).
  // NÃO usa router.visit — preserva contexto Caixa e abre venda em nova aba/janela
  // ou (caso ideal) integra com Sells/Index quando o user navega de volta.
  const openVenda = useCallback((vendaId: number) => {
    // Navega pra /sells com query ?open=ID — Sells/Index detecta na monta
    // e abre o drawer SaleSheet automaticamente.
    router.visit(`/sells?open=${vendaId}`, { preserveScroll: false });
  }, []);

  const onChangeDate = useCallback((newDate: string) => {
    setDate(newDate);
    // D-14: partial reload — só re-busca o que muda com a data. caixaAberto/
    // cashRegisterId/permissions são por user/business (closures no controller).
    router.get(
      '/vendas/caixa',
      { date: newDate },
      {
        preserveState: false,
        preserveScroll: true,
        only: ['porFormaPagamento', 'porOrigem', 'totalDia', 'countDia', 'aReceberDia', 'dateSelected'],
      }
    );
  }, []);

  // Esperado/contado/diferença vivem na seção Conferência física (thread 07, PR 2).
  const cashSales = useMemo(
    () => porFormaPagamento.find(p => p.key === 'cash')?.total || 0,
    [porFormaPagamento]
  );

  const aReceberDoDia = props.aReceberDia ?? 0;

  const onFecharCaixa = useCallback(() => {
    if (caixaAberto && cashRegisterId) {
      // A contagem fica nesta tela: leva até ela, em vez do modal antigo solto numa página em branco.
      const campo = document.getElementById('vc-contado');
      campo?.scrollIntoView({ block: 'center' });
      campo?.focus({ preventScroll: true });
    } else {
      document.getElementById('vc-troco')?.focus();
    }
  }, [caixaAberto, cashRegisterId]);

  const onImprimirZ = useCallback(() => {
    // A folha do caixa aberto, para imprimir (Relatorios/FechamentoCaixa).
    window.open('/cash-register/register-details', '_blank');
  }, []);

  return (
    <div className="sells-cowork">
      <div className="os-page vc-page vd-subpage">
        {/* HEADER */}
        <header className="os-head">
          <div className="os-head-l">
            {/* Medido contra VendasCaixaPage em 2026-11-04 (styles.css .os-head-l h1/p). Inline
                porque a regra do bundle (.sells-cowork .os-head-l h1) venceria utilitário. */}
            <h1 style={{ margin: 0, fontWeight: 700, letterSpacing: '-0.025em', lineHeight: 1.375 }}>
              Caixa do dia
            </h1>
            <p style={{ margin: '2px 0 0', fontSize: 'var(--fs-3)', color: 'var(--text-mute)' }}>
              Conferência por forma de pagamento, sangrias e fechamento
            </p>
          </div>
          <div className="os-head-r">
            <input
              type="date"
              className="vc-date"
              value={date}
              onChange={e => onChangeDate(e.target.value)}
              aria-label="Selecionar data do caixa"
            />
            <button
              type="button"
              className="os-btn ghost"
              onClick={onImprimirZ}
              aria-label="Imprimir Z do caixa"
            >
              <Printer size={11} />
              Imprimir Z
            </button>
            {(caixaAberto ? permissions.close : permissions.open) && (
              <button
                type="button"
                className="os-btn primary"
                onClick={onFecharCaixa}
                aria-label={caixaAberto ? 'Fechar caixa' : 'Abrir caixa'}
              >
                <CheckCircle2 size={11} />
                {caixaAberto ? 'Fechar caixa' : 'Abrir caixa'}
              </button>
            )}
          </div>
        </header>
        <AbasVendas ativa="caixa" linhaInferior />

        {/* KPIs hero */}
        <div className="os-kpis">
          <div className="os-kpi">
            <span className="os-kpi-label">Faturado no dia</span>
            <Deferred data={DIA_PROPS} fallback={<KpiCarregando />}>
              <>
                <span className="os-kpi-value">{fmtBRL(totalDia)}</span>
                <span className="os-kpi-sub">
                  {countDia} venda{countDia !== 1 ? 's' : ''}
                </span>
              </>
            </Deferred>
          </div>
          <div className="os-kpi">
            <span className="os-kpi-label">Vendas em dinheiro</span>
            <Deferred data={DIA_PROPS} fallback={<KpiCarregando />}>
              <span className="os-kpi-value">{fmtBRL(cashSales)}</span>
            </Deferred>
            <span className="os-kpi-sub">entra na gaveta na hora</span>
          </div>
          <div className="os-kpi">
            <span className="os-kpi-label">Caixa</span>
            <span
              className="os-kpi-value"
              style={{
                color: caixaAberto ? 'var(--pos)' : 'var(--text-mute)',
              }}
            >
              {caixaAberto ? 'aberto' : 'fechado'}
            </span>
            <span className="os-kpi-sub">{caixaAberto ? `#${cashRegisterId}` : 'abra o turno para vender'}</span>
          </div>
          <div className="os-kpi">
            <span className="os-kpi-label">Origens hoje</span>
            <Deferred data={DIA_PROPS} fallback={<KpiCarregando />}>
              <span className="os-kpi-value">{porOrigem.length}</span>
            </Deferred>
            <span className="os-kpi-sub">de onde vieram as vendas</span>
          </div>
        </div>

        {/* Grid 4 cards */}
        <div className="vc-grid">
          {/* Section 1 — Por forma de pagamento */}
          <section className="vc-card">
            <header className="vc-card-h">
              <h3>Por forma de pagamento</h3>
              <span className="vc-muted">{fmtDateBr(date)}</span>
            </header>
            <Deferred data={DIA_PROPS} fallback={<p className="vc-empty">Carregando…</p>}>
            {porFormaPagamento.length === 0 && aReceberDoDia <= 0 ? (
              <p className="vc-empty">Sem movimentação no dia.</p>
            ) : (
              <table className="vc-pay-table">
                <thead>
                  <tr>
                    <th>Forma</th>
                    <th className="max-md:hidden">Compensação</th>
                    <th className="vc-num">Vendas</th>
                    <th className="vc-num">Total</th>
                  </tr>
                </thead>
                <tbody>
                  {porFormaPagamento.map(x => (
                    <tr key={x.key}>
                      <td>
                        <span className="vc-pay-icon">{paymentIcon(x.icon)}</span> {x.label}
                        {/* No celular a compensação vai embaixo do nome: com a coluna, o Total saía cortado em 360 px. */}
                        <small className="vc-muted block md:hidden">{x.clearing}</small>
                      </td>
                      <td className="vc-muted max-md:hidden">{x.clearing}</td>
                      <td className="vc-num">{x.count}</td>
                      <td className="vc-num strong">{fmtBRL(x.total)}</td>
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  {/* As formas somam o que entrou; a diferença para o faturado é a venda a prazo. */}
                  {aReceberDoDia > 0 && (
                    <tr>
                      <td colSpan={2}>A receber (venda a prazo)</td>
                      <td className="max-md:hidden" />
                      <td className="vc-num strong">{fmtBRL(aReceberDoDia)}</td>
                    </tr>
                  )}
                  <tr>
                    <td colSpan={2}>Faturado no dia</td>
                    <td className="max-md:hidden" />
                    <td className="vc-num strong">{fmtBRL(totalDia)}</td>
                  </tr>
                </tfoot>
              </table>
            )}
            </Deferred>
          </section>

          {/* Section 2 — Por origem (A1 KB-9.75 · ADR 0192) */}
          <section className="vc-card vc-card-source">
            <header className="vc-card-h">
              <h3>Por origem</h3>
              <span className="vc-muted">balcão · oficina · online</span>
            </header>
            <Deferred data={DIA_PROPS} fallback={<p className="vc-empty">Carregando…</p>}>
            <>
            {porOrigem.length === 0 && (
              <p className="vc-empty">Sem movimentação no dia.</p>
            )}
            {porOrigem.map(g => {
              const pct = totalDia > 0 ? Math.round((g.total / totalDia) * 100) : 0;
              return (
                <div key={g.source} className={`vc-src-row vc-src-${g.source}`}>
                  <div className="vc-src-h">
                    <span className="vc-src-dot" aria-hidden="true" />
                    <b>{g.label}</b>
                    <span className="vc-src-ct">
                      {g.count} venda{g.count !== 1 ? 's' : ''}
                    </span>
                    <span className="vc-src-tot">{fmtBRL(g.total)}</span>
                  </div>
                  <div className="vc-src-bar" aria-hidden="true">
                    <div style={{ width: pct + '%' }} />
                  </div>
                  <div className="vc-src-meta">
                    <small>{pct}% do faturamento do dia</small>
                    {g.source === 'oficina' && g.refs.length > 0 && (
                      <small className="vc-src-refs">
                        {g.refs.slice(0, 3).map((v, i) => (
                          <span key={v.id}>
                            {i > 0 && ' · '}
                            <a
                              href={`/sells?open=${v.id}`}
                              onClick={e => {
                                e.preventDefault();
                                openVenda(v.id);
                              }}
                            >
                              ↗ #{v.os_ref}
                            </a>
                          </span>
                        ))}
                        {g.refs.length > 3 && ` · +${g.refs.length - 3}`}
                      </small>
                    )}
                  </div>
                </div>
              );
            })}
            </>
            </Deferred>
          </section>

          {/* Section 3 — Movimentos do turno (thread 07 · leitura) */}
          <section className="vc-card">
            <header className="vc-card-h">
              <h3>Movimentos do caixa</h3>
              <span className="vc-muted">{caixaAberto ? 'turno aberto · somente leitura' : 'sem turno aberto'}</span>
            </header>
            <Deferred data="turno" fallback={<p className="vc-empty">Carregando turno…</p>}>
              <>
                <TurnoMovimentos turno={turno ?? null} locais={props.locais ?? []} podeAbrir={permissions.open === true} />
                {turno?.recursos?.caixa_movimentos && permissions.close && <MovimentoDoCaixa turnoId={turno.id} />}
              </>
            </Deferred>
          </section>

          {/* Section 4 — Conferência física (thread 07 · PR 2) */}
          <section className="vc-card">
            <header className="vc-card-h">
              <h3>Conferência física</h3>
              <span className="vc-muted">contagem e fechamento do turno</span>
            </header>
            <Deferred data="turno" fallback={<p className="vc-empty">Carregando turno…</p>}>
              <ConferenciaFisica turno={turno ?? null} podeFechar={permissions.close} />
            </Deferred>
          </section>
        </div>
      </div>
    </div>
  );
}

// Diferença exibida: zero = bateu; positivo = sobra; negativo = falta (playbook Caixa R3).
function textoDiferenca(centavos: number | null): string {
  if (centavos === null) return '—';
  if (centavos === 0) return 'bateu certinho';
  return `${centavos > 0 ? 'sobra' : 'falta'} ${fmtBRL(Math.abs(centavos) / 100)}`;
}

// Conferência física: o operador informa o contado; a tela mostra a diferença e fecha o
// turno pelo POST /cash-register/close-register que o modal legado já usa.
// REGRA MESTRE valor: o esperado vem pronto do controller (expressão do modal Blade).
// A única conta aqui é a diferença exibida (não gravada), feita em centavos inteiros.
function ConferenciaFisica({ turno, podeFechar }: { turno: Turno | null; podeFechar: boolean }) {
  const [contado, setContado] = useState('');
  const [cartoes, setCartoes] = useState(String(turno?.cartoes ?? 0));
  const [cheques, setCheques] = useState(String(turno?.cheques ?? 0));
  const [nota, setNota] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  // US-FIN-099: contado das outras formas; a sobra ou falta de cada uma é gravada pelo servidor no fechamento.
  const [outras, setOutras] = useState<Record<string, string>>({});

  if (!turno) {
    return <p className="vc-empty">Sem turno aberto para conferir.</p>;
  }

  const contadoNum = parseDecimalPtBR(contado);
  const temContado = contado.trim() !== '' && Number.isFinite(contadoNum);
  const difCentavos = temContado
    ? Math.round(contadoNum * 100) - Math.round(turno.esperadoDinheiro * 100)
    : null;
  const precisaNota = difCentavos !== null && difCentavos !== 0;

  const fechar = () => {
    if (!temContado) {
      setErro('Informe o valor contado em dinheiro.');
      return;
    }
    if (precisaNota && nota.trim() === '') {
      setErro('Há diferença: escreva a observação de fechamento.');
      return;
    }
    setErro(null);
    setEnviando(true);
    router.post(
      '/cash-register/close-register',
      {
        user_id: turno.userId,
        // pt-BR com 2 casas ("1.234,56"): a forma que o num_uf do backend lê sem ambiguidade.
        closing_amount: formatDecimalPtBR(Math.round(contadoNum * 100) / 100),
        total_card_slips: Number.parseInt(cartoes, 10) || 0,
        total_cheques: Number.parseInt(cheques, 10) || 0,
        closing_note: nota,
        ...(turno.recursos?.caixa_conferencia ? { contado: outras } : {}),
      },
      {
        preserveScroll: true,
        onSuccess: page => {
          if ((page.props as unknown as CaixaPageProps).caixaAberto) {
            setErro('O caixa não fechou. Atualize a página e tente de novo.');
          }
        },
        onFinish: () => setEnviando(false),
      }
    );
  };

  return (
    <>
      <table className="vc-pay-table" aria-label="Conferência do dinheiro">
        <tbody>
          <tr>
            <td>Esperado em dinheiro</td>
            <td className="vc-num strong">{fmtBRL(turno.esperadoDinheiro)}</td>
          </tr>
          <tr>
            <td>
              <label htmlFor="vc-contado">Contado em dinheiro</label>
            </td>
            <td className="vc-num">
              <input
                id="vc-contado"
                className="vc-date"
                inputMode="decimal"
                placeholder="0,00"
                value={contado}
                onChange={e => setContado(e.target.value)}
              />
            </td>
          </tr>
          <tr>
            <td>Diferença</td>
            <td className="vc-num strong" aria-live="polite">
              {textoDiferenca(difCentavos)}
            </td>
          </tr>
          {turno.recursos?.caixa_conferencia && turno.porForma.filter(f => f.key !== 'cash').map(f => (
            <tr key={f.key}>
              <td>
                <label htmlFor={`vc-contado-${f.key}`}>Contado em {f.label}</label>
              </td>
              <td className="vc-num">
                <input id={`vc-contado-${f.key}`} className="vc-date" inputMode="decimal" placeholder="0,00" value={outras[f.key] ?? ''} onChange={e => setOutras(o => ({ ...o, [f.key]: e.target.value }))} />
              </td>
            </tr>
          ))}
          <tr>
            <td>
              <label htmlFor="vc-cartoes">Comprovantes de cartão</label>
            </td>
            <td className="vc-num">
              <input id="vc-cartoes" className="vc-date" type="number" min={0} value={cartoes} onChange={e => setCartoes(e.target.value)} />
            </td>
          </tr>
          <tr>
            <td>
              <label htmlFor="vc-cheques">Cheques</label>
            </td>
            <td className="vc-num">
              <input id="vc-cheques" className="vc-date" type="number" min={0} value={cheques} onChange={e => setCheques(e.target.value)} />
            </td>
          </tr>
        </tbody>
      </table>
      <Stack gap={2} align="start" className="px-4 pb-4 pt-3 [&_textarea]:w-full">
      <label htmlFor="vc-nota" className="vc-muted">
        Observação de fechamento{precisaNota ? ' (obrigatória: há diferença)' : ''}
      </label>
      <textarea id="vc-nota" className="vc-date" rows={2} value={nota} onChange={e => setNota(e.target.value)} />
      {erro && <p className="vc-empty" role="alert">{erro}</p>}
      {podeFechar ? (
        <>
        <Button type="button" size="sm" onClick={fechar} disabled={enviando}>
          <CheckCircle2 size={11} />
          {enviando ? 'Fechando…' : 'Fechar caixa com esta contagem'}
        </Button>
        <a href={`/cash-register/close-register/${turno.id}`} className="vc-muted">Prefiro contar por cédula</a>
        </>
      ) : (
        <p className="vc-empty">Fechar o caixa exige a permissão de fechar caixa.</p>
      )}
      </Stack>
    </>
  );
}

// UC-SCAIXA-25 — abre o turno aqui mesmo, com o troco da gaveta. É o POST da tela antiga
// (/cash-register), que devolve direto para a tela de venda.
function AbrirTurno({ locais }: { locais: { id: number; nome: string }[] }) {
  const [troco, setTroco] = useState('');
  const [local, setLocal] = useState(String(locais[0]?.id ?? ''));
  const [enviando, setEnviando] = useState(false);
  const abrir = (e: FormEvent) => {
    e.preventDefault();
    if (enviando) return;
    setEnviando(true);
    router.post('/cash-register', { amount: formatDecimalPtBR(parseDecimalPtBR(troco) ?? 0), location_id: local }, { onFinish: () => setEnviando(false) });
  };
  return (
    <Stack asChild gap={2} align="start" className="px-4 pb-4 pt-3">
    <form onSubmit={abrir} aria-label="Abrir caixa">
      <label htmlFor="vc-troco">Quanto há de troco na gaveta?</label>
      <input id="vc-troco" className="vc-date" inputMode="decimal" placeholder="0,00" autoFocus value={troco} onChange={e => setTroco(e.target.value)} />
      {locais.length > 1 && (
        <>
          <label htmlFor="vc-local">Loja</label>
          <select id="vc-local" className="vc-date" value={local} onChange={e => setLocal(e.target.value)}>
            {locais.map(l => <option key={l.id} value={l.id}>{l.nome}</option>)}
          </select>
        </>
      )}
      <Button type="submit" size="sm" disabled={enviando}>
        <CheckCircle2 size={11} />
        {enviando ? 'Abrindo…' : 'Abrir caixa e vender'}
      </Button>
    </form>
    </Stack>
  );
}

// Movimentos + totais do turno aberto. Nenhuma conta no front: todo número vem
// pronto do controller (REGRA MESTRE valor) — aqui só formata.
function TurnoMovimentos({ turno, locais, podeAbrir }: { turno: Turno | null; locais: { id: number; nome: string }[]; podeAbrir: boolean }) {
  if (!turno) {
    return podeAbrir && locais.length > 0 ? <AbrirTurno locais={locais} /> : <p className="vc-empty">Nenhum caixa aberto para você.</p>;
  }
  return (
    <>
      <p className="vc-muted vc-turno-info">
        Turno #{turno.id} · aberto em {turno.abertoEm}
        {turno.local ? ` · ${turno.local}` : ''} · troco inicial {fmtBRL(turno.trocoInicial)}
      </p>
      <table className="vc-pay-table" aria-label="Totais do turno por forma de pagamento">
        <thead>
          <tr>
            <th>Forma</th>
            <th className="vc-num vc-fim">Vendas</th>
            <th className="vc-num max-md:hidden">Despesas</th>
            <th className="vc-num max-md:hidden">Devoluções</th>
          </tr>
        </thead>
        <tbody>
          {turno.porForma.filter(f => f.vendas !== 0 || f.despesas !== 0 || f.devolucoes !== 0).map(f => (
            <tr key={f.key}>
              <td {...saidasNoCelular(f.despesas, f.devolucoes)}>{f.label}</td>
              <td className="vc-num vc-fim">{fmtBRL(f.vendas)}</td>
              <td className="vc-num max-md:hidden">{fmtBRL(f.despesas)}</td>
              <td className="vc-num max-md:hidden">{fmtBRL(f.devolucoes)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          <tr>
            <td {...saidasNoCelular(turno.totalDespesas, turno.somaDevolucoes ?? turno.totalDevolucoes)}>Total do turno</td>
            <td className="vc-num strong vc-fim">{fmtBRL(turno.somaVendas ?? turno.totalVendas)}</td>
            <td className="vc-num strong max-md:hidden">{fmtBRL(turno.totalDespesas)}</td>
            <td className="vc-num strong max-md:hidden">{fmtBRL(turno.somaDevolucoes ?? turno.totalDevolucoes)}</td>
          </tr>
          {(turno.semVenda ?? 0) !== 0 && (
            <tr>
              <td>Fora das vendas: vale-presente, sinal e crédito</td>
              <td className="vc-num vc-fim">{fmtBRL(turno.semVenda ?? 0)}</td>
              <td className="max-md:hidden" colSpan={2} />
            </tr>
          )}
          {(turno.doFinanceiro ?? 0) !== 0 && (
            <tr>
              <td>Fora das vendas: recebido no Financeiro</td>
              <td className="vc-num vc-fim">{fmtBRL(turno.doFinanceiro ?? 0)}</td>
              <td className="max-md:hidden" colSpan={2} />
            </tr>
          )}
        </tfoot>
      </table>
      {(turno.foraDoTurno ?? []).length > 0 && (
        <p className="vc-empty" role="note">
          Recebido em outra loja, fora deste turno: {(turno.foraDoTurno ?? []).map(f => `${f.loja}, ${f.forma} ${fmtBRL(f.valor)}`).join(' · ')}.
          Não entra no esperado desta gaveta.
        </p>
      )}
      <h4 className="vc-sub-h" id="vc-lancamentos">Lançamentos do turno</h4>
      {turno.movimentos.length === 0 ? (
        <p className="vc-empty">Sem movimentos no turno.</p>
      ) : (
        <table className="vc-pay-table" aria-labelledby="vc-lancamentos">
          <thead>
            <tr>
              <th>Hora</th>
              <th>Tipo</th>
              <th className="max-md:hidden">Forma</th>
              <th>Venda</th>
              <th className="vc-num">Valor</th>
            </tr>
          </thead>
          <tbody>
            {turno.movimentos.map(m => (
              <tr key={m.id}>
                <td className="vc-muted">{m.hora}</td>
                <td>
                  {m.tipoLabel}
                  <small className="vc-muted block md:hidden">{m.formaLabel}</small>
                </td>
                <td className="max-md:hidden">{m.formaLabel}</td>
                <td>{m.vendaId ? <a href={`/sells?open=${m.vendaId}`}>{m.invoiceNo}</a> : '—'}</td>
                <td className="vc-num">
                  {m.sentido === 'debit' ? '− ' : ''}
                  {fmtBRL(m.valor)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </>
  );
}

/** No celular, despesa e devolução vão embaixo do nome, e só quando existem: as quatro colunas de dinheiro não cabem. */
function saidasNoCelular(despesas: number, devolucoes: number): { 'data-saidas'?: string; className?: string } {
  const saidas = [despesas !== 0 && `Despesas\u00a0${fmtBRL(despesas)}`, devolucoes !== 0 && `Devoluções\u00a0${fmtBRL(devolucoes)}`].filter((x) => x !== false);
  return saidas.length === 0 ? {} : {
    'data-saidas': saidas.join(' · '),
    className: 'max-md:after:block max-md:after:text-xs max-md:after:font-normal max-md:after:text-muted-foreground max-md:after:content-[attr(data-saidas)]',
  };
}

// Mapeia keyword → ícone lucide (AP6 · paridade Cowork ícones leves).
// O wrapper <span className="vc-pay-icon"> já provê margin-right:6px (sells-cowork.css).
function paymentIcon(name: string): ReactNode {
  const cls = 'h-3.5 w-3.5 inline-block align-text-bottom';
  switch (name) {
    case 'cash':
      return <Banknote className={cls} />;
    case 'card':
      return <CreditCard className={cls} />;
    case 'cheque':
      return <FileText className={cls} />;
    case 'transfer':
      return <Landmark className={cls} />;
    case 'advance':
      return <Wallet className={cls} />;
    default:
      return <ReceiptText className={cls} />;
  }
}

SellsCaixaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
