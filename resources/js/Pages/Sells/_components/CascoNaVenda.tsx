// Casco no pagamento da venda (regra `casco_na_venda`, US-AP-018). Fica fora do total da venda: é dinheiro que volta ao cliente.
import { Inline, Stack } from '@/Components/layout';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { brl, qtd } from '@/Pages/Loja/_shared/texto';
import type { CascoNaTela } from './casco';

export default function CascoNaVenda({ casco, formas, totalDaVenda, finalizada }: { casco: CascoNaTela; formas: Record<string, string>; totalDaVenda: number; finalizada: boolean }) {
  if (casco.itens.length === 0) return null;
  return (
    <Stack gap={2} align="stretch" className="rounded-md border border-border p-3 text-sm" data-testid="casco-na-venda">
      <p className="font-medium">Casco</p>
      {casco.itens.map((i) => (
        <Inline key={i.peca} gap={3} justify="between" wrap>
          <span className="min-w-0">{i.nome}: {qtd(i.cobrar)} × {brl(i.unitario)} = <strong className="tabular-nums">{brl(i.total)}</strong></span>
          <Inline gap={2}>
            <Label htmlFor={`casco_${i.peca}`} className="text-muted-foreground">Trouxe a velha</Label>
            <NumericInputPtBR id={`casco_${i.peca}`} value={i.trouxe} onChange={(v) => casco.mudarTrouxe(i.peca, v)} className="w-20 tabular-nums" />
          </Inline>
        </Inline>
      ))}
      {finalizada ? (
        <>
          {casco.total > 0 && (
            <Inline gap={2} wrap>
              <Label htmlFor="casco_metodo">Casco pago em</Label>
              <Select value={casco.metodo} onValueChange={casco.mudarMetodo}>
                <SelectTrigger id="casco_metodo" className="w-48"><SelectValue /></SelectTrigger>
                <SelectContent>{Object.entries(formas).filter(([k]) => k !== 'advance').map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}</SelectContent>
              </Select>
            </Inline>
          )}
          <p role="status">Receber do cliente: {brl(totalDaVenda)} da venda + {brl(casco.total)} de casco = <strong className="tabular-nums">{brl(Math.round((totalDaVenda + casco.total) * 100) / 100)}</strong></p>
          <p className="text-xs text-muted-foreground">O casco volta para o cliente quando ele traz a peça velha. Não entra na nota nem no total da venda.</p>
        </>
      ) : <p className="text-xs text-muted-foreground">O casco só é cobrado quando a venda é finalizada.</p>}
    </Stack>
  );
}
