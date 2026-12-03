// Lista de escolha da clínica sobre o <Select> do Design System (sem <select> nativo). Variante shadcn com o
// GATILHO do celular: o .cw-input fixa 12,5 px, pequeno demais (U2-07: letra >= 16 px, toque >= 44 px).
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { cn } from '@/Lib/utils';
import { GATILHO } from './celular';

export interface Opcao { chave: string; rotulo: string }

export function Escolha({ id, rotulo, valor, opcoes, aoMudar, className, vazio }: {
  id: string;
  rotulo?: string;
  valor: string;
  opcoes: Opcao[];
  aoMudar: (v: string) => void;
  className?: string;
  vazio?: string;
}) {
  return (
    <Select value={valor || undefined} onValueChange={aoMudar}>
      <SelectTrigger id={id} variant="shadcn" aria-label={rotulo} className={cn(GATILHO, 'min-h-11', className)}>
        <SelectValue placeholder={vazio ?? 'Escolha'} />
      </SelectTrigger>
      <SelectContent>
        {opcoes.map((o) => <SelectItem key={o.chave} value={o.chave}>{o.rotulo}</SelectItem>)}
      </SelectContent>
    </Select>
  );
}