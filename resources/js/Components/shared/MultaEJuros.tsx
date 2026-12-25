/**
 * MultaEJuros — a conta de cada parcela vencida, antes de receber, e a dispensa para quem pode.
 * Serve o pagamento da venda e a dívida da cliente (UC-VLOJ-590 e 592). Sem acréscimo, não aparece.
 */
import { Stack } from '@/Components/layout';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { temAcrescimo, type Devido } from '@/Lib/multaEJuros';

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const data = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');

interface Props {
  devido: Devido | null;
  dispensar: boolean;
  onDispensar: (v: boolean) => void;
}

export default function MultaEJuros({ devido, dispensar, onDispensar }: Props) {
  if (!temAcrescimo(devido)) return null;

  return (
    <Stack gap={1} className="rounded-md border border-border bg-muted/30 px-3 py-2 text-xs" data-testid="multa-e-juros">
      {devido.parcelas.filter((p) => p.multa + p.juros > 0).map((p, i) => (
        <span key={`${p.vencimento}-${i}`} className="tabular-nums text-muted-foreground">
          Vencida em {data(p.vencimento)}, há {p.dias} {p.dias === 1 ? 'dia' : 'dias'}: {BRL.format(p.principal)} + {BRL.format(p.multa)} de multa + {BRL.format(p.juros)} de juros
        </span>
      ))}
      <b className="tabular-nums text-foreground">Devido hoje: {BRL.format(dispensar ? devido.principal : devido.total)}</b>
      {devido.pode_dispensar && (
        <Label className="gap-2 text-xs font-normal">
          <Checkbox checked={dispensar} onCheckedChange={(v) => onDispensar(v === true)} />
          Dispensar multa e juros ({BRL.format(devido.multa + devido.juros)})
        </Label>
      )}
    </Stack>
  );
}
