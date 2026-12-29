import { Grid, Inline, Stack } from '@/Components/layout';
import { Check } from 'lucide-react';
import { Button } from '@/Components/ui/button';

// Texto e provas em memory/requisitos/Cms/TEXTOS-DE-VENDA.md §3.4. Mudou aqui, muda lá.
const JANA_BENEFICIOS = [
  'Resumo da manhã no celular, com as decisões do dia',
  'Lembrete de cobrança pronto, esperando o seu sim',
  'Mudou de ideia? Dá para desfazer',
  'Você também diz não, com o motivo',
];

/** A Jana na página inicial. A conversa ao lado é ilustração: sem cliente e sem valor. */
export default function JanaSection() {
  return (
    <section id="jana" className="dark scroll-mt-16 bg-background py-20 text-foreground sm:py-28">
      <Grid gap={12} className="mx-auto max-w-7xl items-center px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
        <div>
          <p className="text-sm font-medium text-primary">Conheça a Jana</p>
          <h2 className="mt-4 text-balance text-4xl font-semibold tracking-tight text-foreground sm:text-5xl">
            A funcionária virtual que traz as decisões do dia para você.
          </h2>
          <p className="mt-5 text-lg text-muted-foreground">
            A Jana olha as contas e deixa o trabalho pronto. Quem decide é você.
          </p>
          <ul className="mt-8 space-y-4 text-base text-foreground">
            {JANA_BENEFICIOS.map((b) => (
              <Inline key={b} asChild gap={3} align="start">
                <li>
                  <Check aria-hidden className="mt-1 size-4 shrink-0 text-primary" strokeWidth={2.5} />
                  {b}
                </li>
              </Inline>
            ))}
          </ul>
          <p className="mt-4 text-sm text-muted-foreground">
            O envio de mensagens aos seus clientes começa desligado. Você liga quando quiser.
          </p>
          <Stack gap={3} className="mt-10 sm:flex-row">
            <Button size="lg" asChild>
              <a href="/c/contact-us">Quero ver a Jana trabalhando</a>
            </Button>
            <Button size="lg" variant="outline" asChild>
              <a href="/c/page/Jana">Saber mais</a>
            </Button>
          </Stack>
        </div>

        <figure className="rounded-xl border border-border bg-card p-5 sm:p-8">
          <figcaption className="text-xs text-muted-foreground">Exemplo de conversa</figcaption>
          <div className="mt-6 space-y-4 text-base">
            <p className="max-w-[85%] rounded-2xl rounded-tl-sm bg-muted px-4 py-3 text-foreground">
              Bom dia! Tem uma decisão esperando você: um cliente está com a conta vencida. Deixei
              o lembrete escrito. Posso seguir?
            </p>
            <Inline gap={2} aria-hidden>
              <span className="rounded-md bg-primary px-3 py-1.5 font-medium text-primary-foreground">Sim</span>
              <span className="rounded-md border border-border px-3 py-1.5 text-foreground">Editar</span>
              <span className="rounded-md border border-border px-3 py-1.5 text-foreground">Depois</span>
            </Inline>
            <p className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-tr-sm bg-primary px-4 py-3 text-primary-foreground">
              Sim
            </p>
            <p className="max-w-[85%] rounded-2xl rounded-tl-sm bg-muted px-4 py-3 text-foreground">
              Anotado. Se mudar de ideia, ainda dá para desfazer.
            </p>
          </div>
        </figure>
      </Grid>
    </section>
  );
}
