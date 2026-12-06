// Timeline de atividades (spatie activity_log) do Repair — usada pelo detalhe da venda de reparo
// (Repair/Show) e pela folha de OS (JobSheet/Show). As duas recebiam a prop `activities` já
// deferida do controller e desenhavam sempre o vazio.
import EmptyState from '@/Components/shared/EmptyState';
import { Inline } from '@/Components/layout';

export interface AtividadeRepair {
  id: number;
  description: string;
  causer: string | null;
  created_at: string | null;
}

export function TimelineAtividades({
  atividades,
  vazio,
  testId,
}: {
  atividades?: AtividadeRepair[];
  vazio: string;
  testId?: string;
}) {
  if (!atividades || atividades.length === 0) {
    return <EmptyState icon="clock" title="Sem atividades" description={vazio} />;
  }
  return (
    <ol className="space-y-2 text-sm" data-testid={testId}>
      {atividades.map((a) => (
        <Inline asChild key={a.id} gap={3} align="start" className="border-b pb-2 last:border-0">
        <li>
          <time className="w-32 shrink-0 text-xs text-muted-foreground tabular-nums" dateTime={a.created_at ?? undefined}>
            {a.created_at ? new Date(a.created_at).toLocaleString('pt-BR') : '—'}
          </time>
          <span className="min-w-0 break-words">
            {a.description || 'Alteração'}
            {a.causer ? <span className="text-muted-foreground"> · {a.causer}</span> : null}
          </span>
        </li>
        </Inline>
      ))}
    </ol>
  );
}
