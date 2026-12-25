/**
 * ParcelasDaCompra — uma conta a pagar por parcela (chave `parcelas_na_compra`; sem ela a prop não vem e nada
 * aparece). A pessoa digita 30/60/90 e, se quiser, muda data e valor de cada uma. A conta está em
 * `parcelasDaCompra.ts`.
 */
import { Plus, Trash2 } from 'lucide-react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { emCentavos } from '@/Pages/Sells/_components/crediario';
import { diferenca, FORMAS, parcelasAtuais, somarDias, type EstadoDasParcelas, type ParcelaDaCompra } from './parcelasDaCompra';

interface Props {
  total: number;
  dataCompra: string;
  valor: EstadoDasParcelas;
  onChange: (v: EstadoDasParcelas) => void;
  temPaga?: boolean;
  erro?: string;
}

const brl = (v: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);

export default function ParcelasDaCompra({ total, dataCompra, valor, onChange, temPaga = false, erro }: Props) {
  const parcelas = parcelasAtuais(valor, total, dataCompra);
  const falta = diferenca(parcelas, total);
  const mudar = (lista: ParcelaDaCompra[]) => onChange({ ...valor, manual: lista, gravado: false });
  const mudarUma = (i: number, campos: Partial<ParcelaDaCompra>) => mudar(parcelas.map((p, j) => (j === i ? { ...p, ...campos } : p)));

  return (
    <Card className="mt-3" data-contract="purchase-parcelas">
      <CardHeader className="pb-2 pt-3 px-4">
        <h3 className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium">Pagamento em parcelas</h3>
      </CardHeader>
      <CardContent className="px-4 pb-4">
        <Stack gap={3}>
          <Inline gap={2} align="center">
            <Checkbox id="compra-em-parcelas" checked={valor.ativo} disabled={temPaga} onCheckedChange={(c) => onChange({ ...valor, ativo: c === true })} />
            <Label htmlFor="compra-em-parcelas">Pagar ao fornecedor em parcelas (uma conta a pagar por parcela)</Label>
          </Inline>
          {temPaga && (
            <p role="status" className="text-sm text-muted-foreground">
              Já há parcela paga: as parcelas e o total desta compra não mudam. Para mudar, estorne o pagamento no Financeiro.
            </p>
          )}
          {valor.ativo && (
            <Grid fit="sm" gap={3}>
              <Stack gap={1}>
                <Label htmlFor="compra-prazos">Prazos em dias</Label>
                <Input
                  id="compra-prazos"
                  placeholder="30/60/90"
                  disabled={temPaga}
                  value={valor.manual ? '' : valor.prazos}
                  onChange={(e) => onChange({ ...valor, prazos: e.target.value, manual: null, gravado: false })}
                />
                {valor.manual && <p className="text-xs text-muted-foreground">Datas e valores digitados. Escreva os prazos para refazer.</p>}
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="compra-forma">Forma</Label>
                <Select value={valor.forma} disabled={temPaga} onValueChange={(v) => onChange({ ...valor, forma: v })}>
                  <SelectTrigger id="compra-forma">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {FORMAS.map(([id, nome]) => (
                      <SelectItem key={id} value={id}>
                        {nome}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Stack>
            </Grid>
          )}
          {parcelas.map((p, i) => (
            <Inline key={i} gap={2} align="center" wrap>
              <span className="w-12 text-sm text-muted-foreground">
                {i + 1} de {parcelas.length}
              </span>
              <Input
                type="date"
                className="w-40!"
                aria-label={`Vencimento da parcela ${i + 1}`}
                disabled={temPaga}
                value={p.vencimento}
                onChange={(e) => mudarUma(i, { vencimento: e.target.value })}
              />
              <NumericInputPtBR className="w-32!" aria-label={`Valor da parcela ${i + 1}`} disabled={temPaga} value={p.valor} onChange={(v) => mudarUma(i, { valor: v })} precision={2} />
              {!temPaga && parcelas.length > 1 && (
                <Button type="button" variant="ghost" size="icon" aria-label={`Tirar a parcela ${i + 1}`} onClick={() => mudar(parcelas.filter((_, j) => j !== i))}>
                  <Trash2 className="h-4 w-4" aria-hidden />
                </Button>
              )}
            </Inline>
          ))}
          {parcelas.length > 0 && !temPaga && (
            <Inline gap={2} align="center" wrap>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => mudar([...parcelas, { vencimento: somarDias(parcelas[parcelas.length - 1]?.vencimento || dataCompra, 30), valor: Math.max(falta, 0) / 100, forma_pagamento: valor.forma }])}
              >
                <Plus className="mr-1 h-4 w-4" aria-hidden /> Mais uma parcela
              </Button>
              {falta !== 0 && (
                <>
                  <span role="status" className="text-sm text-destructive">
                    {falta > 0 ? `Faltam ${brl(falta / 100)} para o total` : `Passa ${brl(-falta / 100)} do total`}
                  </span>
                  <Button type="button" variant="outline" size="sm" onClick={() => mudarUma(parcelas.length - 1, { valor: Math.max(0, emCentavos(parcelas[parcelas.length - 1]?.valor ?? 0) + falta) / 100 })}>
                    Fechar na última
                  </Button>
                </>
              )}
            </Inline>
          )}
          <FieldError>{erro}</FieldError>
        </Stack>
      </CardContent>
    </Card>
  );
}
