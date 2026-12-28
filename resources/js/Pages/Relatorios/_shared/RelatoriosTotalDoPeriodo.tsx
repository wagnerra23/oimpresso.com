// Total do período acima da tabela (onda F-backend, 2026-12-14). O número vem pronto do servidor (a
// mesma consulta da tabela somada em todas as páginas, prop deferida): aqui só se formata. O rodapé
// "Total desta página" continua na tabela, com a soma só da página.
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline } from '@/Components/layout';

type Props = { rotulo?: string; valor: string | null; dica?: string };

export function RelatoriosTotalDoPeriodo({ rotulo = 'Total do período', valor, dica = 'Todas as páginas do filtro' }: Props) {
  return (
    <Inline data-contract="total-periodo" wrap gap={null} align="baseline" className="gap-x-3 gap-y-1 rounded-lg border bg-card px-4 py-2.5">
      <span className="text-[10.5px] font-semibold uppercase leading-none tracking-[.04em] text-[var(--text-mute)]">{rotulo}</span>
      {valor === null
        ? <Skeleton className="h-5 w-28" aria-label="Calculando o total do período" />
        : <span className="font-mono text-base font-semibold tabular-nums whitespace-nowrap">{valor}</span>}
      <span className="text-xs text-muted-foreground">{dica}</span>
    </Inline>
  );
}
