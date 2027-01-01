// Filtros das cinco leituras de Vendas por produto (detalhado, com a compra, por dia, por categoria e por marca):
// os mesmos da versão clássica, com o horário dentro do período. A busca faz as vezes do campo "Buscar produto" dela.
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Input } from '@/Components/ui/input';
import { Inline } from '@/Components/layout';
import { AvisoSoAsProprias } from './AvisoSoAsProprias';
import { CampoFiltro } from './CampoFiltro';
import { PeriodoRelatorio } from './PeriodoRelatorio';
import { RelatoriosBusca } from './RelatoriosBusca';
import { SeletorComBusca } from './SeletorComBusca';

export type OpcaoVendas = { id: number; nome: string };
export type FiltrosDasVendas = {
  customer_id: string; customer_group_id: string; location_id: string; category_id: string; brand_id: string;
  start_date: string; end_date: string; start_time?: string; end_time?: string; q?: string;
};
export type OpcoesDasVendas = {
  clientes: OpcaoVendas[]; grupos: OpcaoVendas[]; locais: OpcaoVendas[]; categorias: OpcaoVendas[]; marcas: OpcaoVendas[];
  so_as_proprias?: boolean;
};
type CampoSelect = 'customer_group_id' | 'location_id' | 'category_id' | 'brand_id';
type Props = OpcoesDasVendas & {
  filtros: FiltrosDasVendas;
  navegar: (mudanca: Partial<FiltrosDasVendas>) => void;
  /** O que a busca procura nesta leitura. */
  dica: string;
};

const TODOS = 'todos';

export function FiltrosVendas({ filtros, navegar, dica, clientes, grupos, locais, categorias, marcas, so_as_proprias }: Props) {
  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: OpcaoVendas[], campo: CampoSelect) => (
    <CampoFiltro rotulo={rotulo} largura={filtros[campo] ? 'w-52' : 'w-52 print:hidden'}>
      <Select value={filtros[campo] || TODOS} onValueChange={v => navegar({ [campo]: v === TODOS ? '' : v })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );

  const semPeriodo = !filtros.start_date && !filtros.end_date;
  /** Cada horário vale com a data do seu lado: aplica ao sair do campo. */
  const horario = (rotulo: string, campo: 'start_time' | 'end_time', dia: 'start_date' | 'end_date', padrao: string) => (
    <CampoFiltro rotulo={rotulo} largura="w-28">
      <Input
        key={filtros[campo] ?? padrao} type="time" aria-label={rotulo} defaultValue={filtros[campo] || padrao} disabled={!filtros[dia]}
        title={filtros[dia] ? undefined : 'Escolha a data para usar o horário'}
        onBlur={e => { const v = e.target.value || padrao; if (v !== (filtros[campo] || padrao)) navegar({ [campo]: v }); }}
      />
    </CampoFiltro>
  );

  return (
    <>
    <AvisoSoAsProprias ligado={so_as_proprias} />
    {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
    <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
      <SeletorComBusca rotulo="Cliente" todos="Todos os clientes" opcoes={clientes} valor={filtros.customer_id} escolher={customer_id => navegar({ customer_id })} />
      {filtro('Grupo de clientes', 'Todos os grupos', grupos, 'customer_group_id')}
      {filtro('Loja', 'Todas as lojas', locais, 'location_id')}
      {filtro('Categoria', 'Todas as categorias', categorias, 'category_id')}
      {filtro('Marca', 'Todas as marcas', marcas, 'brand_id')}
      <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} aceitaVazio />
      {/* No celular as duas horas dividem a linha; na folha só saem quando valem para o filtro. */}
      <Inline gap={2} className={semPeriodo ? 'max-sm:w-full print:hidden' : 'max-sm:w-full'}>
        {horario('Das', 'start_time', 'start_date', '00:00')}
        {horario('Às', 'end_time', 'end_date', '23:59')}
      </Inline>
      <RelatoriosBusca rotulo="Buscar produto" dica={dica} valor={filtros.q} buscar={q => navegar({ q })} />
    </Inline>
    </>
  );
}
