// Filtros das listas de Vendas em React (Lista do POS e Remessas): a caixa de escolha e o período.
import { useId } from 'react';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { PERIODOS, periodoPronto, type Periodo } from './periodoDaLista';

export interface Opcao {
  id: string;
  nome: string;
}

const TODOS = '__todos__';
const ESCOLHER = 'escolher';

export function FiltroSelect({ rotulo, valor, opcoes, onChange, todos = 'Todos' }: {
  rotulo: string; valor: string; opcoes: Opcao[]; onChange: (v: string) => void; todos?: string;
}) {
  const id = useId();
  return (
    <Stack gap={1} className="min-w-0 text-xs text-muted-foreground">
      <span id={id}>{rotulo}</span>
      <Select value={valor || TODOS} onValueChange={(v) => onChange(v === TODOS ? '' : v)}>
        <SelectTrigger className="w-full text-foreground" aria-labelledby={id}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem value={TODOS}>{todos}</SelectItem>
          {opcoes.map((o) => <SafeSelectItem key={o.id} value={o.id}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </Stack>
  );
}

/** Período pronto ou duas datas. Com uma data só, a lista filtra daquele lado. */
export function FiltroPeriodo({ valor, hoje, onChange }: { valor: Periodo; hoje: string; onChange: (p: Periodo) => void }) {
  return (
    <>
      <FiltroSelect rotulo="Período" todos="Tudo" valor={valor.chave} opcoes={[...PERIODOS.map(([id, nome]) => ({ id, nome })), { id: ESCOLHER, nome: 'Escolher as datas' }]}
        onChange={(v) => onChange(v === ESCOLHER ? { ...valor, chave: ESCOLHER } : periodoPronto(v, hoje))} />
      {valor.chave === ESCOLHER && (
        <Stack gap={1} className="min-w-0 text-xs text-muted-foreground">
          <span>De e até</span>
          <Inline gap={2}>
            <Input type="date" aria-label="De" value={valor.de} max={valor.ate || undefined} onChange={(e) => onChange({ ...valor, de: e.target.value })} />
            <Input type="date" aria-label="Até" value={valor.ate} min={valor.de || undefined} onChange={(e) => onChange({ ...valor, ate: e.target.value })} />
          </Inline>
        </Stack>
      )}
    </>
  );
}
