// Lista de escolha da clínica sobre o <Select> do Design System (sem <select> nativo).
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { cn } from '@/Lib/utils';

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
      <SelectTrigger id={id} aria-label={rotulo} className={cn('min-h-11 w-full text-base', className)}>
        <SelectValue placeholder={vazio ?? 'Escolha'} />
      </SelectTrigger>
      <SelectContent>
        {opcoes.map((o) => <SelectItem key={o.chave} value={o.chave}>{o.rotulo}</SelectItem>)}
      </SelectContent>
    </Select>
  );
}