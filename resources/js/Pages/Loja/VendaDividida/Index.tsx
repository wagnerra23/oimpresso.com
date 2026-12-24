// Loja/VendaDividida — Vendas divididas (/loja/vendas-divididas). Chave `venda_dividida` (UC-VLOJ-425 a 428).
// Quem vendeu o quê no mês, inclusive em outra loja, e a divisão da venda entre vendedoras.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { brl, dia, primeiroErro, qtd } from '../_shared/texto';

interface Parte { id: number; nome: string; pct: number }
interface Venda { id: number; numero: string; data: string; total: number; loja: string; cliente: string | null; dividida: boolean; vendedoras: Parte[] }
export interface VendaDivididaProps {
  mes: string; busca: string; cortou: boolean; pessoas: { id: number; nome: string }[]; vendas: Venda[];
  vendedoras: { id: number; nome: string; vendido: number; em_outra_loja: number; divididas: number }[];
}
type Linha = { id: string; pct: number };

/** O que falta para as partes fecharem 100%; zero = pode gravar. */
export const faltaNaDivisao = (partes: Linha[]) => Math.round((100 - partes.reduce((s, p) => s + p.pct, 0)) * 100) / 100;

export default function VendaDividida({ mes, busca, cortou, pessoas, vendas, vendedoras }: VendaDivididaProps) {
  const [q, setQ] = useState(busca);
  const [aberta, setAberta] = useState<Venda | null>(null);
  const [partes, setPartes] = useState<Linha[]>([]);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const ir = (dados: Record<string, string>) => router.get('/loja/vendas-divididas', { mes, ...(q.trim() ? { q: q.trim() } : {}), ...dados });
  const falta = faltaNaDivisao(partes);
  const repetida = new Set(partes.map((p) => p.id)).size !== partes.length;

  function abrir(v: Venda) {
    const atuais = v.vendedoras.map((p) => ({ id: String(p.id), pct: p.pct }));
    setErro(''); setAberta(v);
    setPartes(v.dividida ? atuais : [{ id: atuais[0]?.id ?? '', pct: 50 }, { id: '', pct: 50 }]);
  }
  async function gravar() {
    if (!aberta) return;
    setOcupado(true); setErro('');
    const r = await enviarJson(`/loja/vendas-divididas/${aberta.id}`, { partes: partes.map((p) => ({ id: Number(p.id), pct: p.pct })) });
    setOcupado(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    setAberta(null); router.reload({ only: ['vendas', 'vendedoras'] });
  }
  const mudar = (i: number, p: Partial<Linha>) => setPartes(partes.map((x, n) => (n === i ? { ...x, ...p } : x)));

  return (
    <>
      <Head title="Vendas divididas" />
      <PageHeader title="Vendas divididas" subtitle="Quanto cada vendedora vendeu no mês, aqui e em outra loja, e a venda feita por duas."
        actions={<Input type="month" aria-label="Mês" className="w-40" value={mes} onChange={(e) => { if (e.target.value) ir({ mes: e.target.value }); }} />} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {vendedoras.length > 0 && (
          <Card>
            <CardHeader><CardTitle className="text-base">Vendido no mês, por vendedora</CardTitle></CardHeader>
            <CardContent>
              <ul className="divide-y divide-border">
                {vendedoras.map((v) => (
                  <li key={v.id} className="py-2 text-sm">
                    <Inline gap={3} justify="between" wrap>
                      <span className="font-medium">{v.nome}</span>
                      <span className="tabular-nums">{brl(v.vendido)}{v.em_outra_loja > 0 ? `, sendo ${brl(v.em_outra_loja)} em outra loja` : ''}{v.divididas > 0 ? ` (${v.divididas} divididas)` : ''}</span>
                    </Inline>
                  </li>
                ))}
              </ul>
              <p className="mt-2 text-xs text-muted-foreground">Antes de descontar devolução. A comissão da folha e o painel de metas usam esta mesma divisão.</p>
            </CardContent>
          </Card>
        )}
        <Card>
          <CardHeader>
            <Inline gap={3} justify="between" wrap>
              <CardTitle className="text-base">Vendas do mês</CardTitle>
              <form onSubmit={(e) => { e.preventDefault(); ir(q.trim() ? {} : { q: '' }); }}><Input type="search" aria-label="Número da venda" placeholder="Número da venda" value={q} onChange={(e) => setQ(e.target.value)} /></form>
            </Inline>
          </CardHeader>
          <CardContent>
            {vendas.length === 0
              ? <EmptyState icon="users" title="Nenhuma venda" description="Mude o mês ou o número procurado." />
              : (
                <ul className="divide-y divide-border">
                  {vendas.map((v) => (
                    <li key={v.id} className="py-3">
                      <Inline gap={3} justify="between" wrap>
                        <Stack gap={0} align="start">
                          <Inline gap={2} wrap><span className="font-medium">Venda {v.numero}</span>{v.dividida && <Badge variant="neutral">Dividida</Badge>}</Inline>
                          <span className="text-xs text-muted-foreground">
                            {v.loja}, {dia(v.data)}{v.cliente ? `, ${v.cliente}` : ''}. {v.vendedoras.length === 0 ? 'Sem vendedora' : v.vendedoras.map((p) => (v.dividida ? `${p.nome} ${qtd(p.pct)}%` : p.nome)).join(' e ')}
                          </span>
                        </Stack>
                        <Inline gap={3}>
                          <span className="text-sm tabular-nums">{brl(v.total)}</span>
                          <Button size="sm" variant="outline" aria-label={`Dividir a venda ${v.numero}`} onClick={() => abrir(v)}>{v.dividida ? 'Mudar' : 'Dividir'}</Button>
                        </Inline>
                      </Inline>
                    </li>
                  ))}
                </ul>
              )}
            {cortou && <p className="mt-2 text-xs text-muted-foreground">Mostrando as 100 últimas. Procure pelo número para achar as outras.</p>}
          </CardContent>
        </Card>
      </Stack>

      <Sheet open={aberta !== null} onOpenChange={(a) => { if (!a) setAberta(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>Dividir a venda {aberta?.numero}</SheetTitle>
            <SheetDescription>{aberta ? `${brl(aberta.total)}, ${aberta.loja}. A comissão segue a parte de cada uma.` : ''}</SheetDescription>
          </SheetHeader>
          {aberta && (
            <Stack gap={3} align="stretch" className="px-4">
              {partes.map((p, i) => (
                <Inline key={i} gap={2}>
                  <Select value={p.id} onValueChange={(id) => mudar(i, { id })}>
                    <SelectTrigger aria-label={`Vendedora ${i + 1}`} className="min-w-0 flex-1"><SelectValue placeholder="Escolha a vendedora" /></SelectTrigger>
                    <SelectContent>{pessoas.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>)}</SelectContent>
                  </Select>
                  <NumericInputPtBR aria-label={`Parte ${i + 1} em %`} className="w-20" precision={2} value={p.pct} onChange={(pct) => setPartes(partes.map((x, n) => (n === i ? { ...x, pct } : partes.length === 2 ? { ...x, pct: Math.max(0, Math.round((100 - pct) * 100) / 100) } : x)))} />
                  <span className="text-sm">%</span>
                  {partes.length > 1 && <Button size="sm" variant="ghost" aria-label={`Tirar a vendedora ${i + 1}`} onClick={() => { const r = partes.filter((_, n) => n !== i); setPartes(r.length === 1 ? [{ ...r[0]!, pct: 100 }] : r); }}>Tirar</Button>}
                </Inline>
              ))}
              {partes.length < 4 && <Button size="sm" variant="outline" onClick={() => setPartes([...partes, { id: '', pct: Math.max(0, falta) }])}>Mais uma vendedora</Button>}
              <p role="status" className="text-sm">{repetida ? 'A mesma pessoa está duas vezes.' : falta === 0 ? partes.map((p) => brl(Math.round(aberta.total * p.pct) / 100)).join(' + ') : falta > 0 ? `Faltam ${qtd(falta)}%.` : `Passou ${qtd(-falta)}%.`}</p>
              {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setAberta(null)}>Voltar</Button>
            <Button disabled={ocupado || falta !== 0 || repetida || partes.some((p) => !p.id || p.pct <= 0)} onClick={() => void gravar()}>{ocupado ? 'Gravando…' : 'Gravar divisão'}</Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}

VendaDividida.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
