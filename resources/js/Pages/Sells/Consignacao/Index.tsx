// Sells/Consignacao/Index — Vendas › Consignações (/vendas/consignacoes). Roteiro Devolução V3.2, onda 8.
// Remessas ao revendedor (CS-0001…): o estoque da loja baixa na remessa e a lista mostra o que está em
// poder de cada revendedor (decisão do Luiz, 2026-12-14). Abas por estado, 4 KPIs, gaveta com os itens
// (saiu · já acertado · em poder) e os acertos (AC-0001…), "Nova remessa" e "Fazer acerto".
// Atrás de VENDAS_CONSIGNACAO (desligada: a rota responde 404).
// REGRA MESTRE: a tela só lê e envia; quem mexe em estoque e valor é o ConsignacaoDaVenda.
// Refs: Index.charter.md · Index.casos.md (UC-CONS-*) · ADR 0465 · ADR 0093

import { useEffect, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { toast } from 'sonner';
import { Trash2 } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Checkbox } from '@/Components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { buscar, enviar, fmtBRL, ESTADOS } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import {
  ESTADOS_REMESSA,
  NAV_VENDAS,
  fmtQtdC,
  lerNumero,
  type DetalheRemessa,
  type Local,
  type RemessaLinha,
} from './_components/consignacao';

interface Aba {
  estado: string;
  rotulo: string;
  n: number;
}

interface Props {
  filtros: { estado: string; q: string };
  abas: Aba[];
  kpis: { abertas: number; revendedores: number; unidades_em_poder: number; valor_em_poder: number; acertado_mes: number };
  remessas: PaginatorShape<RemessaLinha>;
  detalhe: DetalheRemessa | null;
  locais: Local[];
  permissions: { criar: boolean; cancelar: boolean };
}

interface ProdutoAchado {
  variation_id: number;
  nome: string;
  sku: string;
  unidade: string;
  estoque: number | null;
  preco: number;
}

interface Revendedor {
  id: number;
  nome: string;
  cidade: string | null;
}

interface ItemNovo {
  variation_id: number;
  nome: string;
  estoque: number | null;
  quantidade: string;
  preco: string;
}

const estadoBadge = (estado: string) => {
  const e = ESTADOS_REMESSA[estado] ?? { rotulo: estado, tom: 'outline' as const };
  return (
    <Badge variant={e.tom} dot>
      {e.rotulo}
    </Badge>
  );
};

const colunas: ColumnDef<RemessaLinha>[] = [
  { accessorKey: 'numero', header: 'Remessa', meta: { mono: true }, cell: ({ row }) => <strong>{row.original.numero}</strong> },
  {
    accessorKey: 'revendedor',
    header: 'Revendedor',
    cell: ({ row }) => (
      <Stack gap={0} className="min-w-0">
        <strong className="break-words font-semibold">{row.original.revendedor}</strong>
        {row.original.rota && <span className="text-xs text-muted-foreground">{row.original.rota}</span>}
      </Stack>
    ),
  },
  { accessorKey: 'saida_em', header: 'Saída', meta: { mono: true }, cell: ({ row }) => fmtData(row.original.saida_em) },
  {
    id: 'documento',
    header: 'Documento',
    cell: ({ row }) => (row.original.com_nota ? <span>NF-e de remessa (a emitir)</span> : <Badge variant="outline">Sem nota</Badge>),
  },
  { accessorKey: 'saiu', header: 'Saiu', meta: { align: 'right', mono: true }, cell: ({ row }) => fmtQtdC(row.original.saiu) },
  { accessorKey: 'em_poder', header: 'Em poder', meta: { align: 'right', mono: true }, cell: ({ row }) => <strong>{fmtQtdC(row.original.em_poder)}</strong> },
  { accessorKey: 'valor_em_poder', header: 'Valor em poder', meta: { align: 'right', mono: true }, cell: ({ row }) => fmtBRL(row.original.valor_em_poder) },
  { accessorKey: 'acertos', header: 'Acertos', meta: { align: 'right', mono: true }, cell: ({ row }) => row.original.acertos || '—' },
  { accessorKey: 'estado', header: 'Estado', cell: ({ row }) => estadoBadge(row.original.estado) },
];

// ──────────────────────────────────────────────────────────────
// GAVETA — itens e acertos da remessa
// ──────────────────────────────────────────────────────────────
function Gaveta({ detalhe, permissions, onFechar }: { detalhe: DetalheRemessa | null; permissions: Props['permissions']; onFechar: () => void }) {
  const [cancelando, setCancelando] = useState<number | null>(null);
  const [motivo, setMotivo] = useState('');
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    setCancelando(null);
    setMotivo('');
  }, [detalhe?.remessa.id]);

  const recarregar = () => router.reload({ only: ['detalhe', 'remessas', 'kpis', 'abas'] });

  const cancelarAcerto = async (id: number) => {
    setEnviando(true);
    const r = await enviar(`/vendas/consignacoes/acertos/${id}/cancelar`, 'POST', { motivo });
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success('Acerto cancelado. O que ele acertou voltou a ficar com o revendedor.');
    setCancelando(null);
    setMotivo('');
    recarregar();
  };

  const cancelarRemessa = async (id: number) => {
    setEnviando(true);
    const r = await enviar(`/vendas/consignacoes/${id}/cancelar`, 'POST');
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success('Remessa cancelada. A mercadoria voltou ao estoque.');
    recarregar();
  };

  const r = detalhe?.remessa;
  return (
    <Sheet open={detalhe !== null} onOpenChange={(aberto) => !aberto && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl" data-contract="gaveta">
        {detalhe && r && (
          <>
            <SheetHeader>
              <Inline gap={2} align="center">
                <SheetTitle className="font-mono">{r.numero}</SheetTitle>
                {estadoBadge(r.estado)}
              </Inline>
              <SheetDescription>
                {r.revendedor}
                {r.rota ? ` · ${r.rota}` : ''} · saiu em {fmtData(r.saida_em)} de {r.local}
              </SheetDescription>
            </SheetHeader>

            <Stack gap={4} className="mt-4">
              <p className="text-sm text-muted-foreground" data-contract="documento">
                {r.com_nota
                  ? 'Remessa com NF-e de remessa em consignação (5.917): a nota sai na próxima etapa, depois do contador.'
                  : 'Remessa sem nota: o revendedor leva a mercadoria sem documento fiscal.'}
              </p>

              <div data-contract="itens">
                <h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Itens</h3>
                <table className="w-full text-[12.5px]">
                  <thead className="text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)]">
                    <tr>
                      <th className="py-1 text-left">Produto</th>
                      <th className="py-1 text-right">Saiu</th>
                      <th className="py-1 text-right">Já acertado</th>
                      <th className="py-1 text-right">Em poder</th>
                    </tr>
                  </thead>
                  <tbody>
                    {detalhe.itens.map((i) => (
                      <tr key={i.id} className="border-t border-[var(--border-2)]">
                        <td className="py-1.5">
                          <b className="font-semibold">{i.produto}</b>
                          <span className="block text-xs text-muted-foreground">
                            {i.sku} · {fmtBRL(i.preco)} /{i.unidade}
                          </span>
                        </td>
                        <td className="py-1.5 text-right font-mono">{fmtQtdC(i.saiu)}</td>
                        <td className="py-1.5 text-right font-mono">{i.vendido || i.devolvido ? fmtQtdC(i.vendido + i.devolvido) : '—'}</td>
                        <td className="py-1.5 text-right font-mono font-semibold">{fmtQtdC(i.em_poder)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <div data-contract="acertos">
                <h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Acertos</h3>
                {detalhe.acertos.length === 0 ? (
                  <p className="text-sm text-muted-foreground">Nenhum acerto ainda.</p>
                ) : (
                  <Stack gap={2}>
                    {detalhe.acertos.map((a) => {
                      const e = ESTADOS[a.estado] ?? { rotulo: a.estado, tom: 'outline' as const };
                      return (
                        <div key={a.id} className="rounded-md border border-[var(--border)] p-3 text-sm">
                          <Inline justify="between" align="center" gap={2}>
                            <Inline gap={2} align="center">
                              <strong className="font-mono">{a.numero}</strong>
                              <Badge variant={e.tom}>{e.rotulo}</Badge>
                            </Inline>
                            <span className="font-mono">{fmtBRL(a.valor)}</span>
                          </Inline>
                          <p className="mt-1 text-muted-foreground">
                            {fmtData(a.data)} · {fmtQtdC(a.vendeu)} vendidas · {fmtQtdC(a.voltou)} voltaram
                            {a.forma ? ` · ${a.forma}` : ''} · {a.documento}
                          </p>
                          {a.venda_id && (
                            <Link href={`/sells/${a.venda_id}`} className="text-[var(--accent)] underline-offset-2 hover:underline">
                              Venda {a.venda_numero}
                            </Link>
                          )}
                          {permissions.cancelar && a.estado !== 'cancelada' && (
                            cancelando === a.id ? (
                              <Stack gap={2} className="mt-2">
                                <Label htmlFor={`motivo-${a.id}`}>Motivo do cancelamento</Label>
                                <Textarea id={`motivo-${a.id}`} value={motivo} onChange={(ev) => setMotivo(ev.target.value)} rows={2} />
                                <Inline gap={2}>
                                  <Button type="button" variant="destructive" size="sm" disabled={enviando || motivo.trim().length < 3} onClick={() => cancelarAcerto(a.id)}>
                                    Confirmar cancelamento
                                  </Button>
                                  <Button type="button" variant="ghost" size="sm" onClick={() => setCancelando(null)}>
                                    Voltar
                                  </Button>
                                </Inline>
                              </Stack>
                            ) : (
                              <Button type="button" variant="outline" size="sm" className="mt-2" onClick={() => setCancelando(a.id)}>
                                Cancelar acerto
                              </Button>
                            )
                          )}
                        </div>
                      );
                    })}
                  </Stack>
                )}
              </div>
            </Stack>

            <SheetFooter data-contract="acoes" className="mt-6 gap-2">
              {permissions.cancelar && r.pode_cancelar && (
                <Button type="button" variant="outline" disabled={enviando} onClick={() => cancelarRemessa(r.id)}>
                  Cancelar remessa
                </Button>
              )}
              {permissions.criar && r.estado === 'aberta' && (
                <Button asChild>
                  <Link href={`/vendas/consignacoes/${r.id}/acerto`}>Fazer acerto</Link>
                </Button>
              )}
            </SheetFooter>
          </>
        )}
      </SheetContent>
    </Sheet>
  );
}

// ──────────────────────────────────────────────────────────────
// NOVA REMESSA
// ──────────────────────────────────────────────────────────────
function NovaRemessa({ aberta, locais, onFechar }: { aberta: boolean; locais: Local[]; onFechar: () => void }) {
  const [local, setLocal] = useState<string>(locais[0] ? String(locais[0].id) : '');
  const [buscaRev, setBuscaRev] = useState('');
  const [revendedores, setRevendedores] = useState<Revendedor[]>([]);
  const [revendedor, setRevendedor] = useState<Revendedor | null>(null);
  const [rota, setRota] = useState('');
  const [comNota, setComNota] = useState(false);
  const [observacao, setObservacao] = useState('');
  const [buscaProd, setBuscaProd] = useState('');
  const [produtos, setProdutos] = useState<ProdutoAchado[]>([]);
  const [itens, setItens] = useState<ItemNovo[]>([]);
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    if (!aberta) return;
    const t = setTimeout(async () => {
      const r = await buscar<{ revendedores: Revendedor[] }>(`/vendas/consignacoes/revendedores?q=${encodeURIComponent(buscaRev)}`);
      setRevendedores(r.dados?.revendedores ?? []);
    }, 250);
    return () => clearTimeout(t);
  }, [buscaRev, aberta]);

  useEffect(() => {
    if (!aberta || !local) return;
    const t = setTimeout(async () => {
      const r = await buscar<{ produtos: ProdutoAchado[] }>(`/vendas/consignacoes/produtos?local=${local}&q=${encodeURIComponent(buscaProd)}`);
      setProdutos(r.dados?.produtos ?? []);
    }, 250);
    return () => clearTimeout(t);
  }, [buscaProd, local, aberta]);

  const incluir = (p: ProdutoAchado) => {
    if (itens.some((i) => i.variation_id === p.variation_id)) {
      toast.info(`${p.nome} já está na remessa.`);
      return;
    }
    setItens((a) => [...a, { variation_id: p.variation_id, nome: p.nome, estoque: p.estoque, quantidade: '1', preco: String(p.preco).replace('.', ',') }]);
  };

  const total = itens.reduce((s, i) => s + lerNumero(i.quantidade) * lerNumero(i.preco), 0);
  const unidades = itens.reduce((s, i) => s + lerNumero(i.quantidade), 0);
  const pronto = revendedor !== null && local !== '' && itens.length > 0 && itens.every((i) => lerNumero(i.quantidade) > 0);

  const salvar = async () => {
    if (!revendedor) return;
    setEnviando(true);
    const r = await enviar<{ remessa: { id: number; numero: string } }>('/vendas/consignacoes', 'POST', {
      contact_id: revendedor.id,
      location_id: Number(local),
      rota: rota || null,
      com_nota: comNota,
      observacao: observacao || null,
      itens: itens.map((i) => ({ variation_id: i.variation_id, quantidade: lerNumero(i.quantidade), preco_unitario: lerNumero(i.preco) })),
    });
    setEnviando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(`Remessa ${r.dados.remessa.numero} criada. ${fmtQtdC(unidades)} un saíram do estoque e estão com ${revendedor.nome}.`);
    setItens([]);
    setRevendedor(null);
    setRota('');
    setObservacao('');
    setComNota(false);
    onFechar();
    router.get('/vendas/consignacoes', { ver: r.dados.remessa.id }, { preserveScroll: true });
  };

  return (
    <Sheet open={aberta} onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl" data-contract="nova-remessa">
        <SheetHeader>
          <SheetTitle>Nova remessa em consignação</SheetTitle>
          <SheetDescription>A mercadoria sai do estoque da loja e fica em poder do revendedor até o acerto.</SheetDescription>
        </SheetHeader>

        <Stack gap={4} className="mt-4">
          <Grid gap={3} className="sm:grid-cols-2">
            <Stack gap={1}>
              <Label htmlFor="rev-busca">Revendedor</Label>
              {revendedor ? (
                <Inline justify="between" align="center" className="rounded-md border border-[var(--border)] px-3 py-2 text-sm">
                  <strong>{revendedor.nome}</strong>
                  <Button type="button" variant="ghost" size="sm" onClick={() => setRevendedor(null)}>
                    Trocar
                  </Button>
                </Inline>
              ) : (
                <>
                  <Input id="rev-busca" value={buscaRev} onChange={(e) => setBuscaRev(e.target.value)} placeholder="Nome ou código do cliente" />
                  <div className="max-h-40 overflow-y-auto rounded-md border border-[var(--border)]" role="listbox" aria-label="Revendedores">
                    {revendedores.map((c) => (
                      <button key={c.id} type="button" role="option" aria-selected={false} className="block w-full px-3 py-1.5 text-left text-sm hover:bg-primary/5" onClick={() => setRevendedor(c)}>
                        {c.nome}
                        {c.cidade ? <span className="text-muted-foreground"> · {c.cidade}</span> : null}
                      </button>
                    ))}
                    {revendedores.length === 0 && <p className="px-3 py-2 text-sm text-muted-foreground">Nenhum cliente com esse nome.</p>}
                  </div>
                </>
              )}
            </Stack>
            <Stack gap={3}>
              <Stack gap={1}>
                <Label>Sai do local</Label>
                <Select value={local} onValueChange={(v) => { setLocal(v); setItens([]); }}>
                  <SelectTrigger aria-label="Local de onde a mercadoria sai">
                    <SelectValue placeholder="Escolha o local" />
                  </SelectTrigger>
                  <SelectContent>
                    {locais.map((l) => (
                      <SelectItem key={l.id} value={String(l.id)}>
                        {l.nome}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="rota">Rota</Label>
                <Input id="rota" value={rota} onChange={(e) => setRota(e.target.value)} placeholder="Ex.: Rota Livre · Sul catarinense" maxLength={120} />
              </Stack>
            </Stack>
          </Grid>

          <Inline asChild align="start" className="text-sm">
            <label htmlFor="com-nota">
              <Checkbox id="com-nota" checked={comNota} onCheckedChange={(v) => setComNota(v === true)} />
              <span>
                Remessa com NF-e de remessa em consignação (5.917)
                <small className="block text-muted-foreground">Sem marcar, sai sem nota (padrão). Marcada, a nota sai na próxima etapa, depois do contador.</small>
              </span>
            </label>
          </Inline>

          <Stack gap={2} data-contract="itens-nova">
            <Label htmlFor="prod-busca">Itens</Label>
            <Input id="prod-busca" value={buscaProd} onChange={(e) => setBuscaProd(e.target.value)} placeholder="Produto ou código" />
            <div className="max-h-40 overflow-y-auto rounded-md border border-[var(--border)]" role="listbox" aria-label="Produtos do local">
              {produtos.map((p) => (
                <Inline asChild key={p.variation_id} justify="between" className="w-full px-3 py-1.5 text-left text-sm hover:bg-primary/5">
                <button type="button" role="option" aria-selected={false} onClick={() => incluir(p)}>
                  <span>
                    {p.nome} <span className="text-muted-foreground">{p.sku}</span>
                  </span>
                  <span className="font-mono text-muted-foreground">
                    {p.estoque === null ? 'sem estoque controlado' : `${fmtQtdC(p.estoque)} ${p.unidade}`} · {fmtBRL(p.preco)}
                  </span>
                </button>
                </Inline>
              ))}
            </div>

            {itens.length > 0 && (
              <table className="w-full text-[12.5px]">
                <thead className="text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)]">
                  <tr>
                    <th className="py-1 text-left">Produto</th>
                    <th className="py-1 text-right">Quantidade</th>
                    <th className="py-1 text-right">Preço combinado</th>
                    <th className="py-1 text-right">Total</th>
                    <th className="py-1"><span className="sr-only">Tirar</span></th>
                  </tr>
                </thead>
                <tbody>
                  {itens.map((i, n) => {
                    const falta = i.estoque !== null && lerNumero(i.quantidade) > i.estoque;
                    return (
                      <tr key={i.variation_id} className="border-t border-[var(--border-2)]">
                        <td className="py-1.5">
                          {i.nome}
                          {falta && <span className="block text-xs text-[var(--neg)]">Estoque no local: {fmtQtdC(i.estoque ?? 0)}</span>}
                        </td>
                        <td className="py-1.5 text-right">
                          <Input className="ml-auto h-8 w-24 text-right font-mono" inputMode="decimal" aria-label={`Quantidade de ${i.nome}`} aria-invalid={falta || undefined} value={i.quantidade}
                            onChange={(e) => setItens((a) => a.map((x, k) => (k === n ? { ...x, quantidade: e.target.value } : x)))} />
                        </td>
                        <td className="py-1.5 text-right">
                          <Input className="ml-auto h-8 w-28 text-right font-mono" inputMode="decimal" aria-label={`Preço de ${i.nome}`} value={i.preco}
                            onChange={(e) => setItens((a) => a.map((x, k) => (k === n ? { ...x, preco: e.target.value } : x)))} />
                        </td>
                        <td className="py-1.5 text-right font-mono">{fmtBRL(lerNumero(i.quantidade) * lerNumero(i.preco))}</td>
                        <td className="py-1.5 text-right">
                          <Button type="button" variant="ghost" size="icon" className="h-11 w-11" aria-label={`Tirar ${i.nome}`} onClick={() => setItens((a) => a.filter((_, k) => k !== n))}>
                            <Trash2 className="h-4 w-4" />
                          </Button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            )}
          </Stack>

          <Stack gap={1}>
            <Label htmlFor="obs-remessa">Observação</Label>
            <Textarea id="obs-remessa" rows={2} value={observacao} onChange={(e) => setObservacao(e.target.value)} />
          </Stack>
        </Stack>

        <SheetFooter className="mt-6 items-center gap-3">
          <span className="text-sm text-muted-foreground" data-contract="total-remessa">
            {fmtQtdC(unidades)} un · {fmtBRL(total)} pelo preço combinado
          </span>
          <Button type="button" disabled={!pronto || enviando} onClick={salvar}>
            Criar remessa
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

// ──────────────────────────────────────────────────────────────
// COMPONENTE
// ──────────────────────────────────────────────────────────────
export default function ConsignacaoIndex({ filtros, abas, kpis, remessas, detalhe, locais, permissions }: Props) {
  const [nova, setNova] = useState(false);

  const irPara = (params: Record<string, string | number | undefined>) =>
    router.get('/vendas/consignacoes', params, { preserveState: true, preserveScroll: true });
  const abrir = (id: number) =>
    router.get('/vendas/consignacoes', { estado: filtros.estado, q: filtros.q || undefined, ver: id }, { only: ['detalhe'], preserveState: true, preserveScroll: true });
  const fechar = () =>
    router.get('/vendas/consignacoes', { estado: filtros.estado, q: filtros.q || undefined }, { only: ['detalhe'], preserveState: true, preserveScroll: true });

  return (
    <>
      <Head title="Consignações" />

      <div data-contract="cabecalho">
        <PageHeader
          title="Consignações"
          subtitle={`${kpis.abertas} remessas abertas · ${fmtQtdC(kpis.unidades_em_poder)} un em poder de revendedores`}
          subnav={<SubNav items={NAV_VENDAS} ariaLabel="Vendas e telas vinculadas" />}
          actions={
            permissions.criar ? (
              <Button type="button" onClick={() => setNova(true)}>
                Nova remessa
              </Button>
            ) : undefined
          }
        />
      </div>

      <Grid data-contract="kpis" min="sm" gap={4} className="mt-4 px-6">
        <KpiCard label="Remessas abertas" value={kpis.abertas} description={`${kpis.revendedores} revendedores`} />
        <KpiCard label="Em poder" value={`${fmtQtdC(kpis.unidades_em_poder)} un`} description="com os revendedores" tone={kpis.unidades_em_poder > 0 ? 'warning' : 'default'} />
        <KpiCard label="Valor em poder" value={fmtBRL(kpis.valor_em_poder)} description="pelo preço combinado" />
        <KpiCard label="Acertado no mês" value={fmtBRL(kpis.acertado_mes)} description="vendido nos acertos" />
      </Grid>

      <Inline asChild wrap gap={1} align="end" className="mt-6 border-y border-[var(--border)] px-6">
        <nav aria-label="Filtrar por estado" data-contract="abas">
          {abas.map((a) => {
            const ativa = a.estado === filtros.estado;
            return (
              <button
                key={a.estado}
                type="button"
                aria-current={ativa ? 'page' : undefined}
                onClick={() => irPara({ estado: a.estado, q: filtros.q || undefined })}
                className={`-mb-px border-b-2 px-3 py-2 text-[13px] font-medium ${
                  ativa ? 'border-[var(--accent)] text-[var(--text)]' : 'border-transparent text-[var(--text-dim)] hover:text-[var(--text)]'
                }`}
              >
                {a.rotulo} <span className="ml-1 font-mono text-xs text-[var(--text-dim)]">{a.n}</span>
              </button>
            );
          })}
        </nav>
      </Inline>

      <div data-contract="lista" className="mt-4 px-6 pb-6">
        {remessas.data.length === 0 && !filtros.q ? (
          <EmptyState
            icon="package"
            title={filtros.estado === 'aberta' ? 'Nenhuma remessa aberta' : 'Nenhuma remessa neste estado'}
            description='Use "Nova remessa" para mandar mercadoria em consignação a um revendedor.'
          />
        ) : (
          <DataTable
            columns={colunas}
            data={remessas.data}
            pagination={remessas}
            endpoint="/vendas/consignacoes"
            filters={{ estado: filtros.estado }}
            initialSearch={filtros.q}
            searchPlaceholder="Número, revendedor ou rota"
            emptyMessage="Nada com essa busca. Confira o número ou o nome."
            caption="Remessas em consignação"
            rowKey={(l) => l.id}
            onRowClick={(l) => abrir(l.id)}
          />
        )}
      </div>

      <Gaveta detalhe={detalhe} permissions={permissions} onFechar={fechar} />
      <NovaRemessa aberta={nova} locais={locais} onFechar={() => setNova(false)} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ConsignacaoIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Consignações" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Consignações' }]}>{page}</AppShellV2>
);
