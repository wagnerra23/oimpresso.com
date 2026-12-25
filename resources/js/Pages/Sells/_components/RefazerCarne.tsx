/**
 * RefazerCarne — as parcelas da venda com carnê, na tela Editar venda (UC-VLOJ-598).
 * Mudar o total sem refazer é recusado pelo servidor. As já recebidas ficam; quem divide o resto é o servidor, que conhece
 * o novo total (RefazerParcelasDaVenda). A tela só pede em quantas e a partir de quando.
 */
import { Grid, Inline, Stack } from '@/Components/layout';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export interface CarneDaVenda {
  parcelas: { numero: number; valor: number; vencimento: string; recebida: boolean }[];
  maxParcelas: number;
}

export interface PedidoDeRefazer {
  quantidade: number;
  primeiro: string;
}

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const data = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');

/** Abre com as parcelas que faltam: a mesma quantidade e o mesmo primeiro vencimento. */
function pedidoInicial(carne: CarneDaVenda): PedidoDeRefazer {
  const faltam = carne.parcelas.filter((p) => !p.recebida);
  return { quantidade: faltam.length || 1, primeiro: (faltam[0] ?? carne.parcelas[0])?.vencimento ?? '' };
}

interface Props {
  carne: CarneDaVenda;
  valor: PedidoDeRefazer | null;
  onChange: (v: PedidoDeRefazer | null) => void;
}

export default function RefazerCarne({ carne, valor, onChange }: Props) {
  const recebidas = carne.parcelas.filter((p) => p.recebida).length;

  return (
    <section className="rounded-lg border border-border bg-card p-5" data-testid="refazer-carne">
      <Stack gap={3}>
        <h2 className="text-sm font-semibold">Carnê em {carne.parcelas.length} {carne.parcelas.length === 1 ? 'parcela' : 'parcelas'}</h2>
        <ul className="text-sm" aria-label="Parcelas do carnê">
          {carne.parcelas.map((p) => (
            <li key={p.numero}>
              <Inline justify="between" gap={3} className="border-b border-border py-1">
                <span>{p.numero} de {carne.parcelas.length} · {data(p.vencimento)}{p.recebida ? ' · recebida' : ''}</span>
                <span className="tabular-nums">{BRL.format(p.valor)}</span>
              </Inline>
            </li>
          ))}
        </ul>
        <Label className="gap-2 font-normal">
          <Checkbox checked={valor !== null} onCheckedChange={(c) => onChange(c === true ? pedidoInicial(carne) : null)} />
          Refazer as parcelas ao salvar
        </Label>
        {valor === null ? (
          <p className="text-xs text-muted-foreground">Se o total mudar, é preciso refazer: o carnê que o cliente tem deixa de valer.</p>
        ) : (
          <>
            <Grid fit="sm" gap={3}>
              <Stack gap={1}>
                <Label htmlFor="carne-quantidade">Número de parcelas</Label>
                <Input id="carne-quantidade" type="number" inputMode="numeric" min={1} max={carne.maxParcelas} value={valor.quantidade || ''}
                  onChange={(e) => onChange({ ...valor, quantidade: Math.min(carne.maxParcelas, Math.max(0, Math.floor(Number(e.target.value) || 0))) })} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="carne-primeiro">Primeiro vencimento</Label>
                <Input id="carne-primeiro" type="date" value={valor.primeiro} onChange={(e) => onChange({ ...valor, primeiro: e.target.value })} />
              </Stack>
            </Grid>
            <p className="text-xs text-muted-foreground">
              O que falta receber do novo total é dividido em partes iguais, uma por mês.{recebidas > 0 ? ' As recebidas ficam como estão.' : ''} Imprima o carnê de novo e recolha o antigo.
            </p>
          </>
        )}
      </Stack>
    </section>
  );
}
