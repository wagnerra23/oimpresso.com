// O gráfico dentro da resposta da Jana, como no protótipo jana-tela-unica.html ("Como está o caixa da
// semana?" responde com os números e o gráfico) — UC-JUNICA-63. Mesmo desenho do caixa ao lado (FichaAoLado).
import { Stack } from '@/Components/layout';
import Chart from '@/Components/shared/Chart';
import { brl } from './motor';
import type { GraficoDaResposta } from '../graficosDaResposta';

export default function GraficoNaConversa({ graficos }: { graficos: GraficoDaResposta[] }) {
  return (
    <Stack gap={3} className="px-4 pb-3" data-contract="unica-grafico-da-resposta">
      {graficos.map((g) => {
        const menor = g.serie.reduce((a, p) => (p.valor < a.valor ? p : a));
        return (
          <Stack asChild key={g.titulo} gap={1} className="m-0 rounded-md border border-border bg-card p-3">
            <figure>
            <figcaption className="text-xs text-muted-foreground">{g.titulo}</figcaption>
            <Chart
              data={g.serie.map((p) => ({ label: p.rotulo, value: p.valor }))}
              height={120}
              color="var(--color-primary)"
              referenceLines={g.serie.some((p) => p.valor < 0) ? [{ value: 0, label: 'Zero' }] : undefined}
              formatValue={brl}
              keyboard
              ariaLabel={`${g.titulo}: de ${brl(g.serie[0]!.valor)} em ${g.serie[0]!.rotulo} a ${brl(g.serie[g.serie.length - 1]!.valor)} em ${g.serie[g.serie.length - 1]!.rotulo}; o menor é ${brl(menor.valor)} em ${menor.rotulo}`}
            />
            </figure>
          </Stack>
        );
      })}
    </Stack>
  );
}
