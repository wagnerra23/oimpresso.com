// Desfazer nos primeiros minutos (onda B do gerente de gabinete).
//
// Toda aprovação de mensagem ao cliente espera alguns minutos antes de sair. Enquanto isso, o
// dono vê aqui o que aprovou, com o tempo que falta, e pode desfazer: o cartão volta para ele
// decidir e nada sai. Aprovação em lote aparece como um grupo só e se desfaz inteira. Passado o
// tempo, o grupo some daqui e a ação segue na rodada de sempre. O servidor confere a janela de
// novo: desfazer fora do tempo é recusado com o motivo.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Box, Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { falta, relogio, useAgora } from './desfazer';
import type { JanelaDeDesfazer as Janela } from './tipos';

export default function JanelaDeDesfazer({ janelas }: { janelas: Janela[] }) {
  const agora = useAgora(janelas.length > 0);
  const [desfazendo, setDesfazendo] = useState<string | null>(null);
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.desfazer ?? null;

  const abertas = janelas.filter((j) => falta(j.ate, agora) > 0);

  if (abertas.length === 0 && !erro) return null;

  const desfazer = (j: Janela) => {
    const chave = j.lote ?? String(j.tarefas[0]?.id ?? '');
    const url = j.lote ? `/forja/motor/lote/${j.lote}/desfazer` : `/forja/motor/${j.tarefas[0]?.id}/desfazer`;
    setDesfazendo(chave);
    router.post(url, {}, { preserveScroll: true, onFinish: () => setDesfazendo(null) });
  };

  return (
    <Card data-contract="desfazer" className="mt-4">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Dá para desfazer</CardTitle>
      </CardHeader>
      <CardContent>
        <Stack gap={3}>
          <Text size="sm" tone="muted">
            O que você aprovou espera alguns minutos antes de sair. Mudou de ideia? Desfaça aqui: o cartão volta para você
            e nada vai para o cliente.
          </Text>
          {abertas.map((j) => {
            const chave = j.lote ?? String(j.tarefas[0]?.id ?? '');
            const segundos = falta(j.ate, agora);
            const lote = j.lote !== null && j.tarefas.length > 0;
            return (
              <Box key={chave} data-testid={`motor-desfazer-${chave}`} p={3} rounded="md" border>
                <Stack gap={2}>
                  <Inline justify="between" wrap gap={2}>
                    <Text size="sm" weight="medium">
                      {lote
                        ? `Lote de ${j.tarefas.length} ${j.tarefas.length === 1 ? 'aprovação' : 'aprovações'}`
                        : j.tarefas[0]?.titulo}
                    </Text>
                    <Inline gap={2}>
                      <Text size="sm" tone="muted" aria-live="polite">
                        Sai em {relogio(segundos)}
                      </Text>
                      <Button size="sm" variant="outline" disabled={desfazendo === chave} onClick={() => desfazer(j)}>
                        {lote ? 'Desfazer o lote' : 'Desfazer'}
                      </Button>
                    </Inline>
                  </Inline>
                  {lote && (
                    <ul className="list-disc pl-5 text-xs text-muted-foreground">
                      {j.tarefas.map((t) => (
                        <li key={t.id}>{t.titulo}</li>
                      ))}
                    </ul>
                  )}
                </Stack>
              </Box>
            );
          })}
          {erro && (
            <Text size="xs" tone="destructive" role="alert">
              {erro}
            </Text>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

/** Botão "Desfazer" dentro do cartão decidido, com o tempo que falta. Some quando o tempo acaba. */
export function DesfazerNoCartao({ tarefa, ate }: { tarefa: number; ate: string | null | undefined }) {
  const agora = useAgora(!!ate);
  const [desfazendo, setDesfazendo] = useState(false);
  const segundos = ate ? falta(ate, agora) : 0;
  if (segundos <= 0) return null;

  return (
    <Inline gap={2} data-testid={`motor-desfazer-cartao-${tarefa}`}>
      <Button
        size="sm"
        variant="outline"
        disabled={desfazendo}
        onClick={() => {
          setDesfazendo(true);
          router.post(`/forja/motor/${tarefa}/desfazer`, {}, { preserveScroll: true, onFinish: () => setDesfazendo(false) });
        }}
      >
        Desfazer
      </Button>
      <Text as="span" size="xs" tone="muted" aria-live="polite">
        Sai em {relogio(segundos)}
      </Text>
    </Inline>
  );
}
