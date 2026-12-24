// Funções da nota por empresa (FuncoesDoFiscal). Todas nascem desligadas; sem nenhuma ligada a nota não muda.
import { useForm } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';

export interface FuncoesFiscais {
  lista: { chave: string; texto: string; ligada: boolean }[];
  tributosPct: number;
  pedidoCampo: string;
  autorizados: string[];
}

const CAMPOS: Record<string, string> = {
  ref_no: 'Referência da venda',
  custom_field_1: 'Campo livre 1 da venda',
  custom_field_2: 'Campo livre 2 da venda',
  custom_field_3: 'Campo livre 3 da venda',
  custom_field_4: 'Campo livre 4 da venda',
};

export default function FuncoesDaNota({ funcoes }: { funcoes: FuncoesFiscais }) {
  const form = useForm({
    ligadas: funcoes.lista.filter((f) => f.ligada).map((f) => f.chave),
    tributos_pct: String(funcoes.tributosPct || ''),
    pedido_campo: funcoes.pedidoCampo,
    autorizados: funcoes.autorizados.join(', '),
  });
  const ligada = (chave: string) => form.data.ligadas.includes(chave);
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/fiscal/config/funcoes', {
      preserveScroll: true,
      onSuccess: () => toast.success('Funções da nota salvas.'),
      onError: (err) => toast.error(Object.values(err)[0] || 'Não foi possível salvar.'),
    });
  };

  return (
    <section className="fx-cert-card" style={{ marginBottom: 14 }} data-contract="fiscal-config-funcoes">
      <h3>
        <SlidersHorizontal size={14} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
        Funções da nota
      </h3>
      <p className="lead">Ligue só o que a empresa usa. O que está desligado não muda a nota.</p>
      <Stack asChild gap={3} className="max-w-xl"><form onSubmit={salvar}>
        {funcoes.lista.map((f) => (
          <Stack key={f.chave} gap={2}>
            <Inline gap={3} align="start">
              <Switch
                id={`funcao-${f.chave}`}
                checked={ligada(f.chave)}
                onCheckedChange={(v) =>
                  form.setData('ligadas', v ? [...form.data.ligadas, f.chave] : form.data.ligadas.filter((c) => c !== f.chave))
                }
              />
              <Label htmlFor={`funcao-${f.chave}`} className="font-normal leading-snug">{f.texto}</Label>
            </Inline>
            {f.chave === 'tributos' && ligada('tributos') && (
              <div>
                <Label htmlFor="tributos_pct" className="text-xs">Percentual informado pelo contador (Simples e MEI)</Label>
                <Input id="tributos_pct" type="number" step="0.01" min={0} max={100} value={form.data.tributos_pct}
                  onChange={(e) => form.setData('tributos_pct', e.target.value)} placeholder="Vazio: soma o imposto da própria nota" />
              </div>
            )}
            {f.chave === 'pedido' && ligada('pedido') && (
              <div>
                <Label htmlFor="pedido_campo" className="text-xs">Onde a venda guarda o pedido do cliente</Label>
                <Select value={form.data.pedido_campo} onValueChange={(v) => form.setData('pedido_campo', v)}>
                  <SelectTrigger id="pedido_campo"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    {Object.entries(CAMPOS).map(([v, t]) => <SelectItem key={v} value={v}>{t}</SelectItem>)}
                  </SelectContent>
                </Select>
              </div>
            )}
            {f.chave === 'autorizados' && ligada('autorizados') && (
              <div>
                <Label htmlFor="autorizados" className="text-xs">CNPJ ou CPF, separados por vírgula (até 10)</Label>
                <Input id="autorizados" value={form.data.autorizados} onChange={(e) => form.setData('autorizados', e.target.value)} />
              </div>
            )}
          </Stack>
        ))}
        {Object.values(form.errors)[0] && <small role="alert" className="text-destructive">{Object.values(form.errors)[0]}</small>}
        <div>
          <Button type="submit" variant="cowork-primary" disabled={form.processing || !form.isDirty}>Salvar funções</Button>
        </div>
      </form></Stack>
    </section>
  );
}
