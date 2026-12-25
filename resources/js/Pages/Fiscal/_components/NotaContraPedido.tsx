// A nota do fornecedor contra o pedido de compra aberto (NotaContraPedido). Só lê: receber e manifestar seguem à parte.
import { useState } from 'react';
import { toast } from 'sonner';

import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

import { brl } from '../_lib/fiscal-helpers';

interface Lado { quantidade: number; preco: number }
interface Resultado {
  pedidos: string[];
  itens: { nome: string; situacao: keyof typeof SITUACAO; nota: Lado | null; pedido: Lado | null }[];
  a_mais: number;
}

const SITUACAO = {
  ok: 'igual ao pedido',
  parcial: 'veio parte',
  quantidade_maior: 'veio mais do que o pedido',
  preco_maior: 'preço maior que o combinado',
  nao_pedido: 'não foi pedido',
  nao_veio: 'não veio nesta nota',
  sem_ligacao: 'não está ligado a um produto seu',
} as const;

const lado = (l: Lado | null) => (l ? `${l.quantidade.toLocaleString('pt-BR', { maximumFractionDigits: 4 })} × ${brl(l.preco)}` : 'nada');

export default function NotaContraPedido({ id, emitente }: { id: number; emitente: string }) {
  const [lendo, setLendo] = useState(false);
  const [r, setR] = useState<Resultado | null>(null);

  const conferir = async () => {
    setLendo(true);
    try {
      const resp = await fetch(`/fiscal/dfe/${id}/pedido`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const corpo = await resp.json().catch(() => ({}));
      if (resp.ok) setR(corpo);
      else toast.error(corpo.message ?? 'Não foi possível conferir a nota com o pedido.');
    } finally {
      setLendo(false);
    }
  };

  return (
    <>
      <Button type="button" variant="outline" size="xs" className="shrink-0" disabled={lendo} aria-label={`Conferir com o pedido: ${emitente || 'emitente não identificado'}`} onClick={() => void conferir()}>
        {lendo ? 'conferindo…' : 'pedido'}
      </Button>
      <Dialog open={r !== null} onOpenChange={(v) => { if (!v) setR(null); }}>
        <DialogContent aria-describedby={undefined}>
          <DialogHeader><DialogTitle>Nota de {emitente} contra o pedido {r?.pedidos.join(', ')}</DialogTitle></DialogHeader>
          {r && (
            <Stack gap={3}>
              <p>{r.a_mais > 0 ? <>A nota cobra <b>{brl(r.a_mais)}</b> a mais do que foi pedido.</> : 'A nota não cobra nada além do pedido.'}</p>
              <Stack asChild gap={2} className="max-h-80 overflow-y-auto"><ul>
                {r.itens.map((i, k) => (
                  <li key={k} className="text-sm">
                    <b>{i.nome}</b>: {SITUACAO[i.situacao]}
                    <div className="text-muted-foreground">nota {lado(i.nota)}, pedido {lado(i.pedido)}</div>
                  </li>
                ))}
              </ul></Stack>
            </Stack>
          )}
        </DialogContent>
      </Dialog>
    </>
  );
}
