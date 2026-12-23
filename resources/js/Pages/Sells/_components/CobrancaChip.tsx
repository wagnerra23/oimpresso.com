// CobrancaChip.tsx — chip footer drawer Sells com 5 estados (paid/pending/overdue/error/none)
// Button do DS desde 2026-12-22: mesmo tamanho dos botões vizinhos e cor que acompanha o tema.
// ADR 0144 + ADR 0170 PaymentGateway.

import { useState } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import CobrancaDrawer from './CobrancaDrawer';
import { hojeLocal } from './visaoSalva';

export type CobrancaKind = 'paid' | 'pending' | 'overdue' | 'error' | 'none';

export interface CobrancaState {
  kind: CobrancaKind;
  cob?: {
    id: number;
    valor: number;
    tipo: string;
    gateway: string;
    vencimento: string | null;
    paga_em: string | null;
    emitida_em: string | null;
    erro_msg: string | null;
    pix_emv?: string | null;
    linha_digitavel?: string | null;
  };
}

export interface VendaContext {
  id: number;
  invoice_no: string;
  customer_name: string | null;
  final_total: number;
}

interface Props {
  venda: VendaContext;
  state: CobrancaState;
}

const fmtDateBR = (iso: string | null) => {
  if (!iso) return '';
  const [y, m, d] = iso.split('-');
  return `${d}/${m}/${y.slice(2)}`;
};

const daysFrom = (iso: string | null, today = hojeLocal()) => {
  if (!iso) return 0;
  const [yt, mt, dt] = today.split('-').map(Number);
  const [y, m, d] = iso.split('-').map(Number);
  return Math.round((new Date(y, m - 1, d).getTime() - new Date(yt, mt - 1, dt).getTime()) / 86400000);
};

export default function CobrancaChip({ venda, state }: Props) {
  const [drawerOpen, setDrawerOpen] = useState(false);

  return (
    <>
      {state.kind === 'none' && (
        <Button
          size="sm" variant="outline"
          onClick={() => setDrawerOpen(true)}
          title="Emitir boleto ou Pix desta venda"
          aria-label="Emitir cobrança"
        >
          <Plus className="h-3 w-3" />Emitir cobrança
        </Button>
      )}

      {state.kind === 'paid' && state.cob && (
        <Button
          size="sm" variant="outline" className="text-success-fg"
          onClick={() => setDrawerOpen(true)}
          title={`Cobrança #${state.cob.id} paga em ${fmtDateBR(state.cob.paga_em?.slice(0, 10) ?? null)} via ${state.cob.gateway}`}
        >
          <span aria-hidden="true" className="size-1.5 rounded-full bg-success" />
          Cobrança #{state.cob.id} paga
        </Button>
      )}

      {state.kind === 'pending' && state.cob && (
        <Button
          size="sm" variant="outline"
          onClick={() => setDrawerOpen(true)}
          title={`Cobrança #${state.cob.id} emitida · vence ${fmtDateBR(state.cob.vencimento)} via ${state.cob.gateway}`}
        >
          <span aria-hidden="true" className="size-1.5 rounded-full bg-info" />
          Cobrança #{state.cob.id} · vence {fmtDateBR(state.cob.vencimento)}
        </Button>
      )}

      {state.kind === 'overdue' && state.cob && (
        <Button
          size="sm" variant="outline" className="text-destructive-fg"
          onClick={() => setDrawerOpen(true)}
          title={`Cobrança #${state.cob.id} vencida há ${-daysFrom(state.cob.vencimento)}d`}
        >
          <span aria-hidden="true" className="size-1.5 rounded-full bg-destructive" />
          Cobrança #{state.cob.id} vencida · {-daysFrom(state.cob.vencimento)}d
        </Button>
      )}

      {state.kind === 'error' && state.cob && (
        <Button
          size="sm" variant="outline" className="text-destructive-fg"
          onClick={() => setDrawerOpen(true)}
          title={state.cob.erro_msg || 'Erro de emissão'}
        >
          <span aria-hidden="true" className="size-1.5 rounded-full bg-destructive" />
          Cobrança erro · {(state.cob.erro_msg || 'falha').slice(0, 32)}{(state.cob.erro_msg?.length || 0) > 32 ? '…' : ''}
        </Button>
      )}

      {drawerOpen && (
        <CobrancaDrawer venda={venda} state={state} onClose={() => setDrawerOpen(false)} />
      )}
    </>
  );
}
