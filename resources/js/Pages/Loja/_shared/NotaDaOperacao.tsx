// A nota de uma condicional ou transferência, como o servidor a descreve (App\Services\Loja\NotasDaLoja). Só mostra: quem transmite é a
// pessoa, em Fiscal › Notas a transmitir.
import { Badge } from '@/Components/ui/badge';
import { Inline, Stack } from '@/Components/layout';
import { frasesDaConferencia, type Nota } from './nota';
import { brl } from './texto';

const SITUACAO: Record<Nota['situacao'], { rotulo: string; tom: 'success' | 'warning' | 'neutral' | 'outline' }> = {
  nenhuma: { rotulo: 'Sem nota', tom: 'outline' }, pronta: { rotulo: 'Rascunho pronto', tom: 'neutral' }, incompleta: { rotulo: 'Falta completar', tom: 'warning' },
  falta: { rotulo: 'Não preparada', tom: 'warning' }, fora: { rotulo: 'Sem nota nossa', tom: 'outline' }, emitida: { rotulo: 'Transmitida', tom: 'success' },
  cancelada: { rotulo: 'Nota cancelada', tom: 'warning' }, descartada: { rotulo: 'Rascunho descartado', tom: 'outline' },
};

export default function NotaDaOperacao({ nota, titulo, verValor = true }: { nota: Nota | null; titulo?: string; verValor?: boolean }) {
  const n = nota ?? { situacao: 'nenhuma' as const, texto: 'Saiu sem nota preparada.', cfop: null, valor: null, pendencias: [], avisos: [], conferencia: null };
  const s = SITUACAO[n.situacao];
  return (
    <Stack gap={1} align="start" className="min-w-0">
      <Inline gap={2} align="center" wrap>
        {titulo && <span className="text-sm font-medium">{titulo}</span>}
        <Badge variant={s.tom}>{s.rotulo}</Badge>
        {n.cfop && <span className="font-mono text-xs text-muted-foreground">CFOP {n.cfop.replace(/^(\d)(\d{3})$/, '$1.$2')}{verValor && n.valor !== null ? `, ${brl(n.valor)}` : ''}</span>}
      </Inline>
      <span className="text-xs text-muted-foreground">{n.texto}</span>
      {n.pendencias.length > 0 && <ul className="list-disc pl-4 text-xs">{n.pendencias.map((p) => <li key={p}>{p}</li>)}</ul>}
      {n.conferencia && <span className={`text-xs ${n.conferencia.diferencas.length > 0 ? 'text-destructive' : 'text-muted-foreground'}`}>{frasesDaConferencia(n.conferencia)}</span>}
    </Stack>
  );
}
