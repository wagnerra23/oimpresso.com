// ComunicacaoVisual/Materiais — catálogo de materiais e acabamentos da empresa (US-COMVIS-002).
// PT-01 Lista (UI-0013), carimbado por criar-tela.mjs. Contrato: Materiais.casos.md (UC-CVMAT · UC-CVCAT).
//
// A tela grava o PREÇO DE CATÁLOGO que a empresa digita. A conta do orçamento por m² continua no
// servidor (OrcamentoCalculator): a calculadora só lê o preço/m² daqui, como sempre leu.
// Nada se apaga — material ou acabamento que saiu de uso é desativado e some do seletor.
import { useState, type FormEvent, type ReactNode } from 'react';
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
  catalogoVazio?: boolean;
}

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

const UNIDADES: Record<string, string> = { m2: 'm²', unidade: 'Unidade', metro_linear: 'Metro linear' };
const TIPOS: Record<string, string> = {
  m_linear: 'Por metro linear',
  unitario: 'Por unidade',
  m2: 'Por m²',
  fixo: 'Valor fixo',
};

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

/** Texto do campo numérico → número ou null (vazio). Aceita vírgula decimal. */
function numero(v: string): number | null {
  const t = v.trim().replace(',', '.');
  if (t === '') return null;
  const n = Number(t);
  return Number.isFinite(n) ? n : null;
}

function recarregar() {
  router.reload({ only: ['materiais', 'acabamentos', 'catalogoVazio'] });
}

function Situacao({ ativo }: { ativo: boolean }) {
  return ativo ? <Badge variant="outline">Ativo</Badge> : <Badge variant="secondary">Desativado</Badge>;
}

export default function Materiais({ bizName = 'oimpresso', materiais, acabamentos, catalogoVazio = false }: Props) {
  const [edicao, setEdicao] = useState<Edicao | null>(null);
  const [carregandoPadrao, setCarregandoPadrao] = useState(false);
  const [erroPadrao, setErroPadrao] = useState<string | null>(null);

  async function carregarPadrao() {
    setCarregandoPadrao(true);
    setErroPadrao(null);
    try {
      await enviar('POST', '/comunicacao-visual/api/materiais/catalogo-padrao', {});
      recarregar();
    } catch (e) {
      setErroPadrao(e instanceof Error ? e.message : 'Falha ao carregar os materiais padrão.');
    } finally {
      setCarregandoPadrao(false);
    }
  }

  const colunasMaterial: ColumnDef<MaterialRow>[] = [
    { accessorKey: 'nome', header: 'Material' },
    { accessorKey: 'categoria', header: 'Categoria' },
    { id: 'unidade', header: 'Unidade', cell: ({ row }) => UNIDADES[row.original.unidade] ?? row.original.unidade },
    {
      id: 'preco',
      header: 'Preço de venda',
      meta: { align: 'right', mono: true },
      cell: ({ row }) => BRL.format(row.original.preco_venda_m2),
    },
    {
      id: 'perda',
      header: 'Perda',
      meta: { align: 'right', mono: true },
      cell: ({ row }) => (row.original.perda_pct == null ? '—' : `${row.original.perda_pct}%`),
    },
    { id: 'situacao', header: 'Situação', cell: ({ row }) => <Situacao ativo={row.original.ativo} /> },
    {
      id: 'acoes',
      header: '',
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
          subtitle={`Catálogo de ${bizName}: o preço por m² que a calculadora usa e os acabamentos cobrados no orçamento.`}
          below={<ModuleTabs modulo="Comunicação Visual" />}
          actions={
            <Inline gap={2}>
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

      <div className="space-y-6 p-6">
        <div data-contract="filtros">
          {catalogoVazio && (
            <Alert>
              <PackageOpen className="h-4 w-4" aria-hidden />
              <AlertDescription>
                <Inline gap={3} className="flex-wrap">
                  <span>Sua empresa ainda não tem materiais. Comece pelos 5 materiais padrão e ajuste os preços.</span>
                  <Button type="button" size="sm" variant="outline" onClick={carregarPadrao} disabled={carregandoPadrao}>
                    {carregandoPadrao ? 'Carregando…' : 'Carregar materiais padrão'}
                  </Button>
                </Inline>
                {erroPadrao && <p className="mt-2 text-sm text-destructive">{erroPadrao}</p>}
              </AlertDescription>
            </Alert>
          )}
        </div>

        <div data-contract="lista" className="space-y-6">
          <Stack gap={2}>
            <h2 className="text-sm font-semibold">Materiais</h2>
            <Deferred data="materiais" fallback={<Skeleton className="h-40 w-full" />}>
              <DataTable
                caption="Materiais da empresa"
                columns={colunasMaterial}
                data={materiais ?? []}
                showSearch={false}
                emptyMessage="Nenhum material cadastrado."
                rowState={(r) => (r.ativo ? undefined : 'archived')}
              />
            </Deferred>
          </Stack>

          <Stack gap={2}>
            <h2 className="text-sm font-semibold">Acabamentos</h2>
            <Deferred data="acabamentos" fallback={<Skeleton className="h-32 w-full" />}>
              <DataTable
                caption="Acabamentos da empresa"
                columns={colunasAcabamento}
                data={acabamentos ?? []}
                showSearch={false}
                emptyMessage="Nenhum acabamento cadastrado. Ilhós, bainha, laminação: cadastre o que você cobra."
                rowState={(r) => (r.ativo ? undefined : 'archived')}
              />
            </Deferred>
          </Stack>
        </div>
      </div>

      <Sheet open={edicao !== null} onOpenChange={(aberto) => !aberto && setEdicao(null)}>
        <SheetContent className="w-full sm:max-w-md">
          {edicao?.tipo === 'material' && (
            <FormMaterial key={edicao.item?.id ?? 'novo'} item={edicao.item} aoSalvar={() => { setEdicao(null); recarregar(); }} />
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

function FormMaterial({ item, aoSalvar }: { item: MaterialRow | null; aoSalvar: () => void }) {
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
          <SheetDescription>O preço de venda é o que a calculadora sugere por m² ao escolher o material.</SheetDescription>
        </SheetHeader>
        <Stack gap={3} className="flex-1 overflow-y-auto px-1">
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
          </Grid>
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
        <Stack gap={3} className="flex-1 overflow-y-auto px-1">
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
