/**
 * CrediarioParcelas — vender em parcelas no balcão (chave `crediario`; sem ela o servidor não manda a prop
 * e nada aparece). A entrada é o que já está em Pagamento, logo acima; as parcelas dividem o que falta.
 *
 * Valor: a conta está em `crediario.ts` (centavos, última parcela fecha) e o servidor confere de novo.
 */
import { useEffect, useState } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { diaDaVenda, emCentavos, montarParcelas, somarMeses, type EstadoDoCrediario } from './crediario';

export interface Autorizado {
  id: number;
  nome: string;
  parentesco: string | null;
  doc_final: string | null;
}

interface Props {
  maxParcelas: number;
  /** null = cliente padrão do balcão, que não compra em parcelas. */
  clienteId: number | null;
  total: number;
  totalPago: number;
  dataVenda: string;
  valor: EstadoDoCrediario;
  onChange: (v: EstadoDoCrediario) => void;
  formatBRL: (v: number) => string;
}

const dia = (iso: string) => iso.split('-').reverse().join('/');
const A_PROPRIA = 'cliente';

export default function CrediarioParcelas({ maxParcelas, clienteId, total, totalPago, dataVenda, valor, onChange, formatBRL }: Props) {
  const [autorizados, setAutorizados] = useState<Autorizado[]>([]);

  useEffect(() => {
    setAutorizados([]);
    // Outra cliente, outra ficha: a pessoa escolhida antes não vale mais.
    if (valor.retiradoPor) onChange({ ...valor, retiradoPor: null });
    if (!clienteId) return;
    let cancelado = false;
    fetch(`/cliente/${clienteId}/autorizados`, {
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      credentials: 'same-origin',
    })
      .then((r) => (r.ok ? r.json() : { autorizados: [] }))
      .then((j: { autorizados?: Autorizado[] }) => {
        if (!cancelado) setAutorizados(j.autorizados ?? []);
      })
      .catch(() => undefined); // sem a lista, a venda segue como retirada pela própria cliente
    return () => {
      cancelado = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só a troca de cliente refaz a lista
  }, [clienteId]);

  const falta = emCentavos(total) - emCentavos(totalPago);
  if (falta <= 0) return null;

  const diaVenda = diaDaVenda(dataVenda);
  const parcelas = valor.ativo ? montarParcelas(falta, valor, diaVenda, maxParcelas) : [];

  return (
    <Stack gap={3} className="rounded-md border border-border p-3" data-testid="crediario-parcelas">
      <Inline gap={2} align="center">
        <Checkbox
          id="crediario-ativo"
          checked={valor.ativo}
          onCheckedChange={(c) => onChange({ ...valor, ativo: c === true })}
        />
        <Label htmlFor="crediario-ativo">Vender o restante em parcelas (carnê)</Label>
      </Inline>

      {valor.ativo && !clienteId && (
        <p role="alert" className="text-sm text-destructive">
          Escolha a cliente no cadastro para vender em parcelas.
        </p>
      )}

      {valor.ativo && (
        <Grid fit="sm" gap={3}>
          <Stack gap={1}>
            <Label htmlFor="crediario-quantidade">Número de parcelas</Label>
            <Input
              id="crediario-quantidade"
              type="number"
              inputMode="numeric"
              min={1}
              max={maxParcelas}
              value={valor.quantidade || ''}
              onChange={(e) => onChange({ ...valor, quantidade: Math.min(maxParcelas, Math.max(0, Math.floor(Number(e.target.value) || 0))) })}
            />
          </Stack>
          <Stack gap={1}>
            <Label htmlFor="crediario-primeiro">Primeiro vencimento</Label>
            <Input
              id="crediario-primeiro"
              type="date"
              min={diaVenda}
              value={valor.primeiro || somarMeses(diaVenda, 1)}
              onChange={(e) => onChange({ ...valor, primeiro: e.target.value })}
            />
          </Stack>
        </Grid>
      )}

      {parcelas.length > 0 && (
        <Stack gap={1}>
          <p className="text-sm text-muted-foreground">
            Entrada {formatBRL(totalPago)} (o que está em pagamento acima) · {parcelas.length}{' '}
            {parcelas.length === 1 ? 'parcela' : 'parcelas'}, uma por mês · soma {formatBRL(falta / 100)}
          </p>
          <ul className="text-sm" aria-label="Parcelas da venda">
            {parcelas.map((p, i) => (
              <li key={p.vencimento}>
                <Inline justify="between" gap={3} className="border-b border-border py-1">
                  <span>
                    {i + 1} de {parcelas.length} · {dia(p.vencimento)}
                  </span>
                  <span className="tabular-nums">{formatBRL(Number(p.valor))}</span>
                </Inline>
              </li>
            ))}
          </ul>
          <p className="text-xs text-muted-foreground">O carnê e a promissória ficam em Imprimir, na venda salva.</p>
        </Stack>
      )}

      {autorizados.length > 0 && (
        <Stack gap={1}>
          <Label htmlFor="crediario-retirado">Quem retirou</Label>
          <Select
            value={valor.retiradoPor ? String(valor.retiradoPor) : A_PROPRIA}
            onValueChange={(v) => onChange({ ...valor, retiradoPor: v === A_PROPRIA ? null : Number(v) })}
          >
            <SelectTrigger id="crediario-retirado">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={A_PROPRIA}>A própria cliente</SelectItem>
              {autorizados.map((a) => (
                <SelectItem key={a.id} value={String(a.id)}>
                  {a.nome}
                  {a.parentesco ? ` (${a.parentesco})` : ''}
                  {a.doc_final ? ` · final ${a.doc_final}` : ''}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </Stack>
      )}
    </Stack>
  );
}
