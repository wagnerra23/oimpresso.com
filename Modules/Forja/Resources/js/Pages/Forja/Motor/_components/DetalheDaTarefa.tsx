// Detalhe de uma tarefa do gerente (página /forja/motor/tarefas): painel do lado no computador,
// tela cheia no celular. Mostra o resumo, os passos com marca (✓ feito, ✱ em andamento,
// ○ por fazer), o que espera o dono e o histórico do que mudou.
//
// Nada se aprova aqui: cartão a decidir leva ao cartão em /forja/motor (onde o dono vê a mensagem
// exata). Os botões são os de sempre do gerente: "Já fiz", "Parar" e "Retomar".

import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Box, Inline, Stack } from '@/Components/layout';
import { fmtDataHoraBr, fmtRelative } from '@/Lib/datetime-br';
import ResultadoDoTrabalhoLongo from './ResultadoDoTrabalhoLongo';
import { ESTADOS_DO_TRABALHO, type PassoNaPagina, type TarefaNaPagina } from './tipos';

function Passo({ p }: { p: PassoNaPagina }) {
  return (
    <li data-testid="tarefa-passo" data-marca={p.marca}>
      <Inline gap={2} align="start">
        <span aria-hidden="true" className={`w-4 shrink-0 text-center ${p.atual ? 'font-semibold text-primary' : 'text-muted-foreground'}`}>
          {p.marca}
        </span>
        <Stack gap={0}>
          <span className={p.estado === 'feito' ? 'text-muted-foreground' : p.atual ? 'font-medium' : ''}>
            {p.texto}
            {p.quem === 'dono' ? ' (você)' : ''}
          </span>
          {p.estado === 'feito' && p.resultado && (
            <span className="text-xs text-muted-foreground">
              {p.resultado}
              {p.feito_em ? ` · ${fmtDataHoraBr(p.feito_em)}` : ''}
            </span>
          )}
          {p.estado === 'parado' && p.motivo && <span className="text-xs text-destructive">Parado: {p.motivo}</span>}
          {p.estado === 'a_fazer' && p.detalhe && <span className="text-xs text-muted-foreground">{p.detalhe}</span>}
        </Stack>
      </Inline>
    </li>
  );
}

export default function DetalheDaTarefa({
  tarefa,
  erro,
  onFechar,
}: {
  tarefa: TarefaNaPagina | null;
  erro: string | null;
  onFechar: () => void;
}) {
  const [enviando, setEnviando] = useState(false);
  const estado = tarefa ? ESTADOS_DO_TRABALHO.find((e) => e.chave === tarefa.estado) : undefined;
  const post = (acao: 'feito' | 'parar' | 'retomar') => {
    if (!tarefa) return;
    setEnviando(true);
    router.post(
      `/forja/motor/gerente/trabalhos/${tarefa.id}/${acao}`,
      {},
      { preserveScroll: true, preserveState: true, onFinish: () => setEnviando(false) },
    );
  };
  const espera = tarefa?.espera_o_dono ?? null;

  return (
    <Sheet open={tarefa !== null} onOpenChange={(aberto) => !aberto && onFechar()}>
      <SheetContent data-contract="detalhe-da-tarefa" className="w-full overflow-y-auto sm:max-w-lg">
        {tarefa && (
          <>
            <SheetHeader>
              <SheetTitle className="pr-8">{tarefa.titulo}</SheetTitle>
              <SheetDescription data-contract="detalhe-resumo">{tarefa.resumo}</SheetDescription>
              <Inline gap={2} wrap>
                <Badge variant={estado?.variante ?? 'neutral'}>{tarefa.rotulo_estado}</Badge>
                {tarefa.projeto && <span className="text-xs text-muted-foreground">{tarefa.projeto.rotulo}</span>}
                {tarefa.mudou_em && (
                  <span className="text-xs text-muted-foreground">Mudou {fmtRelative(tarefa.mudou_em)}</span>
                )}
              </Inline>
            </SheetHeader>

            <Stack gap={6} className="px-4 pb-6 text-sm">
              {erro && (
                <p role="alert" className="text-sm text-destructive">
                  {erro}
                </p>
              )}

              {espera && (
                <Box data-contract="detalhe-espera-voce" p={3} rounded="md" border bg="muted">
                  <Stack gap={2}>
                    <span className="text-xs font-semibold uppercase text-muted-foreground">Espera você</span>
                    <p className="font-medium">{espera.pergunta}</p>
                    <Inline gap={2} wrap>
                      {espera.cartoes.length > 0 && (
                        <Button asChild size="sm">
                          <Link href={`/forja/motor?cartao=${espera.cartoes[0]}`}>
                            {espera.cartoes.length === 1 ? 'Decidir no cartão' : `Decidir os ${espera.cartoes.length} cartões`}
                          </Link>
                        </Button>
                      )}
                      {espera.pode_marcar_feito && (
                        <Button size="sm" disabled={enviando} onClick={() => post('feito')}>
                          Já fiz
                        </Button>
                      )}
                    </Inline>
                    {espera.cartoes.length > 0 && (
                      <p className="text-xs text-muted-foreground">
                        Você aprova nos cartões, vendo a mensagem exata. O passo anda sozinho depois.
                      </p>
                    )}
                  </Stack>
                </Box>
              )}

              <ResultadoDoTrabalhoLongo tarefa={tarefa} />

              <section data-contract="detalhe-passos">
                <Stack gap={2}>
                  <h3 className="text-xs font-semibold uppercase text-muted-foreground">
                    Passos ({tarefa.passos_feitos} de {tarefa.passos.length} feitos)
                  </h3>
                  <Stack asChild gap={3}>
                    <ol>
                      {tarefa.passos.map((p, i) => (
                        <Passo key={i} p={p} />
                      ))}
                    </ol>
                  </Stack>
                </Stack>
              </section>

              {(tarefa.pode_parar || tarefa.pode_retomar) && (
                <Inline gap={2} wrap>
                  {tarefa.pode_retomar && (
                    <Button size="sm" variant="outline" disabled={enviando} onClick={() => post('retomar')}>
                      Retomar
                    </Button>
                  )}
                  {tarefa.pode_parar && (
                    <Button size="sm" variant="ghost" disabled={enviando} onClick={() => post('parar')}>
                      Parar esta tarefa
                    </Button>
                  )}
                </Inline>
              )}

              <section data-contract="detalhe-historico">
                <Stack gap={2}>
                  <h3 className="text-xs font-semibold uppercase text-muted-foreground">O que mudou</h3>
                  {tarefa.historico.length === 0 ? (
                    <p className="text-xs text-muted-foreground">Nada registrado ainda.</p>
                  ) : (
                    <Stack asChild gap={2}>
                      <ul>
                        {tarefa.historico.map((h, i) => (
                          <li key={i}>
                            <Stack gap={0}>
                              <span className="text-xs text-muted-foreground">{fmtDataHoraBr(h.quando)}</span>
                              <span>{h.texto}</span>
                            </Stack>
                          </li>
                        ))}
                      </ul>
                    </Stack>
                  )}
                </Stack>
              </section>
            </Stack>
          </>
        )}
      </SheetContent>
    </Sheet>
  );
}
