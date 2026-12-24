import { Input } from '@/Components/ui/input';
import { ALTURA, Campo } from './partes';

export default function CampoDeData({ id, rotulo, valor, dica, erro, onMudar }: {
  id: string; rotulo: string; valor: string; dica?: string; erro?: string; onMudar: (v: string) => void;
}) {
  return (
    <Campo id={id} rotulo={rotulo} dica={dica} erro={erro}>
      <Input id={id} type="datetime-local" className={ALTURA} value={valor} aria-invalid={!!erro} onChange={(e) => onMudar(e.target.value)} />
    </Campo>
  );
}
