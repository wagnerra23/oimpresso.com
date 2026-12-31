// Um filtro de escolha dos relatórios: rótulo em cima, "todos" e as opções. '' = todos, como o select da Blade;
// o sentinela só existe porque o Radix não aceita value vazio.
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { CampoFiltro } from './CampoFiltro';

const TODOS = 'todos';

type Props = {
  rotulo: string;
  todos: string;
  opcoes: { id: number | string; nome: string }[];
  valor?: string;
  escolher: (valor: string) => void;
};

export function SeletorDoFiltro({ rotulo, todos, opcoes, valor, escolher }: Props) {
  return (
    <CampoFiltro rotulo={rotulo} largura={valor ? 'w-52' : 'w-52 print:hidden'}>
      <Select value={valor || TODOS} onValueChange={v => escolher(v === TODOS ? '' : v)}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );
}

/** "Só os fabricados", onde a empresa tem o módulo de Fabricação. */
export function SeletorDeFabricacao({ valor, escolher }: { valor?: string; escolher: (valor: string) => void }) {
  return <SeletorDoFiltro rotulo="Fabricação" todos="Todos os produtos" opcoes={[{ id: '1', nome: 'Só os fabricados' }]} valor={valor} escolher={escolher} />;
}
