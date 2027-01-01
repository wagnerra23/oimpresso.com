// Alíquotas do Simples por competência (UC-FCFG-42). Forma: vista #empresa de
// prototipo-ui/cowork/Wagner/prototipos/produto/FormacaoPreco.html.
import { useForm } from '@inertiajs/react';
import { Percent } from 'lucide-react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';

import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';

interface Linha { competencia: string; mercadoria: number | null; servico: number | null; por: string | null }
export interface QuadroDaDas {
  /** Da mais nova para a mais antiga. */
  linhas: Linha[];
  /** AAAA-MM da DAS mais nova que já pode ter saído. */
  esperada: string;
  atrasada: boolean;
  conferencia: { anexo: string; aliquota: number } | null;
}

const mes = (c: string) => c.split('-').reverse().join('/');
const numero = (v: number | null) => (v === null ? '' : v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 4 }));
const pct = (v: number | null) => (v === null ? '—' : `${numero(v)}%`);
const paraServidor = (v: string) => v.trim().replace(',', '.');

export default function AliquotasDaDas({ quadro }: { quadro: QuadroDaDas }) {
  const { linhas, esperada, atrasada, conferencia } = quadro;
  const ultima = linhas[0];
  const form = useForm({ competencia: esperada, mercadoria: '', servico: '', corrigir: false });
  const corrigir = (l: Linha) =>
    form.setData({ competencia: l.competencia, mercadoria: numero(l.mercadoria), servico: numero(l.servico), corrigir: true });
  const limpar = () => form.setData({ competencia: esperada, mercadoria: '', servico: '', corrigir: false });
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, mercadoria: paraServidor(d.mercadoria), servico: paraServidor(d.servico) }));
    form.post('/fiscal/config/aliquota-das', {
      preserveScroll: true,
      onSuccess: () => { toast.success('Alíquotas da DAS salvas.', { id: 'Alíquotas da DAS salvas.' }); limpar(); },
      onError: (err) => toast.error(Object.values(err)[0] || 'Não foi possível salvar.'),
    });
  };
  const erro = Object.values(form.errors)[0];

  return (
    <section className="fx-cert-card" style={{ marginBottom: 14 }} data-contract="fiscal-config-aliquota-das">
      <h3>
        <Percent size={14} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
        Alíquota do Simples por competência
      </h3>
      <p className="lead">
        Digite as alíquotas efetivas da DAS do mês: uma para venda de produto (NF-e) e outra para serviço (NFS-e).
        Cada mês fica guardado. Elas vão servir à formação de preço, que ainda não existe; nota, DAS e preços não mudam.
      </p>
      <Stack gap={3} className="max-w-xl">
        {atrasada && ultima && (
          <Alert>
            <AlertTitle>A última alíquota é de {mes(ultima.competencia)}.</AlertTitle>
            <AlertDescription>Atualize com a DAS de {mes(esperada)}.</AlertDescription>
          </Alert>
        )}
        {linhas.length > 0 && (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-border text-xs text-muted-foreground">
                  <th scope="col" className="py-1.5 pr-2 text-left font-medium">Competência</th>
                  <th scope="col" className="px-2 py-1.5 text-right font-medium">Mercadoria (NF-e)</th>
                  <th scope="col" className="px-2 py-1.5 text-right font-medium">Serviço (NFS-e)</th>
                  <th scope="col" className="px-2 py-1.5 text-left font-medium">Informado por</th>
                  <th scope="col"><span className="sr-only">Ações</span></th>
                </tr>
              </thead>
              <tbody>
                {linhas.map((l, i) => (
                  <tr key={l.competencia} className="border-b border-border last:border-0">
                    <td className="py-1.5 pr-2 tabular-nums">
                      {mes(l.competencia)} {i === 0 && <Badge variant="secondary">mais nova</Badge>}
                    </td>
                    <td className="px-2 py-1.5 text-right tabular-nums">{pct(l.mercadoria)}</td>
                    <td className="px-2 py-1.5 text-right tabular-nums">{pct(l.servico)}</td>
                    <td className="px-2 py-1.5 text-muted-foreground">{l.por ?? '—'}</td>
                    <td className="py-1.5 text-right">
                      <Button type="button" variant="ghost" size="sm" aria-label={`Corrigir ${mes(l.competencia)}`} onClick={() => corrigir(l)}>Corrigir</Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <form onSubmit={salvar}>
          <Inline gap={3} align="end" wrap>
            <div>
              <Label htmlFor="das_competencia" className="text-xs">Competência</Label>
              <Input id="das_competencia" type="month" required value={form.data.competencia} disabled={form.data.corrigir}
                onChange={(e) => form.setData('competencia', e.target.value)} />
            </div>
            <div>
              <Label htmlFor="das_mercadoria" className="text-xs">Mercadoria (%)</Label>
              <Input id="das_mercadoria" inputMode="decimal" maxLength={7} className="w-28" placeholder="8,00" value={form.data.mercadoria}
                onChange={(e) => form.setData('mercadoria', e.target.value)} />
            </div>
            <div>
              <Label htmlFor="das_servico" className="text-xs">Serviço (%)</Label>
              <Input id="das_servico" inputMode="decimal" maxLength={7} className="w-28" placeholder="12,00" value={form.data.servico}
                onChange={(e) => form.setData('servico', e.target.value)} />
            </div>
            <Button type="submit" variant="cowork-primary" disabled={form.processing || !(form.data.mercadoria.trim() || form.data.servico.trim())}>
              {form.data.corrigir ? `Corrigir ${mes(form.data.competencia)}` : 'Adicionar competência'}
            </Button>
            {form.data.corrigir && <Button type="button" variant="ghost" onClick={limpar}>Cancelar</Button>}
          </Inline>
        </form>
        {erro && <small role="alert" className="text-destructive">{erro}</small>}
        <p className="text-xs text-muted-foreground">
          Sem venda de um dos dois no mês, deixe vazio.
          {conferencia && ` Para conferir a de mercadoria: pelo Anexo ${conferencia.anexo} e pela receita de 12 meses informada acima, daria ${pct(conferencia.aliquota)}. Vale o número da DAS.`}
        </p>
      </Stack>
    </section>
  );
}
