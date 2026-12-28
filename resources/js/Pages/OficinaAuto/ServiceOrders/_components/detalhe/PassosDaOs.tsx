// Passos da OS no topo do detalhe (.ofd-passos do protótipo): um filete por etapa.
import { Grid } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { PASSO_CURTO, type EtapaDaOs } from './tipos';

const FILETE = { feita: 'bg-primary/45', atual: 'bg-primary', pendente: 'bg-border' };

export default function PassosDaOs({ etapas }: { etapas: EtapaDaOs[] }) {
  if (etapas.length === 0) return null;
  return (
    <Grid asChild gap={1} className="mt-3.5 grid-flow-col auto-cols-fr grid-cols-none">
      <ol aria-label="Etapas da OS">
        {etapas.map((e) => {
          const atual = e.situacao === 'atual';
          return (
            <li key={e.key} aria-current={atual ? 'step' : undefined} title={e.name} className="min-w-0">
              <span aria-hidden className={cn('mb-1.5 block h-[3px] rounded-sm', FILETE[e.situacao])} />
              <span
                className={cn(
                  'block whitespace-nowrap text-xs',
                  atual ? 'font-semibold text-foreground' : 'text-muted-foreground max-md:sr-only',
                )}
              >
                {PASSO_CURTO[e.key] ?? e.name}
                {e.situacao === 'feita' ? <span className="sr-only">, feita</span> : null}
              </span>
            </li>
          );
        })}
      </ol>
    </Grid>
  );
}
