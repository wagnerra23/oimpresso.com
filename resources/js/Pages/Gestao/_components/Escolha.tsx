import type { ComponentProps } from 'react';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import type { Opcao } from './tipos';

/** O Select não aceita opção de valor vazio ("Nenhum", "Todos"): ela vai com este nome e volta vazia. */
const VAZIO = '__vazio__';

type Props = Omit<ComponentProps<typeof SelectTrigger>, 'onChange'> & { valor: string; opcoes: Opcao[]; onEscolher: (valor: string) => void };

export function EscolhaDaGestao({ valor, opcoes, onEscolher, ...campo }: Props) {
  const mostrado = valor === '' && opcoes.some((o) => o.valor === '') ? VAZIO : valor;
  return (
    <Select value={mostrado} onValueChange={(x) => onEscolher(x === VAZIO ? '' : x)}>
      <SelectTrigger {...campo}><SelectValue placeholder="Escolha" /></SelectTrigger>
      <SelectContent>{opcoes.map((o) => <SafeSelectItem key={o.valor} value={o.valor === '' ? VAZIO : o.valor}>{o.rotulo}</SafeSelectItem>)}</SelectContent>
    </Select>
  );
}
