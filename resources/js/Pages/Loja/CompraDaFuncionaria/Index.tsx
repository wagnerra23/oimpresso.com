// Loja/CompraDaFuncionaria — Compra da funcionária (/loja/compra-da-funcionaria). Chave `compra_da_funcionaria` (UC-VLOJ-363 a 367).
// O preço dela vem do servidor (o menor entre o desconto dela e a promoção). "Na folha" vira a linha "Compras na loja".
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { novaChave } from '@/Pages/Sells/Consignacao/_components/consignacao';
import RegrasDela from './_components/RegrasDela';

export interface Funcionaria { user_id: number; nome: string; contact_id: number; desconto_pct: number; limite: number; deve: number; livre: number }
interface Peca { variation_id: number; nome: string; sku: string; estoque: number | null; cheio: number; preco: number }
export interface CompraProps { funcionarias: Funcionaria[]; usuarios: { id: number; nome: string }[]; lojas: Record<string, string>; formas: Record<string, string>; podeDefinir: boolean }
const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const pct = (v: number) => `${v.toLocaleString('pt-BR')}%`;

export default function CompraDaFuncionaria(p: CompraProps) {
  const [quem, setQuem] = useState(String(p.funcionarias[0]?.user_id ?? ''));
  const [loja, setLoja] = useState(Object.keys(p.lojas)[0] ?? '');
  const [forma, setForma] = useState('folha');
  const [busca, setBusca] = useState('');
  const [achadas, setAchadas] = useState<Peca[]>([]);
  const [itens, setItens] = useState<(Peca & { quantidade: number })[]>([]);
  const [chave, setChave] = useState(novaChave);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const ela = p.funcionarias.find((f) => String(f.user_id) === quem);
  const total = itens.reduce((s, i) => s + Math.round(i.quantidade * i.preco * 100), 0) / 100;
  const passa = forma === 'folha' && ela !== undefined && total > ela.livre;

  useEffect(() => {
    if (!quem || busca.trim().length < 2) { setAchadas([]); return undefined; }
    const corta = new AbortController();
    const t = window.setTimeout(() => {
      fetch(`/loja/compra-da-funcionaria/pecas?user_id=${quem}&local=${loja}&q=${encodeURIComponent(busca.trim())}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: corta.signal })
        .then((r) => (r.ok ? r.json() : { pecas: [] })).then((j: { pecas: Peca[] }) => setAchadas(j.pecas)).catch(() => undefined);
    }, 250);
    return () => { window.clearTimeout(t); corta.abort(); };
  }, [busca, quem, loja]);

  const incluir = (a: Peca) => { setItens((l) => (l.some((i) => i.variation_id === a.variation_id) ? l.map((i) => (i.variation_id === a.variation_id ? { ...i, quantidade: i.quantidade + 1 } : i)) : [...l, { ...a, quantidade: 1 }])); setBusca(''); };
  async function comprar() {
    setOcupado(true);
    const r = await enviarJson<{ venda_id: number; total: number }>('/loja/compra-da-funcionaria', { user_id: Number(quem), location_id: Number(loja), forma, chave, itens: itens.map((i) => ({ variation_id: i.variation_id, quantidade: i.quantidade })) });
    setOcupado(false);
    if (!r.ok) { setAviso({ ok: false, texto: Object.values(r.erros)[0] ?? '' }); return; }
    setItens([]); setChave(novaChave());
    setAviso({ ok: true, texto: `Compra de ${brl(r.dados.total)} registrada${forma === 'folha' ? ' para descontar na folha' : ''}.` });
    router.reload({ only: ['funcionarias'] });
  }
  const trocar = (v: string, set: (x: string) => void) => { set(v); setItens([]); setAviso(null); }; // o preço é dela e da loja

  return (
    <>
      <Head title="Compra da funcionária" />
      <PageHeader title="Compra da funcionária" subtitle="Com o desconto dela, dentro do limite, paga na hora ou descontada na folha." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {p.funcionarias.length === 0
          ? <EmptyState icon="users" title="Nenhuma funcionária com desconto" description={p.podeDefinir ? 'Defina o desconto e o limite abaixo.' : 'Peça para a gerente definir o desconto e o limite.'} />
          : (
            <Card>
              <CardHeader><CardTitle className="text-base">Nova compra</CardTitle></CardHeader>
              <CardContent>
                <Stack gap={3} align="stretch">
                  <Grid fit="sm" gap={3}>
                    <Stack gap={1} align="stretch"><Label htmlFor="cf-quem">Funcionária</Label>
                      <Select value={quem} onValueChange={(v) => trocar(v, setQuem)}><SelectTrigger id="cf-quem"><SelectValue /></SelectTrigger><SelectContent>{p.funcionarias.map((f) => <SelectItem key={f.user_id} value={String(f.user_id)}>{f.nome}</SelectItem>)}</SelectContent></Select></Stack>
                    {Object.keys(p.lojas).length > 1 && <Stack gap={1} align="stretch"><Label htmlFor="cf-loja">Loja</Label>
                      <Select value={loja} onValueChange={(v) => trocar(v, setLoja)}><SelectTrigger id="cf-loja"><SelectValue /></SelectTrigger><SelectContent>{Object.entries(p.lojas).map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent></Select></Stack>}
                    <Stack gap={1} align="stretch"><Label htmlFor="cf-forma">Pagamento</Label>
                      <Select value={forma} onValueChange={setForma}><SelectTrigger id="cf-forma"><SelectValue /></SelectTrigger><SelectContent>{Object.entries(p.formas).map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent></Select></Stack>
                  </Grid>
                  {ela && <p className="text-sm text-muted-foreground">Desconto de {pct(ela.desconto_pct)} · limite {brl(ela.limite)} · já deve {brl(ela.deve)} · livre {brl(ela.livre)}</p>}
                  <Input type="search" aria-label="Peça" autoComplete="off" placeholder="Leia a etiqueta ou digite o nome" value={busca} onChange={(e) => setBusca(e.target.value)}
                    onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); const a = achadas.find((x) => x.sku.toLowerCase() === busca.trim().toLowerCase()) ?? (achadas.length === 1 ? achadas[0] : undefined); if (a) incluir(a); } }} />
                  {achadas.length > 0 && (
                    <ul className="max-h-48 overflow-y-auto rounded-md border border-border" aria-label="Peças encontradas">
                      {achadas.map((a) => <li key={a.variation_id}><button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted" onClick={() => incluir(a)}>{a.nome} · {brl(a.preco)}{a.preco < a.cheio ? ` (de ${brl(a.cheio)})` : ''}{a.estoque !== null ? ` · ${a.estoque} na loja` : ''}</button></li>)}
                    </ul>
                  )}
                  {itens.map((i) => (
                    <Inline key={i.variation_id} gap={2} justify="between" wrap className="border-b border-border pb-2">
                      <span className="text-sm">{i.nome} · {brl(i.preco)}</span>
                      <Inline gap={2}><NumericInputPtBR className="w-20! text-right" precision={0} aria-label={`Quantidade de ${i.nome}`} value={i.quantidade} onChange={(q) => setItens((l) => l.map((x) => (x.variation_id === i.variation_id ? { ...x, quantidade: q } : x)))} />
                        <Button type="button" size="sm" variant="ghost" onClick={() => setItens((l) => l.filter((x) => x.variation_id !== i.variation_id))}>Tirar</Button></Inline>
                    </Inline>
                  ))}
                  {passa && <p role="alert" className="text-sm text-destructive">Passa do limite dela em {brl(Math.round((total - (ela?.livre ?? 0)) * 100) / 100)}.</p>}
                  {aviso && <p role={aviso.ok ? 'status' : 'alert'} className={`text-sm ${aviso.ok ? 'text-foreground' : 'text-destructive'}`}>{aviso.texto}</p>}
                  <Inline gap={3} justify="between" wrap><strong>Total {brl(total)}</strong>
                    <Button type="button" disabled={ocupado || itens.length === 0 || passa || itens.some((i) => i.quantidade <= 0)} onClick={() => void comprar()}>Registrar compra</Button></Inline>
                </Stack>
              </CardContent>
            </Card>
          )}
        {p.podeDefinir && <RegrasDela usuarios={p.usuarios} funcionarias={p.funcionarias} onSalvo={() => router.reload({ only: ['funcionarias'] })} />}
      </Stack>
    </>
  );
}

CompraDaFuncionaria.layout = (page: ReactNode) => <AppShellV2 title="Compra da funcionária" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Compra da funcionária' }]}>{page}</AppShellV2>;
