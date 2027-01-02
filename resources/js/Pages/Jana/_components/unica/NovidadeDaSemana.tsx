// O rascunho das novidades da semana, no canal Chamados da Jana (US-FORJA-030, UC-VOZ-45).
// O dono acerta o texto e publica; antes disso nenhum cliente lê.

import { useState } from 'react';
import { Inline } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { falar } from '@/Lib/chamados';

export interface Rascunho {
  id: number;
  titulo: string;
  texto: string;
  /** Alguma empresa já vê as Novidades. */
  no_cliente: boolean;
}

export default function NovidadeDaSemana({ n, feito }: { n: Rascunho; feito: (msg: string) => void }) {
  const [titulo, setTitulo] = useState(n.titulo);
  const [texto, setTexto] = useState(n.texto);
  const [erro, setErro] = useState<string | null>(null);
  const [indo, setIndo] = useState(false);

  const mandar = async (acao: 'publicar' | 'dispensar') => {
    if (acao === 'publicar' && (!titulo.trim() || !texto.trim())) { setErro('Escreva o título e o que mudou.'); return; }
    setIndo(true);
    const r = await falar(`/forja/desenvolvimento/novidades/${n.id}/${acao}`, acao === 'publicar' ? { titulo: titulo.trim(), texto: texto.trim(), visto: n.texto } : {});
    setIndo(false);
    if (r.ok) feito(r.msg);
    else setErro(r.msg);
  };

  return (
    <article aria-label="Novidades da semana" className="space-y-3 rounded-lg border bg-card p-4">
      <Inline gap={2} wrap>
        <Badge variant="warning" dot>Pronto, espera você</Badge>
        <span className="text-xs text-muted-foreground">Novidades da semana</span>
      </Inline>
      <p className="text-sm">
        {n.no_cliente ? 'Só aparece para os clientes depois que você publicar.' : 'Os clientes ainda não veem as Novidades: falta ligar em Ajustes, na Equipe.'}
      </p>
      <div className="space-y-2">
        <Label htmlFor="novidade-titulo">Título</Label>
        <Input id="novidade-titulo" maxLength={160} value={titulo} onChange={(e) => { setTitulo(e.target.value); setErro(null); }} />
      </div>
      <div className="space-y-2">
        <Label htmlFor="novidade-texto">O que mudou</Label>
        <Textarea id="novidade-texto" rows={6} maxLength={5000} value={texto} onChange={(e) => { setTexto(e.target.value); setErro(null); }} />
      </div>
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      <Inline gap={2} wrap>
        <Button size="sm" disabled={indo} onClick={() => void mandar('publicar')}>Publicar</Button>
        <Button size="sm" variant="outline" disabled={indo} onClick={() => void mandar('dispensar')}>Não publicar</Button>
      </Inline>
    </article>
  );
}
