// Filtros da lista de Compras (UC-CMP-18), no desenho do protótipo (`CmpFiltros` de compras-page.jsx):
// os campos com o rótulo em cima e, embaixo, um chip removível para cada filtro ligado. Quem filtra é o
// servidor: a lista, o contador e o rodapé contam as mesmas compras.
import { useEffect, useState } from 'react';
import { FilterChip } from '@/Components/shared/PageFilters';
import { Input } from '@/Components/ui/input';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { CampoFiltro } from '@/Pages/Relatorios/_shared/CampoFiltro';
import { ajustarIntervalo, dataCompleta } from '@/Pages/Relatorios/_shared/periodo';

export interface FiltrosDeCompras {
  q: string;
  stage: string;
  location_id?: number | null;
  supplier_id?: number | null;
  payment_status?: string;
  start_date?: string;
  end_date?: string;
}
export interface Opcao {
  id: number;
  label: string;
}
export interface OpcoesDosFiltros {
  filiais: Opcao[];
  fornecedores: Opcao[];
}
export type MudancaDeFiltro = Partial<Record<keyof FiltrosDeCompras, string>>;

/** Os valores são os de `transactions.status`; conferido e pago não existem nele (SDD D7). */
const ETAPAS = [
  { valor: 'draft', label: 'Rascunho' },
  { valor: 'ordered', label: 'Pedido' },
  { valor: 'pending', label: 'Aguardando' },
  { valor: 'received', label: 'Recebida' },
];
const PAGAMENTOS = [
  { valor: 'paid', label: 'Pago' },
  { valor: 'due', label: 'Em aberto' },
  { valor: 'partial', label: 'Parcial' },
  { valor: 'overdue', label: 'Vencido' },
];
/** O Radix não aceita opção de valor vazio. */
const TODOS = 'todos';
const SEM_FILTRO: MudancaDeFiltro = {
  q: '', stage: '', location_id: '', supplier_id: '', payment_status: '', start_date: '', end_date: '',
};

/** Só o que está ligado, para a URL. `all` é o "todas" que o servidor devolve em `stage`. */
export function filtrosNaUrl(f: FiltrosDeCompras): Record<string, string | number> {
  const { q, stage, location_id, supplier_id, payment_status, start_date, end_date } = f;
  const campos = { q, stage: stage === 'all' ? '' : stage, location_id, supplier_id, payment_status, start_date, end_date };
  return Object.fromEntries(Object.entries(campos).filter(([, v]) => v !== undefined && v !== null && v !== '')) as Record<string, string | number>;
}

const dataBR = (iso: string) => iso.split('-').reverse().join('/');

type Escolhas = { valor: string; label: string }[];

function Escolha({ rotulo, todos, valor, opcoes, mudar }: {
  rotulo: string; todos: string; valor: string; opcoes: Escolhas; mudar: (v: string) => void;
}) {
  return (
    <CampoFiltro rotulo={rotulo} largura="cmp-filtro">
      <Select value={valor || TODOS} onValueChange={(v) => mudar(v === TODOS ? '' : v)}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.map((o) => <SafeSelectItem key={o.valor} value={o.valor}>{o.label}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );
}

function CampoData({ rotulo, valor, mudar }: { rotulo: string; valor: string; mudar: (v: string) => void }) {
  // Enquanto o ano é digitado o campo mostra o parcial; só a data completa consulta o servidor.
  const [rascunho, setRascunho] = useState(valor);
  useEffect(() => setRascunho(valor), [valor]);
  return (
    <CampoFiltro rotulo={rotulo} largura="cmp-filtro cmp-filtro-data">
      <Input
        type="date"
        aria-label={rotulo}
        value={rascunho}
        onChange={(e) => {
          const v = e.target.value;
          setRascunho(v);
          if (v === '' || dataCompleta(v)) mudar(v);
        }}
      />
    </CampoFiltro>
  );
}

/** Filtro vindo da URL antes das opções, ou de um cadastro inativo: o campo não pode dizer "Todos". */
function comEscolhido(lista: Opcao[] | undefined, valor: string): Escolhas {
  const l = (lista ?? []).map((o) => ({ valor: String(o.id), label: o.label }));
  return valor && !l.some((o) => o.valor === valor) ? [...l, { valor, label: lista ? `Nº ${valor}` : 'Carregando' }] : l;
}

export default function FiltrosDaLista({ filtros, opcoes, onMudar }: {
  filtros: FiltrosDeCompras;
  /** Chega depois da tela (prop adiada). */
  opcoes?: OpcoesDosFiltros | null;
  onMudar: (mudanca: MudancaDeFiltro) => void;
}) {
  const filial = filtros.location_id ? String(filtros.location_id) : '';
  const fornecedor = filtros.supplier_id ? String(filtros.supplier_id) : '';
  const etapa = filtros.stage === 'all' ? '' : filtros.stage;
  const pagamento = filtros.payment_status ?? '';
  const de = filtros.start_date ?? '';
  const ate = filtros.end_date ?? '';
  const filiais = comEscolhido(opcoes?.filiais, filial);
  const fornecedores = comEscolhido(opcoes?.fornecedores, fornecedor);

  const mudarData = (lado: 'inicio' | 'fim', v: string) => {
    const r = ajustarIntervalo(lado === 'inicio' ? v : de, lado === 'fim' ? v : ate, lado);
    onMudar({ start_date: r.inicio, end_date: r.fim });
  };
  const nome = (lista: Escolhas, v: string) => (v ? (lista.find((o) => o.valor === v)?.label ?? v) : '');
  const chips = ([
    ['q', 'Busca', filtros.q],
    ['location_id', 'Filial', nome(filiais, filial)],
    ['supplier_id', 'Fornecedor', nome(fornecedores, fornecedor)],
    ['stage', 'Etapa', nome(ETAPAS, etapa)],
    ['payment_status', 'Pagamento', nome(PAGAMENTOS, pagamento)],
    ['start_date', 'De', dataBR(de)],
    ['end_date', 'Até', dataBR(ate)],
  ] as [keyof FiltrosDeCompras, string, string][]).filter(([, , valor]) => valor);

  return (
    <div data-contract="compras-filtros">
      <div className="cmp-filtros" role="group" aria-label="Filtros da lista de compras">
        {(filiais.length > 1 || filial) && (
          <Escolha rotulo="Filial" todos="Todas" valor={filial} opcoes={filiais} mudar={(v) => onMudar({ location_id: v })} />
        )}
        <Escolha rotulo="Fornecedor" todos="Todos" valor={fornecedor} opcoes={fornecedores} mudar={(v) => onMudar({ supplier_id: v })} />
        <Escolha rotulo="Etapa" todos="Todas" valor={etapa} opcoes={ETAPAS} mudar={(v) => onMudar({ stage: v })} />
        <Escolha rotulo="Pagamento" todos="Todos" valor={pagamento} opcoes={PAGAMENTOS} mudar={(v) => onMudar({ payment_status: v })} />
        <CampoData rotulo="De" valor={de} mudar={(v) => mudarData('inicio', v)} />
        <CampoData rotulo="Até" valor={ate} mudar={(v) => mudarData('fim', v)} />
      </div>
      {chips.length > 0 && (
        <div className="cmp-chips" role="group" aria-label="Filtros ativos">
          <span className="cmp-chips-l">filtros</span>
          {chips.map(([campo, label, valor]) => (
            <FilterChip key={campo} label={label} value={valor} onRemove={() => onMudar({ [campo]: '' })} />
          ))}
          {chips.length > 1 && <button type="button" className="cmp-limpar" onClick={() => onMudar(SEM_FILTRO)}>limpar tudo</button>}
        </div>
      )}
    </div>
  );
}
