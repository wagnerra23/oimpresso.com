// Aulas por função, com o vídeo e as perguntas comuns (US-CRM-111). Usada na ficha da implantação e na página do cliente.

import { CirclePlay } from 'lucide-react';
import { Stack } from '@/Components/layout';

export type Trilhas = Array<{ funcao: string; aulas: Array<{ titulo: string; ajuda: string | null; perguntas?: Array<{ pergunta: string; resposta: string }> }> }>;

export function Aulas({ trilhas }: { trilhas: Trilhas }) {
  return (
    <Stack gap={4} data-contract="aulas">
      {trilhas.map((t) => (
        <section key={t.funcao} aria-label={t.funcao}>
          <h3 className="m-0 mb-1 text-sm font-semibold">{t.funcao}</h3>
          <ul className="m-0 list-none divide-y divide-border p-0 text-sm">
            {t.aulas.map((a) => (
              <li key={a.titulo} className="py-2">
                {a.ajuda ? <a className="inline-flex min-h-6 items-center gap-1.5 text-primary underline-offset-4 hover:underline" href={a.ajuda} target="_blank" rel="noreferrer"><CirclePlay className="size-4 shrink-0" aria-hidden />{a.titulo}</a> : <span>{a.titulo}</span>}
                {(a.perguntas ?? []).map((q) => (
                  <details key={q.pergunta} className="mt-1.5"><summary className="cursor-pointer text-muted-foreground">{q.pergunta}</summary><p className="m-0 mt-1 whitespace-pre-line pl-4">{q.resposta}</p></details>
                ))}
              </li>
            ))}
          </ul>
        </section>
      ))}
    </Stack>
  );
}
