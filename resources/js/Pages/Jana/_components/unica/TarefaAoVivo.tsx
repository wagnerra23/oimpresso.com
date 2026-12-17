// O "ao vivo" do detalhe da tarefa (protótipo jana-tela-unica.html, vista `tarefa|N`): uma janela
// com o que a Jana está lendo agora. Vem da última leitura que o trabalho longo gravou; a linha de
// baixo fica destacada só enquanto ela trabalha. Tarefa sem leitura de dados não mostra nada. A
// lista de tarefas é perguntada de novo a cada 30 s enquanto alguma trabalha (useTrabalhosVivos).

import { Inline } from '@/Components/layout';
import type { TrabalhoDoGerente } from './motor';

export default function TarefaAoVivo({ t }: { t: TrabalhoDoGerente }) {
  const vivo = t.trabalho_longo?.ao_vivo;
  if (!vivo || vivo.linhas.length === 0) return null;
  const ultima = vivo.linhas.length - 1;
  return (
    <section aria-label="Ao vivo" className="overflow-hidden rounded-md border border-border">
      <Inline gap={1} className="bg-muted px-3 py-2 text-xs text-muted-foreground">
        <span aria-hidden className="h-2 w-2 rounded-full bg-border" />
        <span aria-hidden className="h-2 w-2 rounded-full bg-border" />
        <span aria-hidden className="h-2 w-2 rounded-full bg-border" />
        <span className="ml-2 min-w-0 truncate">{vivo.onde}</span>
      </Inline>
      <ul>
        {vivo.linhas.map(([a, b], i) => {
          const agora = vivo.lendo && i === ultima;
          return (
            <li key={i} className={`border-t border-border px-3 py-2 ${agora ? 'border-l-2 border-l-primary bg-primary/10' : ''}`}>
              <Inline justify="between" gap={3}>
                <span className="min-w-0">{a}</span>
                <span className={`shrink-0 text-xs ${agora ? 'text-foreground' : 'text-muted-foreground'}`}>
                  {b}
                  {agora && <span className="sr-only"> (lendo agora)</span>}
                </span>
              </Inline>
            </li>
          );
        })}
      </ul>
    </section>
  );
}
