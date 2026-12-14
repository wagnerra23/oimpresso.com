// Valor de título mudado pelo financeiro espera o dono (decisão [W] 2026-12-14).
//
// Quando alguém do financeiro muda o valor de um título (na Unificada), o valor novo não vale na
// hora: ele fica aqui até o dono confirmar no celular. Até lá o motor cobra o valor antigo.
// Confirmar aplica o valor novo; recusar mantém o antigo. O servidor confere de novo: se o título
// mudou, foi quitado ou cancelado desde o pedido, a confirmação é recusada com o motivo.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Box, Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

export type ValorParaConfirmar = {
  id: number;
  titulo_id: number;
  numero: string | null;
  cliente: string;
  tipo: string;
  valor_anterior: number;
  valor_novo: number;
  solicitado_por: string;
  solicitado_em: string | null;
};

const moeda = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export default function ValoresParaConfirmar({ pendentes }: { pendentes: ValorParaConfirmar[] }) {
  const [decidindo, setDecidindo] = useState<number | null>(null);
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.valor_pendente ?? null;

  if (pendentes.length === 0 && !erro) return null;

  const decidir = (p: ValorParaConfirmar, acao: 'confirmar' | 'recusar') => {
    setDecidindo(p.id);
    router.post(`/forja/motor/valor-pendente/${p.id}/${acao}`, {}, { preserveScroll: true, onFinish: () => setDecidindo(null) });
  };

  return (
    <Card data-contract="valores-para-confirmar" className="mt-4">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Valores para você confirmar</CardTitle>
      </CardHeader>
      <CardContent>
        <Stack gap={3}>
          <Text size="sm" tone="muted">
            O financeiro mudou o valor destes títulos. Até você confirmar, vale o valor atual e é ele que o sistema cobra.
          </Text>
          {erro && (
            <Text size="sm" tone="destructive" role="alert">
              {erro}
            </Text>
          )}
          {pendentes.map((p) => (
            <Box key={p.id} data-testid={`motor-valor-pendente-${p.id}`} p={3} rounded="md" border>
              <Stack gap={2}>
                <Inline justify="between" wrap gap={2}>
                  <Text size="sm" weight="medium">
                    {p.numero ? `Título ${p.numero}` : `Título #${p.titulo_id}`} · {p.cliente}
                  </Text>
                  <Text size="sm" tone="muted">
                    pedido por {p.solicitado_por}
                  </Text>
                </Inline>
                <Text size="sm">
                  De <span className="tabular-nums">{moeda(p.valor_anterior)}</span> para{' '}
                  <span className="font-semibold tabular-nums">{moeda(p.valor_novo)}</span>
                </Text>
                <Inline gap={2}>
                  <Button size="sm" disabled={decidindo === p.id} onClick={() => decidir(p, 'confirmar')}>
                    Confirmar valor novo
                  </Button>
                  <Button size="sm" variant="outline" disabled={decidindo === p.id} onClick={() => decidir(p, 'recusar')}>
                    Manter o atual
                  </Button>
                </Inline>
              </Stack>
            </Box>
          ))}
        </Stack>
      </CardContent>
    </Card>
  );
}
