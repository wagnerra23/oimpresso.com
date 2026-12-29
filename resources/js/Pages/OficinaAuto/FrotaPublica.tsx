// @memcofre tela=/frota/{token} module=OficinaAuto
// Página pública do gestor da frota: os carros dele, as OS, contestar uma OS e contar um defeito.
// Contrato em FrotaPublica.charter.md + .casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-frota-publica.md
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Box, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import AcaoDialog from './_components/recursos/AcaoDialog';
import type { Acao } from './_components/recursos/campos';
import { dia, reais } from './_components/recursos/tipos';

export interface FrotaDoCliente {
  cliente: string | null;
  carros: Array<{ id: number; placa: string; vencidos: string[] }>;
  ordens: Array<{ os: number; placa: string | null; situacao: string; concluida: string | null; valor: number | null; documento: string | null; contestada: boolean }>;
}

const LINHAS = 20;

export default function FrotaPublica({ frota }: { frota: FrotaDoCliente | null }) {
  const [acao, setAcao] = useState<Acao | null>(null);
  const [placa, setPlaca] = useState<string | null>(null);
  const [todas, setTodas] = useState(false);

  if (frota === null) {
    return (
      <Stack align="center" justify="center" className="min-h-screen bg-muted/30 px-4 py-8 text-center">
        <Head title="Link inválido · Frota" />
        <Box className="w-full max-w-md rounded-lg border border-border bg-card p-6">
          <h1 className="text-lg font-semibold text-foreground">Este link não vale mais</h1>
          <p className="mt-2 text-sm text-muted-foreground">Peça à oficina um link novo para ver a sua frota.</p>
        </Box>
      </Stack>
    );
  }

  const url = typeof window === 'undefined' ? '' : window.location.pathname;
  const quem = { nome: 'quem', rotulo: 'Seu nome', tipo: 'texto', obrigatorio: true, max: 120 } as const;
  const relatar = (c: { id: number; placa: string }): Acao => ({
    titulo: `Contar um defeito do ${c.placa}`, descricao: 'A oficina recebe e responde.', confirmar: 'Enviar', url,
    campos: [quem, { nome: 'texto', rotulo: 'O que está acontecendo', tipo: 'area', obrigatorio: true, max: 500 }],
    corpo: (v) => ({ acao: 'relatar', id: c.id, texto: v.texto, quem: v.quem }),
  });
  const contestar = (o: { os: number }): Acao => ({
    titulo: `Contestar a OS ${o.os}`, descricao: 'Ela fica fora da fatura até a oficina responder.', confirmar: 'Enviar contestação', url,
    campos: [quem, { nome: 'texto', rotulo: 'Por que você não concorda', tipo: 'area', obrigatorio: true, max: 500 }],
    corpo: (v) => ({ acao: 'contestar', id: o.os, texto: v.texto, quem: v.quem }),
  });
  const ordens = frota.ordens.filter((o) => placa === null || o.placa === placa);

  return (
    <main className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={`Frota · ${frota.cliente ?? ''}`} />
      <Stack gap={6} className="mx-auto w-full max-w-3xl">
        <header>
          <p className="text-sm text-muted-foreground">Sua frota na oficina</p>
          <h1 className="mt-1 text-2xl font-semibold tracking-tight text-foreground">{frota.cliente}</h1>
        </header>

        <section aria-labelledby="frota-carros">
          <h2 id="frota-carros" className="mb-2 text-base font-semibold text-foreground">Veículos</h2>
          {frota.carros.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum veículo cadastrado.</p> : (
            <ul className="divide-y divide-border/60 rounded-lg border border-border bg-card">
              {frota.carros.map((c) => (
                <Inline asChild key={c.id} justify="between" gap={3} wrap className="px-4 py-3">
                  <li>
                    <span className="min-w-0 flex-1">
                      <span className="block font-semibold text-foreground">{c.placa}</span>
                      <span className={c.vencidos.length > 0 ? 'block text-sm text-warning-fg' : 'block text-sm text-muted-foreground'}>
                        {c.vencidos.length > 0 ? `Vencido: ${c.vencidos.join(', ')}` : 'Nada vencido'}
                      </span>
                    </span>
                    <Inline gap={2} className="max-sm:w-full">
                      <Button type="button" size="sm" variant={placa === c.placa ? 'default' : 'ghost'} aria-pressed={placa === c.placa} onClick={() => setPlaca(placa === c.placa ? null : c.placa)}>Ver OS</Button>
                      <Button type="button" size="sm" variant="outline" onClick={() => setAcao(relatar(c))}>Contar defeito</Button>
                    </Inline>
                  </li>
                </Inline>
              ))}
            </ul>
          )}
        </section>

        <section aria-labelledby="frota-ordens">
          <h2 id="frota-ordens" className="mb-2 text-base font-semibold text-foreground">Ordens de serviço{placa ? ` do ${placa}` : ''}</h2>
          {ordens.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma ordem de serviço.</p> : (
            <ul className="divide-y divide-border/60 rounded-lg border border-border bg-card">
              {(todas ? ordens : ordens.slice(0, LINHAS)).map((o) => (
                <Inline asChild key={o.os} justify="between" gap={3} wrap className="px-4 py-3">
                  <li>
                    <span className="min-w-0 flex-1">
                      <span className="block text-foreground"><b className="font-semibold">OS #{o.os}</b>{o.placa ? ` · ${o.placa}` : ''}</span>
                      <span className="block text-sm text-muted-foreground">{[o.situacao, o.concluida ? dia(o.concluida) : null, o.documento].filter(Boolean).join(' · ')}</span>
                    </span>
                    {o.valor !== null ? <span className="font-medium tabular-nums text-foreground">{reais(o.valor)}</span> : null}
                    {o.contestada ? <Badge variant="warning">Contestada</Badge>
                      : o.valor !== null ? <Button type="button" size="sm" variant="ghost" onClick={() => setAcao(contestar(o))}>Contestar</Button> : null}
                  </li>
                </Inline>
              ))}
            </ul>
          )}
          {!todas && ordens.length > LINHAS ? <Button type="button" variant="link" size="sm" className="mt-2 px-0" onClick={() => setTodas(true)}>Ver as {ordens.length} ordens</Button> : null}
        </section>
      </Stack>
      <AcaoDialog acao={acao} onFechar={() => setAcao(null)} onFeito={() => router.reload()} />
    </main>
  );
}
