// @memcofre tela=/acompanhar-os/{token} module=OficinaAuto
// Página pública: o cliente vê em que etapa está o carro. Sem valor, telefone nem documento.
// Contrato em AcompanhamentoPublico.charter.md + .casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-acompanhamento-publico.md
import { Head } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Box, Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';

export interface OsDoCliente {
  numero: string;
  placa: string | null;
  oficina: string | null;
  etapa: string;
  etapas: Array<{ nome: string; atual: boolean }>;
  previsao: string | null;
  pronto: boolean;
}

export default function AcompanhamentoPublico({ os }: { os: OsDoCliente | null }) {
  if (os === null) {
    return (
      <Stack align="center" justify="center" className="min-h-screen bg-muted/30 px-4 py-8 text-center">
        <Head title="Link inválido · Acompanhar OS" />
        <Box className="w-full max-w-md rounded-lg border border-border bg-card p-6">
          <h1 className="text-lg font-semibold text-foreground">Este link não vale mais</h1>
          <p className="mt-2 text-sm text-muted-foreground">Peça à oficina um link novo para acompanhar o serviço.</p>
        </Box>
      </Stack>
    );
  }
  const atual = os.etapas.findIndex((e) => e.atual);
  return (
    <main className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={`${os.placa ?? os.numero} · Acompanhar OS`} />
      <Stack gap={4} className="mx-auto w-full max-w-md">
        <header className="text-center">
          <p className="text-sm text-muted-foreground">{os.oficina}</p>
          <h1 className="mt-1 text-2xl font-semibold tracking-tight text-foreground">{os.placa ?? os.numero}</h1>
          <p className="mt-1 text-sm text-muted-foreground">{os.numero}</p>
        </header>
        <Box className={cn('rounded-lg border p-5 text-center', os.pronto ? 'border-success/30 bg-success-soft' : 'border-border bg-card')}>
          <p className="text-xs text-muted-foreground">Situação agora</p>
          <p className={cn('mt-1 text-xl font-semibold', os.pronto ? 'text-success-fg' : 'text-foreground')}>{os.pronto ? 'Pronto para retirar' : os.etapa}</p>
          {os.previsao && !os.pronto ? <p className="mt-1.5 text-sm text-muted-foreground">Previsão: <span className="tabular-nums text-foreground">{os.previsao}</span></p> : null}
        </Box>
        {os.etapas.length > 0 ? (
          <Box className="rounded-lg border border-border bg-card p-5">
            <ol aria-label="Etapas do serviço">
              {os.etapas.map((e, i) => {
                const feita = i < atual || (os.pronto && i <= atual);
                return (
                  <li key={e.nome} aria-current={e.atual ? 'step' : undefined} className={cn('relative border-l pl-6 text-sm', i === os.etapas.length - 1 ? 'border-transparent' : 'border-border pb-5')}>
                    <Inline asChild justify="center" className={cn('absolute -left-[9px] top-0 size-[18px] rounded-full border', feita ? 'border-primary bg-primary text-primary-foreground' : e.atual ? 'border-primary bg-card' : 'border-border bg-card')}>
                      <span aria-hidden>{feita ? <Check className="size-3" /> : null}</span>
                    </Inline>
                    <span className={cn(e.atual ? 'font-semibold text-foreground' : feita ? 'text-foreground' : 'text-muted-foreground')}>{e.nome}</span>
                    <span className="sr-only">{feita ? ', feita' : e.atual ? ', agora' : ', ainda não'}</span>
                  </li>
                );
              })}
            </ol>
          </Box>
        ) : null}
        <p className="text-center text-xs text-muted-foreground">Atualize a página para ver mudanças. O link vale por 60 dias.</p>
      </Stack>
    </main>
  );
}
