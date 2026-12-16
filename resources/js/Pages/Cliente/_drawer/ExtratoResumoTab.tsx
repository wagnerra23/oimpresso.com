// Gaveta do cliente › Operações › Extrato — na forma do protótipo (G-17, decisão [F] 2026-12-16).
// Âncora: `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` · CdOperacoes, sub === "ledger"
// (estilos `cliente-drawer760.css` .cd-kpis/.cd-ops-acao/.cd-inline/.cd-creditos/.cd-li).
//
// O que mostra: 4 números (OS no total · Em aberto · Atrasadas · Valor total), o botão "Abrir extrato
// completo" (página cheia /contacts/ledger, onde ficam período, formato, PDF e envio por e-mail),
// a linha Frescor · Saldo em aberto · Crédito a favor, o bloco "Créditos a favor" quando houver, e a
// lista de lançamentos (vendas do cliente, pelo mesmo endpoint da aba Vendas).
//
// Até 2026-12-16 esta sub-aba renderizava o `_show/LedgerTab` sem dados (o OssTab não passava
// `ledger`), e a gaveta mostrava os filtros e um carregando que não terminava.
//
// Diferença declarada do protótipo: a coluna "item" mostra a referência da venda (ou a filial),
// porque uma venda tem vários produtos e não existe um item único. Tier 0: o endpoint filtra por
// business_id e 404 cross-tenant (ContactController::salesJson).

import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { FrescorPill, SaldoCell } from '../_components/Pills';

export interface ExtratoResumo {
  totalOs: number;
  osAbertas: number;
  osAtrasadas: number;
  valorTotal: number;
  saldoDevedor: number;
  creditoAFavor: number;
  lastPurchaseAt: string | null;
}

interface LancamentoVenda {
  id: number;
  invoice_no: string;
  ref_no: string | null;
  transaction_date: string | null;
  final_total: number;
  payment_status: string;
  location_name: string | null;
}

export interface ExtratoResumoTabProps {
  contactId: number;
  resumo: ExtratoResumo;
}

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

const formatarData = (iso: string | null): string => {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  return new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(d);
};

const SITUACAO: Record<string, string> = {
  paid: 'paga',
  partial: 'parcial',
  due: 'em aberto',
  overdue: 'vencida',
};

type Estado = { fase: 'carregando' } | { fase: 'erro' } | { fase: 'ok'; linhas: LancamentoVenda[]; total: number };

export default function ExtratoResumoTab({ contactId, resumo }: ExtratoResumoTabProps) {
  const [estado, setEstado] = useState<Estado>({ fase: 'carregando' });

  useEffect(() => {
    let vivo = true;
    setEstado({ fase: 'carregando' });
    fetch(`/cliente/${contactId}/sales-json`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then((res) => (res.ok ? res.json() : Promise.reject(new Error(`HTTP ${res.status}`))))
      .then((json: { data?: LancamentoVenda[]; total?: number }) => {
        if (!vivo) return;
        const linhas = Array.isArray(json?.data) ? json.data : [];
        setEstado({ fase: 'ok', linhas, total: typeof json?.total === 'number' ? json.total : linhas.length });
      })
      .catch(() => {
        if (vivo) setEstado({ fase: 'erro' });
      });
    return () => {
      vivo = false;
    };
  }, [contactId]);

  const kpis: Array<{ valor: string; rotulo: string; perigo?: boolean }> = [
    { valor: String(resumo.totalOs), rotulo: 'OS no total' },
    { valor: String(resumo.osAbertas), rotulo: 'Em aberto' },
    { valor: String(resumo.osAtrasadas), rotulo: 'Atrasadas', perigo: resumo.osAtrasadas > 0 },
    { valor: BRL.format(resumo.valorTotal), rotulo: 'Valor total' },
  ];

  return (
    <div className="flex flex-col gap-3" data-testid="extrato-resumo-root">
      <div className="grid grid-cols-4 gap-[9px]" data-testid="extrato-kpis">
        {kpis.map((k) => (
          <div
            key={k.rotulo}
            className="flex flex-col gap-[3px] rounded-[10px] border border-border bg-background px-[11px] py-[10px]"
          >
            <b
              className={
                'font-mono text-[17px] font-bold tabular-nums ' + (k.perigo ? 'text-destructive-fg' : 'text-foreground')
              }
            >
              {k.valor}
            </b>
            <small className="text-[10.5px] text-muted-foreground">{k.rotulo}</small>
          </div>
        ))}
      </div>

      <div className="flex flex-wrap items-center gap-2.5">
        <Link
          href={`/contacts/ledger?contact_id=${contactId}`}
          className="rounded-lg border border-border bg-transparent px-3 py-1.5 text-xs text-muted-foreground transition-colors hover:text-foreground"
          data-testid="extrato-abrir-completo"
        >
          Abrir extrato completo
        </Link>
        <span className="text-[11px] text-muted-foreground">período, formato e envio por e-mail ficam na página cheia</span>
      </div>

      <div className="flex flex-wrap items-center gap-2 text-[11.5px] text-muted-foreground">
        <span>Frescor</span>
        <FrescorPill lastPurchaseAt={resumo.lastPurchaseAt} />
        <span className="opacity-50">·</span>
        <span>Saldo em aberto</span>
        <SaldoCell valor={resumo.saldoDevedor} />
        {resumo.creditoAFavor > 0 && (
          <>
            <span className="opacity-50">·</span>
            <span>Crédito a favor</span>
            <b className="font-semibold text-success-fg">{BRL.format(resumo.creditoAFavor)}</b>
          </>
        )}
      </div>

      {resumo.creditoAFavor > 0 && (
        <div className="flex flex-col gap-1.5" data-testid="extrato-creditos">
          <span className="text-[10.5px] uppercase tracking-[.06em] text-muted-foreground">
            Créditos a favor{' '}
            <em className="font-normal normal-case not-italic tracking-normal text-muted-foreground">
              abatidos na próxima venda; o vendedor pode recusar
            </em>
          </span>
          <Linha id="crédito" texto="Saldo a favor herdado do Financeiro" data="—" valor={resumo.creditoAFavor} positivo />
          <Linha id="total" texto="Crédito a favor do cliente" valor={resumo.creditoAFavor} positivo total />
        </div>
      )}

      <div className="flex flex-col gap-1.5" data-testid="extrato-lista">
        {estado.fase === 'carregando' &&
          [0, 1, 2].map((i) => <div key={i} className="h-[38px] animate-pulse rounded-[9px] bg-muted/40" />)}
        {estado.fase === 'erro' && <Vazio texto="Não foi possível carregar os lançamentos. Abra o extrato completo." />}
        {estado.fase === 'ok' && estado.linhas.length === 0 && <Vazio texto="Nenhum lançamento no extrato." />}
        {estado.fase === 'ok' &&
          estado.linhas.map((v) => (
            <Linha
              key={v.id}
              id={`#${v.invoice_no}`}
              texto={v.ref_no || v.location_name || '—'}
              situacao={SITUACAO[v.payment_status] ?? v.payment_status}
              data={formatarData(v.transaction_date)}
              valor={v.final_total}
            />
          ))}
        {estado.fase === 'ok' && estado.total > estado.linhas.length && (
          <span className="text-[11px] text-muted-foreground">
            Mostrando os {estado.linhas.length} mais recentes de {estado.total}. O extrato completo tem todos.
          </span>
        )}
      </div>
    </div>
  );
}

function Linha({
  id,
  texto,
  situacao,
  data,
  valor,
  positivo = false,
  total = false,
}: {
  id: string;
  texto: string;
  situacao?: string;
  data?: string;
  valor: number;
  positivo?: boolean;
  total?: boolean;
}) {
  return (
    <div
      className={
        'flex items-center gap-2.5 rounded-[9px] border border-border bg-background px-[11px] py-[9px] text-xs text-foreground' +
        (total ? ' font-semibold' : '')
      }
    >
      <span className="flex-none font-mono text-[11.5px] text-muted-foreground">{id}</span>
      <span className="min-w-0 flex-1 truncate">{texto}</span>
      {situacao && (
        <span className="flex-none rounded-full border border-border px-2 py-0.5 text-[10.5px] text-muted-foreground">
          {situacao}
        </span>
      )}
      {data && <span className="flex-none font-mono text-[11.5px] text-muted-foreground">{data}</span>}
      <span className={'flex-none font-mono text-xs tabular-nums' + (positivo ? ' text-success-fg' : '')}>
        {BRL.format(valor)}
      </span>
    </div>
  );
}

function Vazio({ texto }: { texto: string }) {
  return (
    <div className="rounded-[10px] border border-dashed border-border p-[26px] text-center text-[11.5px] text-muted-foreground">
      {texto}
    </div>
  );
}
