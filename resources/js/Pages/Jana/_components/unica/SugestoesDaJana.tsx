// "Sugestões da Jana" em Tarefas (UC-JUNICA-52; protótipo jana-tela-unica.html, `SUG` e `data-sug`). A Jana só
// sugere o que os dados da empresa mostram. "Pode fazer" manda o pedido para a conversa, que é por onde
// tarefa nasce; "Agora não" tira a sugestão por uma semana.

import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';

export type SugestaoDaJana = {
  chave: string;
  titulo: string;
  porque: string;
  pedido: string;
};

function Sugestao({ s, onPedir }: { s: SugestaoDaJana; onPedir?: (texto: string) => void }) {
  const [pedi, setPedi] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const agoraNao = () => {
    setEnviando(true);
    router.post(`/forja/motor/sugestoes/${s.chave}/agora-nao`, {}, { preserveScroll: true, onFinish: () => setEnviando(false) });
  };
  return (
    <li className="space-y-1 px-2 py-2 text-sm">
      <strong className="block font-medium">{s.titulo}</strong>
      <span className="block text-xs text-muted-foreground">{s.porque}</span>
      {pedi ? (
        <p role="status" className="text-xs text-muted-foreground">Pedi na conversa. A tarefa aparece aqui quando a Jana começar.</p>
      ) : (
        <Inline gap={2}>
          {onPedir && (
            <Button size="sm" variant="outline" onClick={() => { onPedir(s.pedido); setPedi(true); }} aria-label={`Pode fazer: ${s.titulo}`}>
              Pode fazer
            </Button>
          )}
          <Button size="sm" variant="ghost" disabled={enviando} onClick={agoraNao} aria-label={`Agora não: ${s.titulo}`}>
            Agora não
          </Button>
        </Inline>
      )}
    </li>
  );
}

export default function SugestoesDaJana({ sugestoes, onPedir }: { sugestoes: SugestaoDaJana[]; onPedir?: (texto: string) => void }) {
  return (
    <ul className="divide-y divide-border" aria-label="Sugestões da Jana">
      {sugestoes.map((s) => (
        <Sugestao key={s.chave} s={s} onPedir={onPedir} />
      ))}
    </ul>
  );
}
