// Cartão do gerente da Forja dentro da gaveta da venda (US-SELL-083 · UC-MOTOR-280..283).
// Mostra o que o gerente tem a dizer sobre esta venda (orçamento parado) e sobre as OS dela
// (atraso); aprovar continua no motor, onde o dono vê a mensagem exata, por isso aqui só há o
// link "Ver no gerente". Busca GET /sells/{id}/cartoes-do-gerente. Lista vazia (sem cartão, quem
// não é o dono, motor não instalado) ou erro: não mostra nada.
import { useEffect, useState } from 'react';
import { Sparkles } from 'lucide-react';

import { Inline, Stack } from '@/Components/layout';
import { Card, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';

export interface CartaoDoGerenteProps {
  transactionId: number;
  enabled?: boolean;
}

interface Cartao {
  id: number;
  origem: 'venda' | 'op';
  ref_id: number;
  titulo: string;
  motivo: string | null;
  proposta: string;
  estado: 'proposta' | 'aprovada';
  estado_rotulo: string;
  url: string;
}

async function buscarCartoes(id: number, sinal: AbortSignal): Promise<Cartao[]> {
  const res = await fetch(`/sells/${id}/cartoes-do-gerente`, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    signal: sinal,
  });
  // 403/404 ou sessão vencida: o cartão é um extra da gaveta, então some em silêncio.
  if (!res.ok) return [];
  const data = (await res.json().catch(() => null)) as { cartoes?: Cartao[] } | null;
  return Array.isArray(data?.cartoes) ? data.cartoes : [];
}

export function CartaoDoGerente({ transactionId, enabled = true }: CartaoDoGerenteProps) {
  const [cartoes, setCartoes] = useState<Cartao[]>([]);

  useEffect(() => {
    setCartoes([]); // outra venda: o cartão anterior some na hora
    if (!transactionId || !enabled) return;
    const ctrl = new AbortController();
    buscarCartoes(transactionId, ctrl.signal)
      .then(setCartoes)
      .catch(() => setCartoes([]));
    return () => ctrl.abort();
  }, [transactionId, enabled]);

  if (cartoes.length === 0) return null;

  return (
    <Card data-contract="cartao-do-gerente" className="border-primary/30 bg-primary/5">
      <CardContent className="space-y-3 p-4">
        {cartoes.map((c) => (
          <Stack key={c.id} gap={2} className="sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0 space-y-1">
              <Inline asChild wrap className="text-xs font-medium uppercase tracking-wide text-primary">
                <p>
                  <Sparkles className="h-3.5 w-3.5" aria-hidden="true" />
                  O gerente propõe
                  {c.origem === 'op' && (
                    <Badge variant="neutral" className="normal-case tracking-normal">
                      OP {c.ref_id}
                    </Badge>
                  )}
                  <Badge variant={c.estado === 'proposta' ? 'outline' : 'secondary'} className="normal-case tracking-normal">
                    {c.estado_rotulo}
                  </Badge>
                </p>
              </Inline>
              <p className="text-sm font-medium text-foreground">{c.proposta}</p>
              <p className="truncate text-xs text-muted-foreground" title={c.titulo}>
                {c.motivo ? `${c.motivo} · ` : ''}
                {c.titulo}
              </p>
            </div>
            <Button type="button" variant="outline" size="sm" asChild className="shrink-0">
              <a href={c.url}>Ver no gerente</a>
            </Button>
          </Stack>
        ))}
      </CardContent>
    </Card>
  );
}
