import { Check } from 'lucide-react';
import { Grid, Inline, Stack } from '@/Components/layout';

const COMPROMISSOS = [
  'Nós cadastramos os seus materiais e preços',
  'Nós treinamos a sua equipe',
  'Atendimento em português, com quem faz o sistema',
];

/** Quem está por trás. A foto da equipe entra aqui quando o [W] mandar; sem foto, sem moldura vazia. */
export default function QuemFaz() {
  return (
    <section className="border-b border-border bg-muted/40 py-20 sm:py-24">
      <Grid gap={12} className="mx-auto max-w-7xl items-center px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
        <div>
          <h2 className="text-3xl font-bold tracking-tight text-foreground sm:text-4xl">
            Quem faz o sistema também atende você.
          </h2>
          <p className="mt-4 text-base leading-relaxed text-muted-foreground">
            O oimpresso é da WR2, de Tubarão, Santa Catarina. São 26 anos fazendo sistema para empresas, a maioria do
            ramo gráfico.
          </p>
        </div>
        <Stack asChild gap={4}>
          <ul>
            {COMPROMISSOS.map((c) => (
              <Inline key={c} asChild gap={3} align="start">
                <li className="text-base text-foreground">
                  <Check className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden />
                  {c}
                </li>
              </Inline>
            ))}
          </ul>
        </Stack>
      </Grid>
    </section>
  );
}
