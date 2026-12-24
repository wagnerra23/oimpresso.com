// Loja/ForaDoPadrao — Fora do padrão (/loja/fora-do-padrao). Chave `fora_do_padrao` (UC-VLOJ-430 a 432).
// Desconto, cancelamento e devolução por vendedora e por loja, contra o resto da rede e contra o período anterior.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { brl, dia } from '../_shared/texto';

type Tipo = 'desconto' | 'cancelamento' | 'devolucao';
interface Medida { pct: number | null; rede: number | null; antes: number | null; casos: number; alerta: 'rede' | 'antes' | null }
interface Linha { id: number; nome: string; vendas: number; vendido: number; alertas: number; medidas: Record<Tipo, Medida> }
export interface ForaDoPadraoProps { de: string; ate: string; vezes: number; vendedoras: Linha[]; lojas: Linha[]; anterior: { de: string; ate: string } }
interface VendaDoCaso { id: number | null; numero: string; data: string; loja: string; valor: number; detalhe: string }

const TIPOS: [Tipo, string][] = [['desconto', 'Desconto'], ['cancelamento', 'Cancelamento'], ['devolucao', 'Devolução']];
const pct = (v: number | null) => (v === null ? 'sem base' : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`);

/** A frase do alerta: contra quem ela saiu do padrão. */
export function frase(nome: string, tipo: string, m: Medida): string {
  return m.alerta === 'rede'
    ? `${nome}: ${tipo.toLowerCase()} de ${pct(m.pct)}, contra ${pct(m.rede)} no resto da rede`
    : `${nome}: ${tipo.toLowerCase()} de ${pct(m.pct)}, contra ${pct(m.antes)} no período anterior`;
}

export default function ForaDoPadrao({ de, ate, vezes, vendedoras, lojas, anterior }: ForaDoPadraoProps) {
  const [aberto, setAberto] = useState<{ titulo: string; vendas: VendaDoCaso[] | null; erro: boolean } | null>(null);
  const ir = (dados: Record<string, string>) => router.get('/loja/fora-do-padrao', { de, ate, vezes: String(vezes), ...dados }, { preserveScroll: true });

  function abrir(l: Linha, eixo: 'quem' | 'loja', tipo: Tipo, nomeDoTipo: string) {
    const titulo = `${nomeDoTipo}: ${l.nome}`;
    setAberto({ titulo, vendas: null, erro: false });
    fetch(`/loja/fora-do-padrao/vendas?${new URLSearchParams({ de, ate, tipo, [eixo]: String(l.id) })}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? (r.json() as Promise<{ vendas: VendaDoCaso[] }>) : Promise.reject(new Error(String(r.status)))))
      .then((j) => setAberto({ titulo, vendas: j.vendas, erro: false }))
      .catch(() => setAberto({ titulo, vendas: [], erro: true }));
  }

  const alertas = [...vendedoras, ...lojas].flatMap((l) => TIPOS.filter(([t]) => l.medidas[t].alerta).map(([t, nome]) => frase(l.nome, nome, l.medidas[t])));
  const tabela = (titulo: string, eixo: 'quem' | 'loja', linhas: Linha[]) => (
    <Card>
      <CardHeader><CardTitle className="text-base">{titulo}</CardTitle></CardHeader>
      <CardContent>
        {linhas.length === 0 ? <EmptyState icon="search" title="Nenhuma venda no período" description="Mude as datas." /> : (
          <ul className="divide-y divide-border">
            {linhas.map((l) => (
              <li key={l.id} className="py-3">
                <Stack gap={2} align="stretch">
                  <Inline gap={2} justify="between" wrap>
                    <span className="font-medium">{l.nome}</span>
                    <span className="text-xs text-muted-foreground tabular-nums">{l.vendas} vendas, {brl(l.vendido)}</span>
                  </Inline>
                  <Inline gap={2} wrap>
                    {TIPOS.map(([t, nome]) => {
                      const m = l.medidas[t];
                      return (
                        <Button key={t} size="sm" variant="outline" disabled={m.casos === 0} aria-label={`Ver ${nome.toLowerCase()} de ${l.nome}`} onClick={() => abrir(l, eixo, t, nome)}>
                          <span className="tabular-nums">{nome} {pct(m.pct)}</span>
                          {m.alerta && <Badge variant="warning">fora do padrão</Badge>}
                        </Button>
                      );
                    })}
                  </Inline>
                </Stack>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );

  return (
    <>
      <Head title="Fora do padrão" />
      <PageHeader title="Fora do padrão" subtitle="Desconto, cancelamento e devolução muito acima do normal. É pista para conversar, não prova."
        actions={(
          <Inline gap={2} wrap>
            <Input type="date" aria-label="De" className="w-40" value={de} max={ate} onChange={(e) => { if (e.target.value) ir({ de: e.target.value }); }} />
            <Input type="date" aria-label="Até" className="w-40" value={ate} min={de} onChange={(e) => { if (e.target.value) ir({ ate: e.target.value }); }} />
            <Select value={String(vezes)} onValueChange={(v) => ir({ vezes: v })}>
              <SelectTrigger aria-label="Quando avisar"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="1.5">Avisar com 1,5 vez o normal</SelectItem>
                <SelectItem value="2">Avisar com o dobro do normal</SelectItem>
                <SelectItem value="3">Avisar com o triplo do normal</SelectItem>
              </SelectContent>
            </Select>
          </Inline>
        )} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Card>
          <CardHeader><CardTitle className="text-base">Alertas</CardTitle></CardHeader>
          <CardContent>
            {alertas.length === 0
              ? <p role="status" className="text-sm text-muted-foreground">Nada fora do padrão neste período.</p>
              : <ul role="alert" className="divide-y divide-border">{alertas.map((a) => <li key={a} className="py-2 text-sm">{a}</li>)}</ul>}
            <p className="mt-2 text-xs text-muted-foreground">Compara com o resto da rede e com {dia(anterior.de)} a {dia(anterior.ate)}. Só avisa com 3 casos ou mais. Leve e pague, cupom e promoção não contam como desconto da vendedora.</p>
          </CardContent>
        </Card>
        {tabela('Por vendedora', 'quem', vendedoras)}
        {lojas.length > 1 && tabela('Por loja', 'loja', lojas)}
      </Stack>

      <Sheet open={aberto !== null} onOpenChange={(a) => { if (!a) setAberto(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-lg">
          <SheetHeader>
            <SheetTitle>{aberto?.titulo}</SheetTitle>
            <SheetDescription>{dia(de)} a {dia(ate)}, do maior para o menor</SheetDescription>
          </SheetHeader>
          <Stack gap={2} align="stretch" className="px-4">
            {aberto?.erro && <p role="alert" className="text-sm text-destructive">Não deu para abrir as vendas. Tente de novo.</p>}
            {aberto && !aberto.vendas && <p role="status" className="text-sm">Abrindo…</p>}
            <ul className="divide-y divide-border">
              {aberto?.vendas?.map((v, i) => (
                <li key={i} className="py-2 text-sm">
                  <Inline gap={2} justify="between">
                    <Stack gap={0} align="start">
                      {v.id ? <a className="text-primary underline" href={`/sells/${v.id}`}>Venda {v.numero}</a> : <span>Venda {v.numero}</span>}
                      <span className="text-xs text-muted-foreground">{dia(v.data)}{v.loja ? `, ${v.loja}` : ''}. {v.detalhe}</span>
                    </Stack>
                    {v.id && <span className="tabular-nums">{brl(v.valor)}</span>}
                  </Inline>
                </li>
              ))}
            </ul>
          </Stack>
        </SheetContent>
      </Sheet>
    </>
  );
}

ForaDoPadrao.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
