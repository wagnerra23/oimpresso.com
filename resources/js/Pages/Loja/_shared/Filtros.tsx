// Filtros das telas da loja. Vazio no Select é "todas"; a data só vai quando está inteira.
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Stack } from '@/Components/layout';

const TODAS = 'todas';

export function Escolha({ rotulo, valor, opcoes, todas, mudar, largura = 'w-52' }: {
  rotulo: string; valor: string | number | null; opcoes: Record<string, string> | { id: number | string; nome: string }[]; todas?: string; mudar: (v: string | null) => void; largura?: string;
}) {
  const lista = Array.isArray(opcoes) ? opcoes : Object.entries(opcoes).map(([id, nome]) => ({ id, nome }));
  const id = `filtro-${rotulo.toLowerCase().replace(/\W+/g, '-')}`;
  return (
    <Stack gap={1} align="start">
      <Label htmlFor={id}>{rotulo}</Label>
      <Select value={valor === null || valor === '' ? (todas ? TODAS : '') : String(valor)} onValueChange={(v) => mudar(v === TODAS ? null : v)}>
        <SelectTrigger id={id} className={largura}><SelectValue placeholder="Escolha" /></SelectTrigger>
        <SelectContent>
          {todas && <SelectItem value={TODAS}>{todas}</SelectItem>}
          {lista.map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.nome}</SelectItem>)}
        </SelectContent>
      </Select>
    </Stack>
  );
}

export function Dia({ rotulo, valor, mudar, max }: { rotulo: string; valor: string; mudar: (v: string) => void; max?: string }) {
  const id = `filtro-${rotulo.toLowerCase().replace(/\W+/g, '-')}`;
  return (
    <Stack gap={1} align="start">
      <Label htmlFor={id}>{rotulo}</Label>
      <Input id={id} type="date" className="w-40" defaultValue={valor} key={valor} max={max} onChange={(e) => { if (/^20\d{2}-\d{2}-\d{2}$/.test(e.target.value) && e.target.value !== valor) mudar(e.target.value); }} />
    </Stack>
  );
}

/** Tira o que está vazio, para o endereço ficar curto. */
export const semVazios = (f: Record<string, unknown>) => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== null && v !== undefined && v !== '')) as Record<string, string | number>;
