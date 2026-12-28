// O ICMS devido ao próprio estado na compra de fornecedor de outro (DifalDaCompra). Só mostra a conta: a finalidade e a guia são da pessoa.
import { useState } from 'react';
import { toast } from 'sonner';

import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

import { brl } from '../_lib/fiscal-helpers';

interface Resultado {
  uf_origem: string; uf_destino: string; interna: number; base: 'dupla' | 'unica'; simples: boolean; uso: number; revenda: number;
  itens: { nome: string; valor: number; inter: number; uso: number; revenda: number; motivo: string | null }[];
}

const pct = (v: number) => `${v.toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%`;

export default function DifalDaCompra({ id, emitente }: { id: number; emitente: string }) {
  const [lendo, setLendo] = useState(false);
  const [r, setR] = useState<Resultado | null>(null);

  const calcular = async () => {
    setLendo(true);
    try {
      const resp = await fetch(`/fiscal/dfe/${id}/difal`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const corpo = await resp.json().catch(() => ({}));
      if (resp.ok) setR(corpo);
      else toast.error(corpo.message ?? 'Não foi possível calcular a diferença de ICMS.');
    } finally {
      setLendo(false);
    }
  };

  return (
    <>
      <Button type="button" variant="outline" size="xs" className="shrink-0" disabled={lendo} aria-label={`Diferença de ICMS da compra: ${emitente || 'emitente não identificado'}`} onClick={() => void calcular()}>
        {lendo ? 'calculando…' : 'DIFAL'}
      </Button>
      <Dialog open={r !== null} onOpenChange={(v) => { if (!v) setR(null); }}>
        <DialogContent aria-describedby={undefined}>
          <DialogHeader><DialogTitle>ICMS da compra de {r?.uf_origem} para {r?.uf_destino}</DialogTitle></DialogHeader>
          {r && (
            <Stack gap={3}>
              <p className="text-sm text-muted-foreground">Estimativa: nada foi lançado em contas a pagar, e nenhuma guia foi gerada.</p>
              <p>Se for para uso próprio ou imobilizado, a diferença estimada é <b>{brl(r.uso)}</b>.</p>
              <p>{r.simples ? <>Se for para revender, é <b>{brl(r.revenda)}</b>, nos estados que cobram a antecipação do Simples.</> : 'Se for para revender, nada a pagar agora: o ICMS se acerta na venda.'}</p>
              <Stack asChild gap={2} className="max-h-72 overflow-y-auto"><ul>
                {r.itens.map((i, k) => (
                  <li key={k} className="text-sm">
                    <b>{i.nome}</b> {brl(i.valor)}
                    <div className="text-muted-foreground">{i.motivo ?? `${pct(i.inter)} na origem, ${pct(r.interna)} aqui: ${brl(i.uso)} no uso próprio${r.simples ? `, ${brl(i.revenda)} na revenda` : ''}`}</div>
                  </li>
                ))}
              </ul></Stack>
              <p className="text-sm text-muted-foreground">
                {r.base === 'dupla' ? 'Conta com o imposto por dentro, como manda a lei federal.' : 'Conta pela diferença simples de alíquota, como está na Configuração.'} O contador confirma a finalidade, a base e a data da guia.
              </p>
            </Stack>
          )}
        </DialogContent>
      </Dialog>
    </>
  );
}
