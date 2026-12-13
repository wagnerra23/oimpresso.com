// Desfazer no celular (onda B do gerente de gabinete).
//
// Logo depois de aprovar no celular, o dono vê aqui o que aprovou: "Aprovada: dá para desfazer
// até 14:35" e um botão grande de Desfazer com o tempo que falta. Aprovação em lote é um cartão
// só, com "Desfazer o lote". A contagem roda no aparelho, sem pedir nada ao servidor. Quando o
// tempo acaba, o botão some e a linha diz que a ação segue na próxima rodada. Desfazer devolve o
// cartão para decidir nesta mesma tela; o servidor confere a janela de novo e, fora dela, a
// recusa aparece aqui com o motivo.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Box, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { falta, horaDe, relogio, useAgora } from './desfazer';
import type { JanelaDeDesfazer as Janela } from './tipos';

function chaveDe(j: Janela): string {
  return j.lote ?? String(j.tarefas[0]?.id ?? '');
}

export default function DesfazerNoCelular({ janelas }: { janelas: Janela[] }) {
  const agora = useAgora(janelas.length > 0);
  const [desfazendo, setDesfazendo] = useState<string | null>(null);
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.desfazer ?? null;

  if (janelas.length === 0 && !erro) return null;

  const desfazer = (j: Janela) => {
    const url = j.lote
      ? `/forja/motor/celular/lote/${j.lote}/desfazer`
      : `/forja/motor/celular/${j.tarefas[0]?.id}/desfazer`;
    setDesfazendo(chaveDe(j));
    router.post(url, {}, { preserveScroll: true, onFinish: () => setDesfazendo(null) });
  };

  return (
    <Stack gap={3} data-contract="desfazer-celular" aria-label="O que você acabou de aprovar">
      {janelas.map((j) => {
        const chave = chaveDe(j);
        const segundos = falta(j.ate, agora);
        const lote = j.lote !== null;
        return (
          <Box key={chave} data-testid={`motor-celular-desfazer-${chave}`} p={4} rounded="lg" border bg="card">
            <Stack gap={3}>
              <Stack gap={1}>
                <Text as="h2" weight="semibold" leading="snug">
                  {lote
                    ? `Lote de ${j.tarefas.length} ${j.tarefas.length === 1 ? 'aprovação' : 'aprovações'}`
                    : j.tarefas[0]?.titulo}
                </Text>
                {lote && (
                  <ul className="list-disc pl-5 text-sm text-muted-foreground">
                    {j.tarefas.map((t) => (
                      <li key={t.id}>{t.titulo}</li>
                    ))}
                  </ul>
                )}
                <Text size="sm" tone="muted">
                  {segundos > 0
                    ? `${lote ? 'Aprovadas' : 'Aprovada'}: dá para desfazer até ${horaDe(j.ate)}.`
                    : 'O tempo para desfazer acabou. A ação segue na próxima rodada.'}
                </Text>
              </Stack>
              {segundos > 0 && (
                <Button
                  variant="outline"
                  className="h-14 w-full text-base"
                  disabled={desfazendo === chave}
                  onClick={() => desfazer(j)}
                >
                  {lote ? 'Desfazer o lote' : 'Desfazer'}
                  <Text as="span" size="sm" tone="muted" numeric="tabular">
                    falta {relogio(segundos)}
                  </Text>
                </Button>
              )}
            </Stack>
          </Box>
        );
      })}
      {erro && (
        <Text size="sm" tone="destructive" role="alert">
          {erro}
        </Text>
      )}
    </Stack>
  );
}
