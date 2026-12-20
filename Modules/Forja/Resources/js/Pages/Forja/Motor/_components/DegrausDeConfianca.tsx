// "Quanto o motor faz sozinho" (onda B do gerente de gabinete): o degrau de confiança de cada
// tipo de tarefa, sempre escolhido pelo dono.
//
// - "Eu aprovo cada um": cada cartão espera a aprovação dele (como sempre).
// - "Aprovo em lote": os cartões do tipo aparecem juntos aqui, inteiros, com um botão só. Cada um
//   é conferido no servidor como no cartão (o hash do que o dono viu).
// - "Faz e me avisa": o motor aprova sozinho o que cabe nas travas e conta depois (Decididas e
//   resumo da manhã). Mensagem ao cliente continua presa ao interruptor da empresa e aos limites
//   de "Mandar sem me perguntar".
//
// O motor nunca sobe o degrau sozinho: no máximo SUGERE ("Você aprovou as últimas 10 sem mudar
// nada"), e o dono aceita ou toca em "Agora não".

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Box, Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { brl, type Cartao, type ChaveDoDegrau, type DegrauDoTipo } from './tipos';

const ROTULO: Record<ChaveDoDegrau, string> = {
  cada_um: 'Eu aprovo cada um',
  lote: 'Aprovo em lote',
  avisa: 'Faz e me avisa',
};

/** Cartão que entra no lote: sem mensagem (ação interna) ou com a mensagem pronta e o hash. */
function entraNoLote(c: Cartao): boolean {
  return c.mensagem === null || (c.mensagem.status === 'pronto' && !!c.mensagem.hash);
}

export function LoteDoTipo({ tipo, cartoes }: { tipo: DegrauDoTipo; cartoes: Cartao[] }) {
  const [aprovando, setAprovando] = useState(false);
  if (cartoes.length === 0) return null;
  const aprovar = () => {
    setAprovando(true);
    router.post(
      '/forja/motor/lote',
      { itens: cartoes.map((c) => ({ tarefa: c.id, preparado_hash: c.mensagem?.hash ?? null, mensagem: null })) },
      { preserveScroll: true, onFinish: () => setAprovando(false) },
    );
  };

  return (
    <Box data-testid={`motor-lote-${tipo.acao}`} p={3} rounded="md" border>
      <Stack gap={2}>
        <Inline justify="between" wrap gap={2}>
          <Text size="sm" weight="medium">
            {tipo.rotulo}: {cartoes.length === 1 ? '1 cartão' : `${cartoes.length} cartões`} para aprovar juntos
          </Text>
          <Button size="sm" disabled={aprovando} onClick={aprovar}>
            {cartoes.length === 1 ? 'Aprovar a 1' : `Aprovar as ${cartoes.length}`}
          </Button>
        </Inline>
        <ul className="divide-y divide-border text-xs">
          {cartoes.map((c) => (
            <li key={c.id} className="py-1">
              <Text as="span" size="xs">
                {c.titulo} · {brl(c.rs_em_jogo)} em jogo
              </Text>
              {c.mensagem?.texto && (
                <details className="text-muted-foreground">
                  <summary className="cursor-pointer">Mensagem para {c.mensagem.destinatario?.nome}</summary>
                  <p className="mt-1 whitespace-pre-line">{c.mensagem.texto}</p>
                </details>
              )}
            </li>
          ))}
        </ul>
        <Text size="xs" tone="muted">
          Cada mensagem sai exatamente como está acima. Para mudar um texto, abra o cartão.
        </Text>
      </Stack>
    </Box>
  );
}

export default function DegrausDeConfianca({ degraus, propostas }: { degraus: DegrauDoTipo[]; propostas: Cartao[] }) {
  const [salvando, setSalvando] = useState<string | null>(null);
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
  if (degraus.length === 0) return null;

  const mudar = (acao: string, degrau: ChaveDoDegrau) => {
    setSalvando(acao);
    router.post('/forja/motor/degraus', { acao, degrau }, { preserveScroll: true, onFinish: () => setSalvando(null) });
  };
  const agoraNao = (acao: string) => {
    setSalvando(acao);
    router.post('/forja/motor/degraus/sugestao', { acao }, { preserveScroll: true, onFinish: () => setSalvando(null) });
  };

  return (
    <Card data-contract="degraus" className="mt-4">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Quanto o motor faz sozinho</CardTitle>
      </CardHeader>
      <CardContent>
        <Stack gap={3}>
          <Text size="sm" tone="muted">
            Você escolhe, tipo por tipo. O motor nunca passa para o degrau seguinte sem você.
          </Text>
          {degraus.map((d) => {
            const lote = d.degrau === 'lote' ? propostas.filter((c) => c.acao === d.acao && entraNoLote(c)) : [];
            return (
              <Box key={d.acao} data-testid={`motor-degrau-${d.acao}`} p={3} rounded="md" border>
                <Stack gap={2}>
                  <Inline justify="between" wrap gap={2}>
                    <Text size="sm" weight="medium">
                      {d.rotulo}
                    </Text>
                    <Badge variant={d.degrau === 'avisa' ? 'success' : d.degrau === 'lote' ? 'info' : 'neutral'}>
                      {d.rotulo_degrau}
                    </Badge>
                  </Inline>
                  <Inline wrap gap={2} role="group" aria-label={`Degrau de ${d.rotulo}`}>
                    {d.permitidos.map((p) => (
                      <Button
                        key={p}
                        size="sm"
                        variant={d.degrau === p ? 'default' : 'outline'}
                        aria-pressed={d.degrau === p}
                        disabled={salvando === d.acao || d.degrau === p}
                        onClick={() => mudar(d.acao, p)}
                      >
                        {ROTULO[p]}
                      </Button>
                    ))}
                  </Inline>
                  {d.precisa_limites && d.permitidos.includes('avisa') && (
                    <Text size="xs" tone="muted">
                      {d.limite_valor != null && d.min_titulos_pagos != null
                        ? `"Faz e me avisa" manda sozinho só com o envio da empresa ligado, título até ${brl(d.limite_valor)} e cliente com ${d.min_titulos_pagos} ou mais títulos pagos.`
                        : 'Para o motor mandar sozinho, diga antes os limites em "Mandar sem me perguntar", acima.'}
                    </Text>
                  )}
                  {d.sugestao && (
                    <Box data-testid={`motor-degrau-sugestao-${d.acao}`} p={2} rounded="md" bg="muted">
                      <Stack gap={2}>
                        <Text size="sm">{d.sugestao.texto}</Text>
                        <Inline gap={2} wrap>
                          <Button size="sm" disabled={salvando === d.acao} onClick={() => mudar(d.acao, d.sugestao!.para)}>
                            Passar para "{d.sugestao.rotulo}"
                          </Button>
                          <Button size="sm" variant="ghost" disabled={salvando === d.acao} onClick={() => agoraNao(d.acao)}>
                            Agora não
                          </Button>
                        </Inline>
                      </Stack>
                    </Box>
                  )}
                  {erros.degrau && erros.acao === d.acao && (
                    <Text size="xs" tone="destructive" role="alert">
                      {erros.degrau}
                    </Text>
                  )}
                  <LoteDoTipo tipo={d} cartoes={lote} />
                </Stack>
              </Box>
            );
          })}
          {erros.degrau && !erros.acao && (
            <Text size="xs" tone="destructive" role="alert">
              {erros.degrau}
            </Text>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
