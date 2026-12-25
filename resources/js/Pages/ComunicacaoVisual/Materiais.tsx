// ComunicacaoVisual/Materiais — catálogo de materiais e acabamentos da empresa (US-COMVIS-002).
// PT-01 Lista (UI-0013), carimbado por criar-tela.mjs. Contrato: Materiais.casos.md (UC-CVMAT · UC-CVCAT).
//
// Material ligado a um produto (US-SELL-087) é o preço que a Venda V3 cobra na linha desse produto.
// A tela grava o PREÇO DE CATÁLOGO que a empresa digita. A conta do orçamento por m² continua no
// servidor (OrcamentoCalculator): a calculadora só lê o preço/m² daqui, como sempre leu.
// Nada se apaga — material ou acabamento que saiu de uso é desativado e some do seletor.
import { useEffect, useLayoutEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Deferred, router } from '@inertiajs/react';
import { Layers, Plus, Pencil, PackageOpen } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import DataTable from '@/Components/shared/DataTable';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Badge } from '@/Components/ui/badge';
import { Skeleton } from '@/Components/ui/skeleton';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Grid, Inline, Stack } from '@/Components/layout';
import { FuncoesDaGraficaCard, type Funcao } from './_components/FuncoesDaGraficaCard';
import { rotuloDaCategoria } from './_components/rotulos';
import { RegrasDePrecoCard } from './_components/RegrasDePrecoCard';
import type { RegrasDePreco } from './_components/RegrasNaCalculadora';
import EstoqueInicialProduto from '@/Pages/Produto/_components/lista/EstoqueInicial';
import { useTelaEstreita } from '@/Hooks/useTelaEstreita';
import { CatalogoPronto, type Confirmado, type Sugestao } from './_components/CatalogoPronto';

export interface MaterialRow {
  id: number;
  nome: string;
  categoria: string;
  unidade: string;
  preco_venda_m2: number;
  preco_custo_m2: number;
  minimo_m2: number | null;
  perda_pct: number | null;
  largura_bobina_m: number | null;
  preco_solda_m: number | null;
  /** US-COMVIS-032 e 034. Opcionais: servidor antigo não manda. */
  chapa_largura_m?: number | null;
  chapa_altura_m?: number | null;
  preco_aplicacao_m2?: number | null;
  garantia_meses?: number | null;
  secagem_horas?: number | null;
  /** Produto da venda que usa este preço (UC-CVMAT-06). Opcional: servidor antigo não manda. */
  product_id?: number | null;
  produto?: string | null;
  /** Saldo do produto (UC-CVMAT-07): null = não controla estoque. Opcional: servidor antigo não manda. */
  estoque_m2?: number | null;
  ativo: boolean;
}

export interface AcabamentoRow {
  id: number;
  nome: string;
  tipo: string;
  preco: number;
  ativo: boolean;
}

interface Props {
  bizName?: string;
  materiais?: MaterialRow[];
  acabamentos?: AcabamentoRow[];
  /** O que falta do catálogo pronto nesta empresa (UC-CVCAT-04). Opcional: servidor antigo não manda. */
  sugestao?: Sugestao;
  /** US-COMVIS-024: funções da gráfica que a empresa pode ligar; todas desligadas ao nascer. */
  funcoes?: Funcao[];
  /** US-COMVIS-032: regras e modelos; null com a função desligada. */
  regrasDePreco?: RegrasDePreco | null;
  /** UC-CVMAT-07: ligar o controle exige alterar produto; lançar o saldo, a permissão de estoque inicial. */
  podeEstoque?: { controlar: boolean; lancar: boolean };
}

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

const TRES_CASAS = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 3, maximumFractionDigits: 3 });

const UNIDADES: Record<string, string> = { m2: 'm²', unidade: 'Unidade', metro_linear: 'Metro linear' };
const TIPOS: Record<string, string> = {
  m_linear: 'Por metro linear',
  unitario: 'Por unidade',
  m2: 'Por m²',
  fixo: 'Valor fixo',
};

const SEM_ACABAMENTO = 'Nenhum acabamento cadastrado. Ilhós, bainha, laminação: cadastre o que você cobra.';

type Edicao =
  | { tipo: 'material'; item: MaterialRow | null }
  | { tipo: 'acabamento'; item: AcabamentoRow | null };

/** Chamada às APIs do módulo; erro vira Error com a primeira mensagem do servidor em PT-BR. */
async function enviar(method: 'POST' | 'PUT', url: string, body: unknown): Promise<unknown> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(url, {
    method,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': csrf,
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: JSON.stringify(body),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) {
    const erros = data?.errors as Record<string, string[]> | undefined;
    const primeira = erros ? Object.values(erros)[0]?.[0] : undefined;
    throw new Error(primeira || data?.message || `Não consegui gravar agora (erro ${res.status}).`);
  }
  return data;
}

/**
 * Texto do campo numérico → número ou null (vazio). Com vírgula, ponto é milhar: "1.234,56" virava null e o preço
 * ia vazio, sem aviso. Sem vírgula, ponto segue decimal, porque aqui também se digita medida ("1.234" m).
 */
function numero(v: string): number | null {
  const digitado = v.trim();
  const t = digitado.includes(',') ? digitado.replace(/\./g, '').replace(',', '.') : digitado;
  if (t === '') return null;
  const n = Number(t);
  return Number.isFinite(n) ? n : null;
}

function recarregar(mais: string[] = []) {
  router.reload({ only: ['materiais', 'acabamentos', 'sugestao', ...mais] });
}

function Situacao({ ativo }: { ativo: boolean }) {
  return ativo ? <Badge variant="outline">Ativo</Badge> : <Badge variant="secondary">Desativado</Badge>;
}

/** O produto da venda e o estoque dele, com o próximo passo à mão: ligar o controle e depois informar quanto tem. */
function ProdutoEEstoque({ m, pode, ocupado, aoControlar, aoLancar }: { m: MaterialRow; pode: { controlar: boolean; lancar: boolean }; ocupado: boolean; aoControlar: () => void; aoLancar: () => void }) {
  if (!m.product_id) return <span className="text-muted-foreground">Não ligado</span>;
  const semControle = m.estoque_m2 === null;
  return (
    <Stack gap={1}>
      <span>{m.produto}</span>
      {m.ativo && m.estoque_m2 !== undefined && (
        <Inline wrap gap={2} className="text-xs">
          {semControle ? <Badge variant="warning">Não controla estoque</Badge> : <span className="text-muted-foreground">Estoque: {TRES_CASAS.format(m.estoque_m2!)} m²</span>}
          {semControle && pode.controlar && <Button type="button" size="sm" variant="outline" disabled={ocupado} aria-label={`Controlar o estoque de ${m.nome}`} onClick={aoControlar}>Controlar estoque</Button>}
          {m.estoque_m2 === 0 && pode.lancar && <Button type="button" size="sm" variant="outline" aria-label={`Informar o estoque de ${m.nome}`} onClick={aoLancar}>Informar quanto tem</Button>}
        </Inline>
      )}
    </Stack>
  );
}

/** No celular a tabela cortava as colunas e escondia o Editar: cada linha vira um cartão com o que importa e o botão à vista. */
function Cartoes({ rotulo, vazio, linhas }: { rotulo: string; vazio: string; linhas: { id: number; nome: string; preco: string; detalhe: ReactNode; ativo: boolean; aoEditar: () => void }[] }) {
  if (linhas.length === 0) return <p className="text-sm text-muted-foreground">{vazio}</p>;
  return (
    <Stack asChild gap={2}>
      <ul aria-label={rotulo}>
        {linhas.map((l) => (
          <li key={l.id} className="rounded-lg border border-border bg-card p-3 text-sm">
            <Inline gap={2} align="start">
              <Stack gap={1} className="min-w-0 flex-1">
                <span className="font-medium">{l.nome}</span>
                {l.detalhe}
              </Stack>
              <Stack gap={1} className="shrink-0 items-end">
                <span className="tabular-nums">{l.preco}</span>
                {!l.ativo && <Situacao ativo={false} />}
                <Button type="button" variant="outline" aria-label={`Editar ${l.nome}`} onClick={l.aoEditar}><Pencil className="mr-1 h-3.5 w-3.5" aria-hidden /> Editar</Button>
              </Stack>
            </Inline>
          </li>
        ))}
      </ul>
    </Stack>
  );
}

/** O que o servidor criou, em uma frase. */
type Resultado = { materiais: number; acabamentos: number; produtos: number; sem_produto: string[]; motivo: string | null };
function resumo(r: Resultado): string {
  const feito = `Pronto: ${r.materiais} materiais e ${r.acabamentos} acabamentos criados, ${r.produtos} materiais ligados a um produto da venda.`;
  return r.sem_produto.length ? `${feito} Sem produto: ${r.sem_produto.join(', ')}. ${r.motivo ?? ''}`.trim() : feito;
}

export default function Materiais({ bizName = 'oimpresso', materiais, acabamentos, sugestao, funcoes, regrasDePreco = null, podeEstoque = { controlar: false, lancar: false } }: Props) {
  const estreita = useTelaEstreita();
  const [cockpit, setCockpit] = useState<HTMLElement | null>(null); // onde a janela de estoque abre: entrega a fonte e as cores
  useLayoutEffect(() => setCockpit(document.querySelector<HTMLElement>('.cockpit')), []);
  const [ligando, setLigando] = useState(false);
  const [falhou, setFalhou] = useState<string | null>(null);
  const [lancar, setLancar] = useState<{ id: number; nome: string } | null>(null);
  const [edicao, setEdicao] = useState<Edicao | null>(null);
  const [catalogoAberto, setCatalogoAberto] = useState(false);
  const [feito, setFeito] = useState<string | null>(null);
  const temMaterial = !!sugestao && sugestao.materiais.length > 0 && sugestao.materiais.every((m) => m.id !== null);
  const falta = !!sugestao && sugestao.materiais.length + sugestao.acabamentos.length > 0;

  async function criarCatalogo(confirmado: Confirmado) {
    const r = (await enviar('POST', '/comunicacao-visual/api/materiais/catalogo-pronto', confirmado)) as Resultado;
    setCatalogoAberto(false);
    setFeito(resumo(r));
    recarregar();
  }

  async function controlarEstoque(m: MaterialRow) {
    setLigando(true);
    setFalhou(null);
    try {
      const { product_id } = (await enviar('POST', `/comunicacao-visual/api/materiais/${m.id}/controlar-estoque`, {})) as { product_id: number };
      setFeito(`${m.nome} agora controla estoque.${podeEstoque.lancar ? '' : ' Peça a quem cuida do estoque para informar quanto tem.'}`);
      if (podeEstoque.lancar) setLancar({ id: product_id, nome: m.produto ?? m.nome });
      recarregar(['funcoes']); // o aviso da baixa de estoque muda junto
    } catch (e) {
      setFalhou(e instanceof Error ? e.message : 'Não consegui ligar o estoque agora.');
    } finally {
      setLigando(false);
    }
  }
  const estoqueDo = (m: MaterialRow) => (
    <ProdutoEEstoque m={m} pode={podeEstoque} ocupado={ligando} aoControlar={() => void controlarEstoque(m)} aoLancar={() => setLancar({ id: m.product_id!, nome: m.produto ?? m.nome })} />
  );

  const colunasMaterial: ColumnDef<MaterialRow>[] = [
    { accessorKey: 'nome', header: 'Material' },
    { id: 'categoria', header: 'Categoria', cell: ({ row }) => rotuloDaCategoria(row.original.categoria) },
    { id: 'unidade', header: 'Unidade', cell: ({ row }) => UNIDADES[row.original.unidade] ?? row.original.unidade },
    {
      id: 'preco',
      header: 'Preço de venda',
      meta: { align: 'right', mono: true },
      cell: ({ row }) => BRL.format(row.original.preco_venda_m2),
    },
    {
      id: 'minimo',
      header: 'Mínimo por peça',
      meta: { align: 'right', mono: true },
      cell: ({ row }) => (row.original.minimo_m2 == null ? '—' : `${TRES_CASAS.format(row.original.minimo_m2)} m²`),
    },
    {
      id: 'perda',
      header: 'Perda',
      meta: { align: 'right', mono: true },
      cell: ({ row }) => (row.original.perda_pct == null ? '—' : `${row.original.perda_pct}%`),
    },
    {
      id: 'produto',
      header: 'Produto da venda',
      cell: ({ row }) => estoqueDo(row.original),
    },
    { id: 'situacao', header: 'Situação', cell: ({ row }) => <Situacao ativo={row.original.ativo} /> },
    {
      id: 'acoes',
      header: '',
      meta: { align: 'right' },
      cell: ({ row }) => (
        <Button type="button" variant="ghost" size="sm" onClick={() => setEdicao({ tipo: 'material', item: row.original })}>
          <Pencil className="mr-1 h-3.5 w-3.5" aria-hidden /> Editar
        </Button>
      ),
    },
  ];

  const colunasAcabamento: ColumnDef<AcabamentoRow>[] = [
    { accessorKey: 'nome', header: 'Acabamento' },
    { id: 'tipo', header: 'Cobrança', cell: ({ row }) => TIPOS[row.original.tipo] ?? row.original.tipo },
    {
      id: 'preco',
      header: 'Preço',
      meta: { align: 'right', mono: true },
      cell: ({ row }) => BRL.format(row.original.preco),
    },
    { id: 'situacao', header: 'Situação', cell: ({ row }) => <Situacao ativo={row.original.ativo} /> },
    {
      id: 'acoes',
      header: '',
      meta: { align: 'right' },
      cell: ({ row }) => (
        <Button type="button" variant="ghost" size="sm" onClick={() => setEdicao({ tipo: 'acabamento', item: row.original })}>
          <Pencil className="mr-1 h-3.5 w-3.5" aria-hidden /> Editar
        </Button>
      ),
    },
  ];

  return (
    <>
      {/* `data-contract` = âncora do contrato de tela (governance/design/contracts/). */}
      <div data-contract="cabecalho">
        <PageHeader
          leading={<Layers className="h-5 w-5 text-primary" aria-hidden="true" />}
          title="Materiais e acabamentos"
          subtitle={`Catálogo de ${bizName}: o preço por m² e os acabamentos que a calculadora e a nova venda cobram.`}
          below={<ModuleTabs modulo="Comunicação Visual" />}
          actions={
            <Inline wrap gap={2}>
              {falta && sugestao.temProdutoLigado && (
                <Button type="button" variant="ghost" size="sm" onClick={() => setCatalogoAberto(true)}>
                  <PackageOpen className="mr-1 h-4 w-4" aria-hidden /> Catálogo pronto
                </Button>
              )}
              <Button type="button" variant="outline" size="sm" onClick={() => setEdicao({ tipo: 'acabamento', item: null })}>
                <Plus className="mr-1 h-4 w-4" aria-hidden /> Novo acabamento
              </Button>
              <Button type="button" size="sm" onClick={() => setEdicao({ tipo: 'material', item: null })}>
                <Plus className="mr-1 h-4 w-4" aria-hidden /> Novo material
              </Button>
            </Inline>
          }
        />
      </div>

      <div className="space-y-6 p-4 sm:p-6">
        <div data-contract="filtros">
          {falta && !sugestao.temProdutoLigado && (
            <Alert>
              <PackageOpen className="h-4 w-4" aria-hidden />
              <AlertDescription>
                <Inline gap={3} className="flex-wrap">
                  <span>
                    {temMaterial
                      ? 'Seus materiais ainda não estão ligados a produtos da venda. Confira os preços e ligue todos de uma vez.'
                      : 'Comece pelo catálogo pronto: confira os preços e saia com materiais, acabamentos e produtos prontos para orçar por m².'}
                  </span>
                  <Button type="button" size="sm" onClick={() => setCatalogoAberto(true)}>{temMaterial ? 'Ligar aos produtos' : 'Montar catálogo pronto'}</Button>
                </Inline>
              </AlertDescription>
            </Alert>
          )}
          {feito && <p role="status" className="mt-2 text-sm text-foreground">{feito}</p>}
          {falhou && <p role="alert" className="mt-2 text-sm text-destructive">{falhou}</p>}
        </div>

        <div data-contract="lista" className="space-y-6">
          <Stack gap={2}>
            <h2 className="text-sm font-semibold">Materiais</h2>
            <Deferred data="materiais" fallback={<Skeleton className="h-40 w-full" />}>
              {estreita ? (
                <Cartoes rotulo="Materiais da empresa" vazio="Nenhum material cadastrado." linhas={(materiais ?? []).map((m) => ({
                  id: m.id, nome: m.nome, ativo: m.ativo, preco: BRL.format(m.preco_venda_m2), aoEditar: () => setEdicao({ tipo: 'material', item: m }),
                  detalhe: (
                    <>
                      <span className="text-muted-foreground">
                        {[rotuloDaCategoria(m.categoria), UNIDADES[m.unidade] ?? m.unidade, m.minimo_m2 != null && `mínimo ${TRES_CASAS.format(m.minimo_m2)} m²`, m.perda_pct != null && `perda ${m.perda_pct}%`].filter(Boolean).join(' · ')}
                      </span>
                      {estoqueDo(m)}
                    </>
                  ),
                }))} />
              ) : (
                <DataTable
                  caption="Materiais da empresa"
                  columns={colunasMaterial}
                  data={materiais ?? []}
                  showSearch={false}
                  emptyMessage="Nenhum material cadastrado."
                  rowState={(r) => (r.ativo ? undefined : 'archived')}
                />
              )}
            </Deferred>
          </Stack>

          <Stack gap={2}>
            <h2 className="text-sm font-semibold">Acabamentos</h2>
            <Deferred data="acabamentos" fallback={<Skeleton className="h-32 w-full" />}>
              {estreita ? (
                <Cartoes rotulo="Acabamentos da empresa" vazio={SEM_ACABAMENTO} linhas={(acabamentos ?? []).map((a) => ({
                  id: a.id, nome: a.nome, ativo: a.ativo, preco: BRL.format(a.preco), aoEditar: () => setEdicao({ tipo: 'acabamento', item: a }),
                  detalhe: <span className="text-muted-foreground">{TIPOS[a.tipo] ?? a.tipo}</span>,
                }))} />
              ) : (
                <DataTable
                  caption="Acabamentos da empresa"
                  columns={colunasAcabamento}
                  data={acabamentos ?? []}
                  showSearch={false}
                  emptyMessage={SEM_ACABAMENTO}
                  rowState={(r) => (r.ativo ? undefined : 'archived')}
                />
              )}
            </Deferred>
          </Stack>
        </div>

        {regrasDePreco && <RegrasDePrecoCard dados={regrasDePreco} materiais={materiais ?? []} enviar={enviar} />}
        {funcoes && (
          <FuncoesDaGraficaCard iniciais={funcoes} aoMudar={() => router.reload({ only: ['funcoes', 'regrasDePreco'] })} />
        )}
      </div>

      <EstoqueInicialProduto container={cockpit} produto={lancar} aoFechar={() => setLancar(null)} aoSalvar={(msg) => { setFeito(msg); recarregar(); }} />

      <Sheet open={catalogoAberto} onOpenChange={setCatalogoAberto}>
        <SheetContent className="w-full sm:max-w-2xl">
          {sugestao && <CatalogoPronto sugestao={sugestao} cobranca={TIPOS} aoCriar={criarCatalogo} />}
        </SheetContent>
      </Sheet>

      <Sheet open={edicao !== null} onOpenChange={(aberto) => !aberto && setEdicao(null)}>
        <SheetContent className="w-full sm:max-w-md">
          {edicao?.tipo === 'material' && (
            <FormMaterial key={edicao.item?.id ?? 'novo'} item={edicao.item} comRegras={regrasDePreco !== null} comGarantia={funcoes?.some((f) => f.recurso === 'garantia' && f.ligado) ?? false} comSecagem={funcoes?.some((f) => f.recurso === 'painel_producao' && f.ligado) ?? false} aoSalvar={() => { setEdicao(null); recarregar(); }} />
          )}
          {edicao?.tipo === 'acabamento' && (
            <FormAcabamento key={edicao.item?.id ?? 'novo'} item={edicao.item} aoSalvar={() => { setEdicao(null); recarregar(); }} />
          )}
        </SheetContent>
      </Sheet>
    </>
  );
}

function Campo({ id, rotulo, children, ajuda }: { id: string; rotulo: string; children: ReactNode; ajuda?: string }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      {ajuda && <p className="text-xs text-muted-foreground">{ajuda}</p>}
    </Stack>
  );
}

type ProdutoAchado = { id: number; nome: string; codigo: string };

/**
 * Liga o material ao produto que a venda usa (UC-CVMAT-06). A busca é a mesma da tela de venda
 * (`/products/list`), já da empresa da sessão, e só mostra produto cadastrado em m².
 */
function ProdutoDaVenda({ produto, aoMudar }: { produto: { id: number; nome: string } | null; aoMudar: (p: { id: number; nome: string } | null) => void }) {
  const [termo, setTermo] = useState('');
  const [achados, setAchados] = useState<ProdutoAchado[] | null>(null);
  const [falhou, setFalhou] = useState(false);

  useEffect(() => {
    const t = termo.trim();
    setAchados(null);
    setFalhou(false);
    if (t.length < 2) return;
    const ctrl = new AbortController();
    const espera = setTimeout(async () => {
      try {
        const res = await fetch(`/products/list?${new URLSearchParams({ term: t })}`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          signal: ctrl.signal,
        });
        if (!res.ok) throw new Error();
        const linhas = (await res.json()) as { product_id: number; name: string; sub_sku: string | null; unit: string | null }[];
        const porProduto = new Map<number, ProdutoAchado>();
        for (const l of linhas) {
          if (!['m2', 'm²'].includes((l.unit ?? '').trim().toLowerCase()) || porProduto.has(l.product_id)) continue;
          porProduto.set(l.product_id, { id: l.product_id, nome: l.name, codigo: l.sub_sku ?? '' });
        }
        setAchados([...porProduto.values()].slice(0, 8));
      } catch {
        if (!ctrl.signal.aborted) setFalhou(true);
      }
    }, 300);
    return () => {
      clearTimeout(espera);
      ctrl.abort();
    };
  }, [termo]);

  if (produto) {
    return (
      <Stack gap={1}>
        <Label>Produto da venda</Label>
        <Inline gap={2} align="center" className="rounded-md border border-border px-3 py-1.5 text-sm">
          <span className="min-w-0 flex-1 truncate">{produto.nome}</span>
          <Button type="button" variant="ghost" size="sm" onClick={() => aoMudar(null)}>Desligar</Button>
        </Inline>
        <p className="text-xs text-muted-foreground">Na nova venda, este produto usa o preço, o mínimo, a perda e a emenda daqui.</p>
      </Stack>
    );
  }
  return (
    <Campo id="mat-produto" rotulo="Produto da venda" ajuda="Sem produto ligado, o material só vale na calculadora de orçamento.">
      <Input id="mat-produto" value={termo} onChange={(e) => setTermo(e.target.value)} placeholder="Busque pelo nome ou código" autoComplete="off" />
      {falhou && <p role="alert" className="text-xs text-destructive">Não consegui buscar os produtos agora.</p>}
      {achados?.length === 0 && <p className="text-xs text-muted-foreground">Nenhum produto em m² com esse nome. A unidade se troca no cadastro do produto.</p>}
      {!!achados?.length && (
        <Stack gap={0} className="rounded-md border border-border">
          {achados.map((p) => (
            <Button key={p.id} type="button" variant="ghost" size="sm" className="justify-start" onClick={() => { aoMudar({ id: p.id, nome: p.nome }); setTermo(''); }}>
              {p.nome} <span className="font-mono text-xs text-muted-foreground">{p.codigo}</span>
            </Button>
          ))}
        </Stack>
      )}
    </Campo>
  );
}

function Ativo({ ativo, setAtivo }: { ativo: boolean; setAtivo: (v: boolean) => void }) {
  return (
    <Campo id="situacao" rotulo="Situação">
      <Select value={ativo ? 'sim' : 'nao'} onValueChange={(v) => setAtivo(v === 'sim')}>
        <SelectTrigger id="situacao"><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem value="sim">Ativo</SelectItem>
          <SelectItem value="nao">Desativado (some da calculadora)</SelectItem>
        </SelectContent>
      </Select>
    </Campo>
  );
}

function FormMaterial({ item, aoSalvar, comRegras, comGarantia, comSecagem }: { item: MaterialRow | null; aoSalvar: () => void; comRegras: boolean; comGarantia: boolean; comSecagem: boolean }) {
  const txt = (n: number | null | undefined) => (n == null ? '' : String(n));
  const [nome, setNome] = useState(item?.nome ?? '');
  const [categoria, setCategoria] = useState(item?.categoria ?? '');
  const [unidade, setUnidade] = useState(item?.unidade ?? 'm2');
  const [venda, setVenda] = useState(txt(item?.preco_venda_m2));
  const [custo, setCusto] = useState(txt(item?.preco_custo_m2));
  const [minimo, setMinimo] = useState(txt(item?.minimo_m2));
  const [perda, setPerda] = useState(txt(item?.perda_pct));
  const [bobina, setBobina] = useState(txt(item?.largura_bobina_m));
  const [solda, setSolda] = useState(txt(item?.preco_solda_m));
  const [chapaL, setChapaL] = useState(txt(item?.chapa_largura_m));
  const [chapaA, setChapaA] = useState(txt(item?.chapa_altura_m));
  const [aplicacao, setAplicacao] = useState(txt(item?.preco_aplicacao_m2));
  const [garantia, setGarantia] = useState(txt(item?.garantia_meses));
  const [secagem, setSecagem] = useState(txt(item?.secagem_horas));
  const [produto, setProduto] = useState<{ id: number; nome: string } | null>(
    item?.product_id ? { id: item.product_id, nome: item.produto ?? `Produto ${item.product_id}` } : null,
  );
  const [ativo, setAtivo] = useState(item?.ativo ?? true);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  async function salvar(e: FormEvent) {
    e.preventDefault();
    setSalvando(true);
    setErro(null);
    const corpo: Record<string, unknown> = {
      nome, categoria, unidade,
      preco_venda_m2: numero(venda),
      preco_custo_m2: numero(custo),
      minimo_m2: numero(minimo),
      perda_pct: numero(perda),
      largura_bobina_m: numero(bobina),
      preco_solda_m: numero(solda),
      ...(comRegras ? { chapa_largura_m: numero(chapaL), chapa_altura_m: numero(chapaA), preco_aplicacao_m2: numero(aplicacao) } : {}),
      ...(comGarantia ? { garantia_meses: numero(garantia) } : {}),
      ...(comSecagem ? { secagem_horas: numero(secagem) } : {}),
      product_id: unidade === 'm2' ? (produto?.id ?? null) : null,
    };
    if (item) corpo.ativo = ativo;
    try {
      await enviar(item ? 'PUT' : 'POST', item ? `/comunicacao-visual/api/materiais/${item.id}` : '/comunicacao-visual/api/materiais', corpo);
      aoSalvar();
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Falha ao gravar o material.');
    } finally {
      setSalvando(false);
    }
  }

  return (
    <Stack asChild gap={4} className="h-full">
      <form onSubmit={salvar}>
        <SheetHeader>
          <SheetTitle>{item ? `Editar ${item.nome}` : 'Novo material'}</SheetTitle>
          <SheetDescription>O preço de venda vale por m² na calculadora e, com um produto ligado, na nova venda.</SheetDescription>
        </SheetHeader>
        <Stack gap={3} className="flex-1 overflow-y-auto px-4">
          <Campo id="mat-nome" rotulo="Nome"><Input id="mat-nome" value={nome} onChange={(e) => setNome(e.target.value)} required /></Campo>
          <Grid cols={2} gap={3}>
            <Campo id="mat-cat" rotulo="Categoria"><Input id="mat-cat" value={categoria} onChange={(e) => setCategoria(e.target.value)} placeholder="lona, vinil, ACM…" required /></Campo>
            <Campo id="mat-un" rotulo="Unidade">
              <Select value={unidade} onValueChange={setUnidade}>
                <SelectTrigger id="mat-un"><SelectValue /></SelectTrigger>
                <SelectContent>
                  {Object.entries(UNIDADES).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}
                </SelectContent>
              </Select>
            </Campo>
            <Campo id="mat-venda" rotulo="Preço de venda (R$)"><Input id="mat-venda" inputMode="decimal" value={venda} onChange={(e) => setVenda(e.target.value)} required /></Campo>
            <Campo id="mat-custo" rotulo="Custo (R$)"><Input id="mat-custo" inputMode="decimal" value={custo} onChange={(e) => setCusto(e.target.value)} /></Campo>
            <Campo id="mat-min" rotulo="Mínimo cobrado (m²)"><Input id="mat-min" inputMode="decimal" value={minimo} onChange={(e) => setMinimo(e.target.value)} /></Campo>
            <Campo id="mat-perda" rotulo="Perda (%)"><Input id="mat-perda" inputMode="decimal" value={perda} onChange={(e) => setPerda(e.target.value)} /></Campo>
            <Campo id="mat-bobina" rotulo="Largura da bobina (m)"><Input id="mat-bobina" inputMode="decimal" value={bobina} onChange={(e) => setBobina(e.target.value)} /></Campo>
            <Campo id="mat-solda" rotulo="Emenda por metro (R$)"><Input id="mat-solda" inputMode="decimal" value={solda} onChange={(e) => setSolda(e.target.value)} /></Campo>
            {comRegras && (
              <>
                <Campo id="mat-chl" rotulo="Chapa: largura (m)"><Input id="mat-chl" inputMode="decimal" value={chapaL} onChange={(e) => setChapaL(e.target.value)} placeholder="vazio = não é chapa" /></Campo>
                <Campo id="mat-cha" rotulo="Chapa: altura (m)"><Input id="mat-cha" inputMode="decimal" value={chapaA} onChange={(e) => setChapaA(e.target.value)} /></Campo>
                <Campo id="mat-apl" rotulo="Só aplicação, por m² (R$)"><Input id="mat-apl" inputMode="decimal" value={aplicacao} onChange={(e) => setAplicacao(e.target.value)} placeholder="cliente traz o material" /></Campo>
              </>
            )}
            {comGarantia && <Campo id="mat-gar" rotulo="Garantia (meses)"><Input id="mat-gar" inputMode="numeric" value={garantia} onChange={(e) => setGarantia(e.target.value)} /></Campo>}
            {comSecagem && <Campo id="mat-sec" rotulo="Secagem ou cura (horas)"><Input id="mat-sec" inputMode="numeric" value={secagem} onChange={(e) => setSecagem(e.target.value)} /></Campo>}
          </Grid>
          {unidade === 'm2' && <ProdutoDaVenda produto={produto} aoMudar={setProduto} />}
          {item && <Ativo ativo={ativo} setAtivo={setAtivo} />}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter>
          <Button type="submit" disabled={salvando}>{salvando ? 'Gravando…' : 'Gravar material'}</Button>
        </SheetFooter>
      </form>
    </Stack>
  );
}

function FormAcabamento({ item, aoSalvar }: { item: AcabamentoRow | null; aoSalvar: () => void }) {
  const [nome, setNome] = useState(item?.nome ?? '');
  const [tipo, setTipo] = useState(item?.tipo ?? 'unitario');
  const [preco, setPreco] = useState(item ? String(item.preco) : '');
  const [ativo, setAtivo] = useState(item?.ativo ?? true);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  async function salvar(e: FormEvent) {
    e.preventDefault();
    setSalvando(true);
    setErro(null);
    const corpo: Record<string, unknown> = { nome, tipo, preco: numero(preco) };
    if (item) corpo.ativo = ativo;
    try {
      await enviar(item ? 'PUT' : 'POST', item ? `/comunicacao-visual/api/acabamentos/${item.id}` : '/comunicacao-visual/api/acabamentos', corpo);
      aoSalvar();
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Falha ao gravar o acabamento.');
    } finally {
      setSalvando(false);
    }
  }

  return (
    <Stack asChild gap={4} className="h-full">
      <form onSubmit={salvar}>
        <SheetHeader>
          <SheetTitle>{item ? `Editar ${item.nome}` : 'Novo acabamento'}</SheetTitle>
          <SheetDescription>Ilhós, bainha, laminação, corte: o preço e como ele é cobrado na peça.</SheetDescription>
        </SheetHeader>
        <Stack gap={3} className="flex-1 overflow-y-auto px-4">
          <Campo id="acb-nome" rotulo="Nome"><Input id="acb-nome" value={nome} onChange={(e) => setNome(e.target.value)} required /></Campo>
          <Campo id="acb-tipo" rotulo="Cobrança">
            <Select value={tipo} onValueChange={setTipo}>
              <SelectTrigger id="acb-tipo"><SelectValue /></SelectTrigger>
              <SelectContent>
                {Object.entries(TIPOS).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="acb-preco" rotulo="Preço (R$)"><Input id="acb-preco" inputMode="decimal" value={preco} onChange={(e) => setPreco(e.target.value)} required /></Campo>
          {item && <Ativo ativo={ativo} setAtivo={setAtivo} />}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter>
          <Button type="submit" disabled={salvando}>{salvando ? 'Gravando…' : 'Gravar acabamento'}</Button>
        </SheetFooter>
      </form>
    </Stack>
  );
}

Materiais.layout = (page: ReactNode) => (
  <AppShellV2
    title="Comunicação Visual"
    breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Materiais e acabamentos' }]}
  >
    {page}
  </AppShellV2>
);
