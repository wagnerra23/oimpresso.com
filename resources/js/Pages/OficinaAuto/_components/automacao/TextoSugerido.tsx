// Texto escrito pela IA: editável, com o número que não estava nos dados apontado. Copiar é da pessoa.
import { useEffect, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { copiarTexto } from './copiar';

export interface Sugestao { texto: string; conferir: string[] }

export default function TextoSugerido({ s, rotulo }: { s: Sugestao; rotulo: string }) {
  const [texto, setTexto] = useState(s.texto);
  useEffect(() => setTexto(s.texto), [s.texto]);
  return (
    <Stack gap={2}>
      <Textarea aria-label={rotulo} rows={Math.min(10, Math.max(4, Math.ceil(s.texto.length / 70)))} value={texto} onChange={(e) => setTexto(e.target.value)} />
      {s.conferir.length > 0 ? <p role="status" className="text-sm font-medium text-warning-fg">Confira antes de usar: {s.conferir.join(', ')} não está nos dados da OS.</p> : null}
      <Inline justify="between" gap={3} wrap>
        <p className="text-xs text-muted-foreground">Escrito por IA. Nada foi enviado.</p>
        <Button type="button" size="sm" variant="outline" onClick={() => void copiarTexto(texto)}>Copiar texto</Button>
      </Inline>
    </Stack>
  );
}
