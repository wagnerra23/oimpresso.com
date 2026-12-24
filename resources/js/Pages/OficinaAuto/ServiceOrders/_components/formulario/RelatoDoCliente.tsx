// Grupo "O que o cliente relatou": texto livre com atalhos para o que mais se ouve no balcão.
import { Inline } from '@/Components/layout';
import { Textarea } from '@/Components/ui/textarea';
import { Atalho, Campo, Grupo } from './partes';

const COMUNS = ['Revisão', 'Troca de óleo', 'Freio com barulho', 'Luz no painel', 'Vazamento', 'Suspensão'];

export default function RelatoDoCliente({ valor, obrigatorio, erro, onMudar }: { valor: string; obrigatorio: boolean; erro?: string; onMudar: (v: string) => void }) {
  return (
    <Grupo titulo="O que o cliente relatou">
      <Campo id="notes" rotulo="Relato" obrigatorio={obrigatorio} cheio erro={erro}>
        <Textarea
          id="notes"
          rows={3}
          className="resize-y px-2.5! text-[13.5px]!"
          value={valor}
          aria-invalid={!!erro}
          placeholder="Ex.: barulho na roda dianteira quando faz curva"
          onChange={(e) => onMudar(e.target.value)}
        />
      </Campo>
      <Inline wrap gap={2} role="group" aria-label="Relatos comuns" className="col-span-full gap-1.5">
        {COMUNS.map((t) => (
          <Atalho key={t} onClick={() => onMudar(valor.trim() ? `${valor.trimEnd()}, ${t.toLowerCase()}` : t)}>{t}</Atalho>
        ))}
      </Inline>
    </Grupo>
  );
}
