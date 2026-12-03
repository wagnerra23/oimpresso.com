// Estado de cada seção do laudo conjunto numa faixa só (E1-05 · ADR 0478): a equipe vê de longe o
// que falta e quem falta, e o "pronto" quando a última assina (o paciente é avisado sozinho).
import { Check, Circle, PenLine, Sparkles } from 'lucide-react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import type { EstadoLaudoTela } from './tipos';

const ICONE: Record<string, typeof Check> = { assinada: Check, escrevendo: PenLine, em_revisao: Sparkles, rascunho_ia: Sparkles, a_fazer: Circle };
const COR: Record<string, string> = {
  assinada: 'border-success/40 bg-success-soft text-success',
  escrevendo: 'border-info/40 bg-info-soft text-info',
  em_revisao: 'border-warning/40 bg-warning-soft text-warning',
  rascunho_ia: 'border-border bg-muted text-muted-foreground',
  a_fazer: 'border-border bg-background text-muted-foreground',
};
const CONCLUSAO: Record<string, string> = {
  aguardando_secoes: 'A conclusão abre quando todas as seções estiverem assinadas.',
  em_assinatura: 'Conclusão em assinatura',
  concluido: 'Laudo pronto. O paciente foi avisado.',
};

export default function EstadoDoLaudoConjunto({ estado }: { estado: EstadoLaudoTela }) {
  return (
    <Stack asChild gap={3} className="rounded-lg border border-border bg-card p-4">
      <section aria-labelledby="ss-estado-titulo" data-contract="ss-estado-laudo">
        <Inline wrap align="baseline" justify="between" gap={2}>
          <h2 id="ss-estado-titulo" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Onde o laudo está</h2>
          <span className="font-mono text-sm tabular-nums text-muted-foreground">{estado.assinadas}/{estado.total} seções assinadas</span>
        </Inline>
        <Grid asChild min="sm" gap={2}>
          <ol>
            {estado.secoes.map((s) => {
              const Icone = ICONE[s.estado] ?? Circle;
              return (
                <Inline asChild key={s.secao_id} gap={2} align="center" className={cn('rounded-md border px-3 py-2', COR[s.estado])}>
                  <li data-estado={s.estado}>
                    <Icone className="size-4 shrink-0" aria-hidden="true" />
                    <Stack asChild gap={0} className="min-w-0">
                      <span>
                        <span className="truncate text-sm font-medium text-foreground">{s.rotulo}</span>
                        <span className="text-xs">{s.rotulo_estado}</span>
                      </span>
                    </Stack>
                  </li>
                </Inline>
              );
            })}
          </ol>
        </Grid>
        <p role="status" className={cn('text-sm', estado.pronto ? 'font-medium text-success' : 'text-muted-foreground')}>
          {CONCLUSAO[estado.conclusao.estado]}
          {estado.conclusao.estado === 'em_assinatura' && ` · ${estado.conclusao.assinaram}/${estado.conclusao.total}`}
        </p>
      </section>
    </Stack>
  );
}
