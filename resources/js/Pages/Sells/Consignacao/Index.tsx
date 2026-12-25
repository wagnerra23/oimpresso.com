// Sells/Consignacao/Index — Vendas › Consignações (/vendas/consignacoes). Roteiro Devolução V3.2, onda 8.
// Remessas ao revendedor (CS-0001…): o estoque da loja baixa na remessa e a lista mostra o que está em
// poder de cada revendedor (decisão do Luiz, 2026-12-14). Abas por estado, 4 KPIs, gaveta com os itens
// (saiu · já acertado · em poder) e os acertos (AC-0001…), "Nova remessa" e "Fazer acerto".
// Atrás de VENDAS_CONSIGNACAO (desligada: a rota responde 404).
// A condicional da loja (/vendas/condicionais, UC-VLOJ-100 a 115) é esta mesma tela com `tipo=condicional`: textos de
// cliente, prazo, vencidas, vendedora, comprovante e lembrete. Sem `tipo`, nada muda.
// REGRA MESTRE: a tela só lê e envia; quem mexe em estoque e valor é o ConsignacaoDaVenda.
// Refs: Index.charter.md · Index.casos.md (UC-CONS-*) · ADR 0465 · ADR 0093

import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { toast } from 'sonner';
import { Copy, MessageCircle, Printer, Trash2 } from 'lucide-react';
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
import { linkWhatsApp } from '@/Lib/whatsapp';
import { buscar, enviar, fmtBRL, ESTADOS } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import NotasDaCondicional, { NotasVencendo, type CondicionalVencendo } from './_components/NotasDaCondicional';
import {
  ESTADOS_REMESSA,
  fmtQtdC,
  lerNumero,
  navDe,
  novaChave,
  textosDe,
  type DetalheRemessa,
  type Local,
  type RemessaLinha,
  type TextosDaRemessa,
  type TipoDaRemessa,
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
  /** Só na condicional. */
  tipo?: TipoDaRemessa;
  vencidas?: number;
  vendedoras?: Local[];
  prazo_padrao?: string;
  hoje?: string;
  /** Com a chave `nota_da_condicional`: o ICMS suspenso perto dos 60 dias (UC-VLOJ-654). */
  notasVencendo?: CondicionalVencendo[];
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

const PrazoDaCondicional = ({ ate, vencida }: { ate?: string | null; vencida?: boolean }) => (
  <Inline gap={2} align="center">
    <span className="font-mono">{ate ? fmtData(ate) : '—'}</span>
    {vencida && <Badge variant="danger">Vencida</Badge>}
  </Inline>
);

const colunasDe = (tx: TextosDaRemessa, condicional: boolean): ColumnDef<RemessaLinha>[] => [
  { accessorKey: 'numero', header: tx.documento, meta: { mono: true }, cell: ({ row }) => <strong>{row.original.numero}</strong> },
  {
    accessorKey: 'revendedor',
    header: tx.Quem,
    cell: ({ row }) => (
      <Stack gap={0} className="min-w-0">
        <strong className="break-words font-semibold">{row.original.revendedor}</strong>
        {row.original.rota && <span className="text-xs text-muted-foreground">{row.original.rota}</span>}
      </Stack>
    ),
  },
  { accessorKey: 'saida_em', header: 'Saída', meta: { mono: true }, cell: ({ row }) => fmtData(row.original.saida_em) },
  condicional
    ? { accessorKey: 'devolver_ate', header: 'Devolver até', cell: ({ row }) => <PrazoDaCondicional ate={row.original.devolver_ate} vencida={row.original.vencida} /> }
    : {
        id: 'documento',
        header: 'Documento',
        cell: ({ row }) => (row.original.com_nota ? <span>NF-e de remessa (a emitir)</span> : <Badge variant="outline">Sem nota</Badge>),
      },
  { accessorKey: 'saiu', header: 'Saiu', meta: { align: 'right', mono: true }, cell: ({ row }) => fmtQtdC(row.original.saiu) },
  { accessorKey: 'em_poder', header: condicional ? 'Fora' : 'Em poder', meta: { align: 'right', mono: true }, cell: ({ row }) => <strong>{fmtQtdC(row.original.em_poder)}</strong> },
  { accessorKey: 'valor_em_poder', header: condicional ? 'Valor fora' : 'Valor em poder', meta: { align: 'right', mono: true }, cell: ({ row }) => fmtBRL(row.original.valor_em_poder) },
  { accessorKey: 'acertos', header: 'Acertos', meta: { align: 'right', mono: true }, cell: ({ row }) => row.original.acertos || '—' },
  { accessorKey: 'estado', header: 'Estado', cell: ({ row }) => estadoBadge(row.original.estado) },
];

// ──────────────────────────────────────────────────────────────
// GAVETA — itens e acertos da remessa
// ──────────────────────────────────────────────────────────────
function Lembrete({ texto, celular }: { texto: string; celular?: string | null }) {
  const copiar = async () => {
    try {
      await navigator.clipboard.writeText(texto);
      toast.success('Lembrete copiado.');
    } catch {
      toast.error('Não deu para copiar. Selecione o texto e copie.');
    }
  };
  return (
    <Stack gap={2} data-contract="lembrete">
      <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Lembrete para o cliente</h3>
      <p className="whitespace-pre-line rounded-md border border-[var(--border)] p-3 text-sm">{texto}</p>
      <Inline gap={2} wrap>
        <Button type="button" variant="outline" size="sm" onClick={copiar}>
          <Copy className="mr-1 h-4 w-4" aria-hidden="true" /> Copiar
        </Button>
        <Button asChild variant="outline" size="sm">
          <a href={linkWhatsApp(celular, texto)} target="_blank" rel="noopener noreferrer">
            <MessageCircle className="mr-1 h-4 w-4" aria-hidden="true" /> Abrir no WhatsApp
          </a>
        </Button>
      </Inline>
      <p className="text-xs text-muted-foreground">Nada é enviado sozinho: quem manda é você.</p>
    </Stack>
  );
}

function Gaveta({ detalhe, permissions, tipo, onFechar }: { detalhe: DetalheRemessa | null; permissions: Props['permissions']; tipo?: TipoDaRemessa; onFechar: () => void }) {
  const tx = textosDe(tipo);
  const condicional = tipo === 'condicional';
  const [cancelando, setCancelando] = useState<number | null>(null);
  const [motivo, setMotivo] = useState('');
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    setCancelando(null);
    setMotivo('');
  }, [detalhe?.remessa.id]);

  const recarregar = () => router.reload({ only: ['detalhe', 'remessas', 'kpis', 'abas', 'notasVencendo'] });

  const cancelarAcerto = async (id: number) => {
    setEnviando(true);
    const r = await enviar(`${tx.base}/acertos/${id}/cancelar`, 'POST', { motivo });
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(`Acerto cancelado. O que ele acertou voltou a ficar com o ${tx.quem}.`);
    setCancelando(null);
    setMotivo('');
    recarregar();
  };

  const cancelarRemessa = async (id: number) => {
    setEnviando(true);
    const r = await enviar(`${tx.base}/${id}/cancelar`, 'POST');
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(`${tx.documento} cancelada. A mercadoria voltou ao estoque.`);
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
              {condicional ? (
                <Stack gap={1} className="text-sm" data-contract="prazo">
                  <Inline gap={2} align="center">
                    <span className="text-muted-foreground">Devolver até</span>
                    <PrazoDaCondicional ate={r.devolver_ate} vencida={r.vencida} />
                  </Inline>
                  {r.vendedora && <span className="text-muted-foreground">Atendimento: {r.vendedora}</span>}
                  {r.observacao && <span className="text-muted-foreground">{r.observacao}</span>}
                </Stack>
              ) : (
                <p className="text-sm text-muted-foreground" data-contract="documento">
                  {r.com_nota
                    ? 'Remessa com NF-e de remessa em consignação (5.917): a nota sai na próxima etapa, depois do contador.'
                    : 'Remessa sem nota: o revendedor leva a mercadoria sem documento fiscal.'}
                </p>
              )}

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
              {detalhe.fiscal && <NotasDaCondicional id={r.id} base={tx.base} fiscal={detalhe.fiscal} podePreparar={permissions.criar} pronto={recarregar} />}
              {r.lembrete && <Lembrete texto={r.lembrete} celular={r.celular} />}
            </Stack>

            <SheetFooter data-contract="acoes" className="mt-6 gap-2">
              {condicional && (
                <>
                  <Button asChild variant="outline">
                    <a href={`${tx.base}/${r.id}/comprovante?papel=80`} target="_blank" rel="noopener noreferrer">
                      <Printer className="mr-1 h-4 w-4" aria-hidden="true" /> Comprovante 80 mm
                    </a>
                  </Button>
                  <Button asChild variant="outline">
                    <a href={`${tx.base}/${r.id}/comprovante`} target="_blank" rel="noopener noreferrer">
                      <Printer className="mr-1 h-4 w-4" aria-hidden="true" /> Comprovante A4
                    </a>
                  </Button>
                </>
              )}
              {permissions.cancelar && r.pode_cancelar && (
                <Button type="button" variant="outline" disabled={enviando} onClick={() => cancelarRemessa(r.id)}>
                  Cancelar {tx.documento.toLowerCase()}
                </Button>
              )}
              {permissions.criar && r.estado === 'aberta' && (
                <Button asChild>
                  <Link href={`${tx.base}/${r.id}/acerto`}>Fazer acerto</Link>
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
interface NovaRemessaProps {
  aberta: boolean;
  locais: Local[];
  onFechar: () => void;
  tipo?: TipoDaRemessa;
  vendedoras?: Local[];
  prazoPadrao?: string;
  hoje?: string;
}

const SEM_VENDEDORA = '__nenhuma__';

function NovaRemessa({ aberta, locais, onFechar, tipo, vendedoras = [], prazoPadrao = '', hoje }: NovaRemessaProps) {
  const tx = textosDe(tipo);
  const condicional = tipo === 'condicional';
  const [devolverAte, setDevolverAte] = useState(prazoPadrao);
  const [vendedora, setVendedora] = useState(SEM_VENDEDORA);
  // Uma chave por envio: só troca quando o servidor respondeu. Se a rede caiu, o reenvio leva a mesma.
  const [chave, setChave] = useState(novaChave);
  const [local, setLocal] = useState<string>(locais[0] ? String(locais[0].id) : '');
  const [buscaRev, setBuscaRev] = useState('');
  const [revendedores, setRevendedores] = useState<Revendedor[]>([]);
  const [revendedor, setRevendedor] = useState<Revendedor | null>(null);
  const [buscaVista, setBuscaVista] = useState<string | null>(null); // a última busca de pessoa que respondeu
  const [rota, setRota] = useState('');
  const [comNota, setComNota] = useState(false);
  const [observacao, setObservacao] = useState('');
  const [buscaProd, setBuscaProd] = useState('');
  const [produtos, setProdutos] = useState<ProdutoAchado[]>([]);
  const [itens, setItens] = useState<ItemNovo[]>([]);
  const [enviando, setEnviando] = useState(false);
  // O preço da condicional pode depender do cliente (promoção de um grupo).
  const clienteDoPreco = condicional && revendedor ? `&cliente=${revendedor.id}` : '';
  const urlDeProdutos = useCallback((q: string) => `${tx.base}/produtos?local=${local}&q=${encodeURIComponent(q)}${clienteDoPreco}`, [tx, local, clienteDoPreco]);

  useEffect(() => {
    if (!aberta) return;
    const t = setTimeout(async () => {
      const r = await buscar<{ revendedores: Revendedor[] }>(`${tx.base}/${tx.buscaDePessoas}?q=${encodeURIComponent(buscaRev)}`);
      setRevendedores(r.dados?.revendedores ?? []);
      setBuscaVista(buscaRev);
    }, 250);
    return () => clearTimeout(t);
  }, [buscaRev, aberta, tx]);

  useEffect(() => {
    if (!aberta || !local) return;
    const t = setTimeout(async () => {
      const r = await buscar<{ produtos: ProdutoAchado[] }>(urlDeProdutos(buscaProd));
      setProdutos(r.dados?.produtos ?? []);
    }, 250);
    return () => clearTimeout(t);
  }, [buscaProd, local, aberta, urlDeProdutos]);

  // Leitor de código na condicional: Enter busca na hora e inclui a peça lida; lida de novo, soma uma.
  const lerCodigo = async () => {
    const codigo = buscaProd.trim();
    if (!condicional || !codigo) return;
    const r = await buscar<{ produtos: ProdutoAchado[] }>(urlDeProdutos(codigo));
    const achados = r.dados?.produtos ?? [];
    const peca = achados.find((p) => p.sku.toLowerCase() === codigo.toLowerCase()) ?? (achados.length === 1 ? achados[0] : undefined);
    if (!peca) {
      toast.error(achados.length ? 'Mais de uma peça com esse texto. Escolha na lista.' : `Nada encontrado com "${codigo}".`);
      return;
    }
    setBuscaProd('');
    if (itens.some((i) => i.variation_id === peca.variation_id)) {
      setItens((a) => a.map((i) => (i.variation_id === peca.variation_id ? { ...i, quantidade: String(lerNumero(i.quantidade) + 1).replace('.', ',') } : i)));
    } else {
      incluir(peca);
    }
  };

  const incluir = (p: ProdutoAchado) => {
    if (itens.some((i) => i.variation_id === p.variation_id)) {
      toast.info(`${p.nome} já está na ${tx.documento.toLowerCase()}.`);
      return;
    }
    setItens((a) => [...a, { variation_id: p.variation_id, nome: p.nome, estoque: p.estoque, quantidade: '1', preco: String(p.preco).replace('.', ',') }]);
  };

  const total = itens.reduce((s, i) => s + lerNumero(i.quantidade) * lerNumero(i.preco), 0);
  const unidades = itens.reduce((s, i) => s + lerNumero(i.quantidade), 0);
  const pronto = revendedor !== null && local !== '' && itens.length > 0 && itens.every((i) => lerNumero(i.quantidade) > 0) && (!condicional || devolverAte !== '');

  const salvar = async () => {
    if (!revendedor) return;
    setEnviando(true);
    const r = await enviar<{ remessa: { id: number; numero: string } }>(tx.base, 'POST', {
      contact_id: revendedor.id,
      location_id: Number(local),
      rota: rota || null,
      com_nota: comNota,
      observacao: observacao || null,
      itens: itens.map((i) => ({ variation_id: i.variation_id, quantidade: lerNumero(i.quantidade), preco_unitario: lerNumero(i.preco) })),
      chave,
      ...(condicional ? { devolver_ate: devolverAte, vendedora_id: vendedora === SEM_VENDEDORA ? null : Number(vendedora) } : {}),
    });
    setEnviando(false);
    if (r.status !== 0) setChave(novaChave());
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(`${tx.documento} ${r.dados.remessa.numero} criada. ${fmtQtdC(unidades)} un saíram do estoque e estão com ${revendedor.nome}.`);
    setItens([]);
    setRevendedor(null);
    setRota('');
    setObservacao('');
    setComNota(false);
    setVendedora(SEM_VENDEDORA);
    setDevolverAte(prazoPadrao);
    onFechar();
    router.get(tx.base, { ver: r.dados.remessa.id }, { preserveScroll: true });
  };

  return (
    <Sheet open={aberta} onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl" data-contract="nova-remessa">
        <SheetHeader>
          <SheetTitle>{tx.novaTitulo}</SheetTitle>
          <SheetDescription>{tx.novaDescricao}</SheetDescription>
        </SheetHeader>

        <Stack gap={4} className="mt-4">
          <Grid gap={3} className="sm:grid-cols-2">
            <Stack gap={1}>
              <Label htmlFor="rev-busca">{tx.Quem}</Label>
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
                  <div className="max-h-40 overflow-y-auto rounded-md border border-[var(--border)]" role="listbox" aria-label={condicional ? 'Clientes' : 'Revendedores'}>
                    {revendedores.map((c) => (
                      <button key={c.id} type="button" role="option" aria-selected={false} className="block w-full px-3 py-1.5 text-left text-sm hover:bg-primary/5" onClick={() => setRevendedor(c)}>
                        {c.nome}
                        {c.cidade ? <span className="text-muted-foreground"> · {c.cidade}</span> : null}
                      </button>
                    ))}
                    {revendedores.length === 0 && <p className="px-3 py-2 text-sm text-muted-foreground">{buscaVista === buscaRev ? 'Nenhum cliente com esse nome.' : 'Procurando...'}</p>}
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
              {condicional ? (
                <>
                  <Stack gap={1}>
                    <Label htmlFor="devolver-ate">Devolver até</Label>
                    <Input id="devolver-ate" type="date" min={hoje} value={devolverAte} onChange={(e) => setDevolverAte(e.target.value)} />
                  </Stack>
                  <Stack gap={1}>
                    <Label>Vendedora</Label>
                    <Select value={vendedora} onValueChange={setVendedora}>
                      <SelectTrigger aria-label="Vendedora que atendeu">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value={SEM_VENDEDORA}>Não informar</SelectItem>
                        {vendedoras.map((v) => (
                          <SelectItem key={v.id} value={String(v.id)}>
                            {v.nome}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </Stack>
                </>
              ) : (
                <Stack gap={1}>
                  <Label htmlFor="rota">Rota</Label>
                  <Input id="rota" value={rota} onChange={(e) => setRota(e.target.value)} placeholder="Ex.: Rota Livre · Sul catarinense" maxLength={120} />
                </Stack>
              )}
            </Stack>
          </Grid>

          {!condicional && <Inline asChild align="start" className="text-sm">
            <label htmlFor="com-nota">
              <Checkbox id="com-nota" checked={comNota} onCheckedChange={(v) => setComNota(v === true)} />
              <span>
                Remessa com NF-e de remessa em consignação (5.917)
                <small className="block text-muted-foreground">Sem marcar, sai sem nota (padrão). Marcada, a nota sai na próxima etapa, depois do contador.</small>
              </span>
            </label>
          </Inline>}

          <Stack gap={2} data-contract="itens-nova">
            <Label htmlFor="prod-busca">{condicional ? 'Peças' : 'Itens'}</Label>
            <Input id="prod-busca" value={buscaProd} onChange={(e) => setBuscaProd(e.target.value)} placeholder={condicional ? 'Leia a etiqueta ou digite o nome' : 'Produto ou código'}
              onKeyDown={(e) => {
                if (e.key === 'Enter' && condicional) {
                  e.preventDefault();
                  void lerCodigo();
                }
              }} />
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
                    <th className="py-1 text-right">{condicional ? 'Valor' : 'Preço combinado'}</th>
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
            {fmtQtdC(unidades)} un · {fmtBRL(total)}{condicional ? '' : ' pelo preço combinado'}
          </span>
          <Button type="button" disabled={!pronto || enviando} onClick={salvar}>
            {condicional ? 'Registrar saída' : 'Criar remessa'}
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

// ──────────────────────────────────────────────────────────────
// COMPONENTE
// ──────────────────────────────────────────────────────────────
export default function ConsignacaoIndex({ filtros, abas, kpis, remessas, detalhe, locais, permissions, tipo, vencidas = 0, vendedoras, prazo_padrao, hoje, notasVencendo }: Props) {
  const tx = textosDe(tipo);
  const condicional = tipo === 'condicional';
  const colunas = useMemo(() => colunasDe(tx, condicional), [tx, condicional]);
  const [nova, setNova] = useState(false);

  const irPara = (params: Record<string, string | number | undefined>) =>
    router.get(tx.base, params, { preserveState: true, preserveScroll: true });
  const abrir = (id: number) =>
    router.get(tx.base, { estado: filtros.estado, q: filtros.q || undefined, ver: id }, { only: ['detalhe'], preserveState: true, preserveScroll: true });
  const fechar = () =>
    router.get(tx.base, { estado: filtros.estado, q: filtros.q || undefined }, { only: ['detalhe'], preserveState: true, preserveScroll: true });

  return (
    <>
      <Head title={tx.titulo} />

      <div data-contract="cabecalho">
        <PageHeader
          title={tx.titulo}
          subtitle={`${kpis.abertas} ${tx.documentos} abertas · ${fmtQtdC(kpis.unidades_em_poder)} un ${tx.emPoderDe}`}
          subnav={<SubNav items={navDe(tipo)} ariaLabel="Vendas e telas vinculadas" />}
          actions={
            permissions.criar ? (
              <Button type="button" onClick={() => setNova(true)}>
                {tx.nova}
              </Button>
            ) : undefined
          }
        />
      </div>

      <Grid data-contract="kpis" min="sm" gap={4} className="mt-4 px-6">
        <KpiCard label={condicional ? 'Condicionais abertas' : 'Remessas abertas'} value={kpis.abertas} description={`${kpis.revendedores} ${condicional ? 'clientes' : 'revendedores'}`} />
        {condicional && <KpiCard label="Vencidas" value={vencidas} description="passaram do prazo" tone={vencidas > 0 ? 'danger' : 'default'} />}
        <KpiCard label={condicional ? 'Peças fora' : 'Em poder'} value={`${fmtQtdC(kpis.unidades_em_poder)} un`} description={tx.comQuem} tone={kpis.unidades_em_poder > 0 ? 'warning' : 'default'} />
        <KpiCard label={condicional ? 'Valor fora' : 'Valor em poder'} value={fmtBRL(kpis.valor_em_poder)} description={condicional ? 'pelo valor da saída' : 'pelo preço combinado'} />
        {!condicional && <KpiCard label="Acertado no mês" value={fmtBRL(kpis.acertado_mes)} description="vendido nos acertos" />}
      </Grid>

      {notasVencendo && notasVencendo.length > 0 && <NotasVencendo lista={notasVencendo} abrir={abrir} />}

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
            title={filtros.estado === 'aberta' ? `Nenhuma ${tx.documento.toLowerCase()} aberta` : filtros.estado === 'vencidas' ? 'Nenhuma condicional vencida' : `Nenhuma ${tx.documento.toLowerCase()} neste estado`}
            description={tx.vazio}
          />
        ) : (
          <DataTable
            columns={colunas}
            data={remessas.data}
            pagination={remessas}
            endpoint={tx.base}
            filters={{ estado: filtros.estado }}
            initialSearch={filtros.q}
            searchPlaceholder={tx.buscaNaLista}
            emptyMessage="Nada com essa busca. Confira o número ou o nome."
            caption={tx.legenda}
            rowKey={(l) => l.id}
            onRowClick={(l) => abrir(l.id)}
          />
        )}
      </div>

      <Gaveta detalhe={detalhe} permissions={permissions} tipo={tipo} onFechar={fechar} />
      <NovaRemessa aberta={nova} locais={locais} onFechar={() => setNova(false)} tipo={tipo} vendedoras={vendedoras} prazoPadrao={prazo_padrao} hoje={hoje} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ConsignacaoIndex.layout = (page: ReactNode) => {
  const { titulo } = textosDe(dadosDaTela<Partial<Props>>(page).tipo);
  return (
    <AppShellV2 title={titulo} breadcrumbItems={[{ label: 'Vendas' }, { label: titulo }]}>{page}</AppShellV2>
  );
};
