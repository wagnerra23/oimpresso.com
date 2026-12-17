// Detalhe da tarefa da Jana: orientar e assumir, como no protótipo (jana-tela-unica.html, vista
// `tarefa|N`). A orientação entra nos passos como "Você orientou: …"; assumir passa o que falta para
// o dono e a Jana espera até ele devolver. Só aparece o que o servidor diz que a tarefa aceita
// (`pode_orientar`, `pode_assumir`, `pode_devolver`): trabalho longo, feita ou cancelada não têm.

import { router } from '@inertiajs/react';
import { ArrowUp } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import type { TrabalhoDoGerente } from './motor';

const rota = (t: TrabalhoDoGerente, acao: 'orientar' | 'assumir' | 'devolver') => `/forja/motor/gerente/trabalhos/${t.id}/${acao}`;

/** O campo "Oriente: inclua, tire, mude…". Limpa quando o servidor anota. */
export function OrientarAJana({ t }: { t: TrabalhoDoGerente }) {
  const [texto, setTexto] = useState('');
  const [enviando, setEnviando] = useState(false);
  if (!t.pode_orientar) return null;

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    const limpo = texto.trim();
    if (!limpo || enviando) return;
    setEnviando(true);
    router.post(rota(t, 'orientar'), { texto: limpo }, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => setTexto(''),
      onFinish: () => setEnviando(false),
    });
  };

  return (
    <form onSubmit={enviar}>
      <Inline gap={2} wrap={false}>
        <Input
          value={texto}
          onChange={(e) => setTexto(e.target.value)}
          maxLength={300}
          autoComplete="off"
          aria-label="Orientar a Jana"
          placeholder="Oriente: inclua, tire, mude…"
        />
        <Button type="submit" size="icon" variant="outline" disabled={enviando || !texto.trim()} aria-label="Enviar orientação">
          <ArrowUp className="h-4 w-4" aria-hidden />
        </Button>
      </Inline>
    </form>
  );
}

/** "Assumir" ou, já assumida, "Devolver para a Jana". */
export function BotaoAssumir({ t }: { t: TrabalhoDoGerente }) {
  const [enviando, setEnviando] = useState(false);
  const acao = t.pode_devolver ? 'devolver' : t.pode_assumir ? 'assumir' : null;
  if (!acao) return null;
  const post = () => {
    setEnviando(true);
    router.post(rota(t, acao), {}, { preserveScroll: true, preserveState: true, onFinish: () => setEnviando(false) });
  };
  return (
    <Button size="sm" variant="outline" disabled={enviando} onClick={post}>
      {acao === 'devolver' ? 'Devolver para a Jana' : 'Assumir'}
    </Button>
  );
}
