// Prazo, mecânico, box e total: em linha na gaveta, em lista ao lado na tela cheia.
import type { ReactNode } from 'react';
import { Grid } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { prazoDoCartao, TOM_TEXTO } from '../board/patio';
import { reais, type DetalheOs, type ModoDoDetalhe } from './tipos';

const Falta = ({ children }: { children: ReactNode }) => <span className="font-normal text-muted-foreground">{children}</span>;

export default function FatosDaOs({ os, modo }: { os: DetalheOs; modo: ModoDoDetalhe }) {
  const prazo = prazoDoCartao({ expected_completion: os.expected_completion, is_overdue: os.is_overdue ?? false });
  const total = Number(os.items_total) || 0;
  const fatos = ([
    ['Prazo', <span key="p" className={cn(prazo.tom === 'neg' && 'font-semibold', prazo.tom !== 'neutro' && TOM_TEXTO[prazo.tom])}>{prazo.txt}</span>],
    ['Mecânico', os.assigned_user?.name || <Falta key="m">Sem mecânico</Falta>],
    ['Box', os.box_label || <Falta key="b">Sem box</Falta>],
    ['Total', total > 0 || (os.items ?? []).length > 0 ? <span key="t" className="text-base font-semibold tabular-nums tracking-tight">{reais(total)}</span> : <Falta key="t">A orçar</Falta>],
  ] as Array<[string, ReactNode]>).filter(([rotulo]) => rotulo !== 'Total' || os.items_total !== null);
  const pagina = modo === 'pagina';

  return (
    <Grid
      asChild
      gap={0}
      className={cn(
        'mt-4 grid-cols-2 gap-x-4 gap-y-2.5 text-[13px] sm:grid-cols-[repeat(4,auto)] sm:justify-between',
        pagina && '@4xl:grid-cols-1 @4xl:gap-y-0 @4xl:divide-y @4xl:divide-border/60',
      )}
    >
      <dl>
        {fatos.map(([rotulo, valor]) => (
          <Grid asChild key={rotulo} gap={0} className={cn('min-w-0 content-start', pagina && '@4xl:min-h-10 @4xl:grid-cols-[auto_1fr] @4xl:content-center @4xl:items-center @4xl:gap-3')}>
            <div>
              <dt className={cn('mb-0.5 text-xs text-muted-foreground', pagina && '@4xl:mb-0 @4xl:text-[13px]')}>{rotulo}</dt>
              <dd className={cn('text-foreground', pagina && '@4xl:text-right')}>{valor}</dd>
            </div>
          </Grid>
        ))}
      </dl>
    </Grid>
  );
}
