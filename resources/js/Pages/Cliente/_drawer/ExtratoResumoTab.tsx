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
import { Link, router } from '@inertiajs/react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import ReceberDividaDialog from '../_show/ReceberDividaDialog';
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

type Estado = { fase: 'carregando' } | { fase: 'erro' } | { fase: 'ok'; linhas: LancamentoVenda[]; total: number; receber: boolean };

export default function ExtratoResumoTab({ contactId, resumo }: ExtratoResumoTabProps) {
  const [estado, setEstado] = useState<Estado>({ fase: 'carregando' });
  const [recebendo, setRecebendo] = useState(false);
  const [recarga, setRecarga] = useState(0);

  useEffect(() => {
    let vivo = true;
    setEstado({ fase: 'carregando' });
    fetch(`/cliente/${contactId}/sales-json`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then((res) => (res.ok ? res.json() : Promise.reject(new Error(`HTTP ${res.status}`))))
      .then((json: { data?: LancamentoVenda[]; total?: number; pode_receber?: boolean }) => {
        if (!vivo) return;
        const linhas = Array.isArray(json?.data) ? json.data : [];
        setEstado({ fase: 'ok', linhas, total: typeof json?.total === 'number' ? json.total : linhas.length, receber: json?.pode_receber === true });
      })
      .catch(() => {
        if (vivo) setEstado({ fase: 'erro' });
      });
    return () => {
      vivo = false;
    };
  }, [contactId, recarga]);

  const kpis: Array<{ valor: string; rotulo: string; perigo?: boolean }> = [
    { valor: String(resumo.totalOs), rotulo: 'OS no total' },
    { valor: String(resumo.osAbertas), rotulo: 'Em aberto' },
    { valor: String(resumo.osAtrasadas), rotulo: 'Atrasadas', perigo: resumo.osAtrasadas > 0 },
    { valor: BRL.format(resumo.valorTotal), rotulo: 'Valor total' },
  ];

  return (
    <Stack gap={3} data-testid="extrato-resumo-root">
      <Grid cols={4} gap={2} data-testid="extrato-kpis">
        {kpis.map((k) => (
          <Stack
            key={k.rotulo}
            gap={1}
            className="rounded-[10px] border border-border bg-background px-[11px] py-[10px]"
          >
            <b
              className={
                'font-mono text-[17px] font-bold tabular-nums ' + (k.perigo ? 'text-destructive-fg' : 'text-foreground')
              }
            >
              {k.valor}
            </b>
            <small className="text-[10.5px] text-muted-foreground">{k.rotulo}</small>
          </Stack>
        ))}
      </Grid>

      <Inline gap={2} wrap>
        <Link
          href={`/contacts/ledger?contact_id=${contactId}`}
          className="rounded-lg border border-border bg-transparent px-3 py-1.5 text-xs text-muted-foreground transition-colors hover:text-foreground"
          data-testid="extrato-abrir-completo"
        >
          Abrir extrato completo
        </Link>
        {/* Crediário da loja: o servidor só manda `pode_receber` com a chave ligada (UC-VLOJ-590). */}
        {estado.fase === 'ok' && estado.receber && resumo.saldoDevedor > 0 && (
          <Button type="button" size="sm" onClick={() => setRecebendo(true)}>Receber pagamento</Button>
        )}
        <span className="text-[11px] text-muted-foreground">período, formato e envio por e-mail ficam na página cheia</span>
      </Inline>

      <Inline gap={2} wrap className="text-[11.5px] text-muted-foreground">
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
      </Inline>

      {resumo.creditoAFavor > 0 && (
        <Stack gap={2} data-testid="extrato-creditos">
          <span className="text-[10.5px] uppercase tracking-[.06em] text-muted-foreground">
            Créditos a favor{' '}
            <em className="font-normal normal-case not-italic tracking-normal text-muted-foreground">
              abatidos na próxima venda; o vendedor pode recusar
            </em>
          </span>
          <Linha id="crédito" texto="Saldo a favor herdado do Financeiro" data="—" valor={resumo.creditoAFavor} positivo />
          <Linha id="total" texto="Crédito a favor do cliente" valor={resumo.creditoAFavor} positivo total />
        </Stack>
      )}

      {recebendo && (
        <ReceberDividaDialog
          contactId={contactId}
          contactName="Dívida desta cliente"
          onClose={() => setRecebendo(false)}
          onSuccess={() => {
            setRecebendo(false);
            setRecarga((n) => n + 1);
            router.reload();
          }}
        />
      )}

      <Stack gap={2} data-testid="extrato-lista">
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
      </Stack>
    </Stack>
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
    <Inline
      gap={2}
      wrap={false}
      className={
        'rounded-[9px] border border-border bg-background px-[11px] py-[9px] text-xs text-foreground' +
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
    </Inline>
  );
}

function Vazio({ texto }: { texto: string }) {
  return (
    <div className="rounded-[10px] border border-dashed border-border p-[26px] text-center text-[11.5px] text-muted-foreground">
      {texto}
    </div>
  );
}
