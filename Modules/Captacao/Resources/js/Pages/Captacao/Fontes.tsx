// @memcofre
//   tela: /captacao/fontes
//   module: Captacao
//   stories: US-CAPT-002 (UC-CAPTF-00..04) · US-CAPT-008 (UC-CAPTF-05)
//   permissao: captacao.access · cadastrar e editar exigem captacao.editar
//
// Fontes de recurso (PT-01 Lista · ADR 0452 D4). Catálogo da empresa: edital, lei de incentivo,
// emenda parlamentar, convênio SUS, fundo, doação PJ/PF, parceria e voluntariado. Fonte não se
// apaga: é desativada, porque os aportes (onda 3) apontam para ela.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Plus, Search } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import CaptacaoHeader from './_components/CaptacaoHeader';
import { trilhaCaptacao } from './_components/trilhaCaptacao';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { FormGrid, FormSection } from '@/Components/ui/form-section';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';

interface Fonte {
  id: number;
  tipo: string;
  nome: string;
  orgao: string | null;
  numero_edital: string | null;
  inscricao_ate: string | null;
  observacao: string | null;
  ativa: boolean;
  projetos: number;
  aportes: number;
  emendas: number;
}
interface Props {
  filtros: { q: string; tipo: string };
  pode_editar: boolean;
  tipos: string[];
  fontes?: Fonte[];
}

const TODOS = '__todos__';
const ROTULO_TIPO_FONTE: Record<string, string> = {
  edital: 'Edital',
  lei_incentivo: 'Lei de incentivo',
  emenda_parlamentar: 'Emenda parlamentar',
  convenio_sus: 'Convênio SUS',
  fundo: 'Fundo',
  doacao_pj: 'Doação de empresa',
  doacao_pf: 'Doação de pessoa',
  parceria: 'Parceria',
  voluntariado: 'Voluntariado',
  chamamento_mrosc: 'Chamamento público (MROSC)',
  outro: 'Outro',
};
const hoje = () => new Date().toLocaleDateString('en-CA');
const dataBr = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—');
const diasAte = (d: string) => Math.round((new Date(`${d}T00:00:00`).getTime() - new Date(`${hoje()}T00:00:00`).getTime()) / 86_400_000);
const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-xs text-destructive">{msg}</p> : null);

/** Prazo de inscrição: encerrado, perto (até 15 dias) ou só a data. */
function Prazo({ data }: { data: string | null }) {
  if (!data) return <span className="text-muted-foreground">—</span>;
  const dias = diasAte(data);
  if (dias < 0) return <Badge variant="neutral">Encerrada em {dataBr(data)}</Badge>;
  if (dias <= 15) return <Badge variant="warning">{dias === 0 ? 'Encerra hoje' : `Faltam ${dias} dia${dias === 1 ? '' : 's'}`} · {dataBr(data)}</Badge>;
  return <span className="tabular-nums">{dataBr(data)}</span>;
}

function colunas(podeEditar: boolean, onEditar: (f: Fonte) => void): ColumnDef<Fonte, unknown>[] {
  const cols: ColumnDef<Fonte, unknown>[] = [
    {
      id: 'nome',
      accessorFn: (f) => f.nome,
      header: 'Fonte',
      cell: ({ row: { original: f } }) => (
        <div className="flex flex-col">
          <span className="font-medium">{f.nome}</span>
          {f.orgao && <span className="text-xs text-muted-foreground">{f.orgao}</span>}
        </div>
      ),
    },
    { id: 'tipo', accessorFn: (f) => ROTULO_TIPO_FONTE[f.tipo] ?? f.tipo, header: 'Tipo', cell: ({ row: { original: f } }) => <Badge variant="outline">{ROTULO_TIPO_FONTE[f.tipo] ?? f.tipo}</Badge> },
    { id: 'numero_edital', accessorFn: (f) => f.numero_edital ?? '', header: 'Nº do edital', cell: ({ row: { original: f } }) => <span className="tabular-nums">{f.numero_edital || '—'}</span> },
    { id: 'inscricao_ate', accessorFn: (f) => f.inscricao_ate ?? '', header: 'Inscrição até', cell: ({ row: { original: f } }) => <Prazo data={f.inscricao_ate} /> },
    {
      id: 'ativa',
      accessorFn: (f) => (f.ativa ? 1 : 0),
      header: 'Situação',
      cell: ({ row: { original: f } }) => <Badge variant={f.ativa ? 'success' : 'neutral'}>{f.ativa ? 'Ativa' : 'Inativa'}</Badge>,
    },
    {
      id: 'ligacoes',
      header: 'Ligado a',
      enableSorting: false,
      cell: ({ row: { original: f } }) => (
        <nav aria-label={`Ligações de ${f.nome}`} className="flex flex-col gap-0.5 text-xs">
          <Link href={`/captacao/projetos?fonte=${f.id}`} className="text-primary underline-offset-4 hover:underline">{f.projetos === 1 ? '1 projeto' : `${f.projetos} projetos`}</Link>
          {(f.tipo === 'emenda_parlamentar' || f.emendas > 0) && (
            <Link href={`/captacao/emendas?fonte=${f.id}`} className="text-primary underline-offset-4 hover:underline">{f.emendas === 1 ? '1 emenda' : `${f.emendas} emendas`}</Link>
          )}
          <span className="text-muted-foreground">{f.aportes === 1 ? '1 aporte recebido' : `${f.aportes} aportes recebidos`}</span>
        </nav>
      ),
    },
  ];
  if (podeEditar) {
    cols.push({
      id: 'acoes',
      header: '',
      enableSorting: false,
      cell: ({ row: { original: f } }) => <Button variant="ghost" size="sm" onClick={() => onEditar(f)}>Editar</Button>,
    });
  }
  return cols;
}
function FormFonte({ fonte, tipos, onClose }: { fonte: Fonte | null; tipos: string[]; onClose: () => void }) {
  const form = useForm({
    tipo: fonte?.tipo ?? '',
    nome: fonte?.nome ?? '',
    orgao: fonte?.orgao ?? '',
    numero_edital: fonte?.numero_edital ?? '',
    inscricao_ate: fonte?.inscricao_ate ?? '',
    observacao: fonte?.observacao ?? '',
    ativa: fonte?.ativa ?? true,
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      orgao: d.orgao.trim() || null,
      numero_edital: d.numero_edital.trim() || null,
      inscricao_ate: d.inscricao_ate || null,
      observacao: d.observacao.trim() || null,
    }));
    if (fonte) form.put(`/captacao/fontes/${fonte.id}`, { preserveScroll: true, onSuccess: onClose });
    else form.post('/captacao/fontes', { preserveScroll: true, onSuccess: onClose });
  };
  const falta = !form.data.tipo ? 'Escolha o tipo da fonte.' : !form.data.nome.trim() ? 'Informe o nome da fonte.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>{fonte ? 'Editar fonte' : 'Nova fonte de recurso'}</SheetTitle>
            <SheetDescription>De onde o dinheiro, o bem ou o trabalho pode vir: edital, lei de incentivo, emenda parlamentar, fundo, doação, parceria ou voluntariado.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            <FormSection title="Identificação">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label>Tipo</Label>
                  <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                    <SelectTrigger aria-label="Tipo da fonte"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>
                      {tipos.map((t) => <SafeSelectItem key={t} value={t}>{ROTULO_TIPO_FONTE[t] ?? t}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.tipo} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-fonte-nome">Nome</Label>
                  <Input id="capt-fonte-nome" autoComplete="off" value={form.data.nome} onChange={(e) => form.setData('nome', e.target.value)} />
                  <Erro msg={form.errors.nome} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-fonte-orgao">Órgão ou responsável</Label>
                  <Input id="capt-fonte-orgao" autoComplete="off" placeholder="Secretaria, fundo, gabinete, empresa" value={form.data.orgao} onChange={(e) => form.setData('orgao', e.target.value)} />
                  <Erro msg={form.errors.orgao} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-fonte-edital">Nº do edital</Label>
                  <Input id="capt-fonte-edital" autoComplete="off" value={form.data.numero_edital} onChange={(e) => form.setData('numero_edital', e.target.value)} />
                  <Erro msg={form.errors.numero_edital} />
                </div>
              </FormGrid>
            </FormSection>
            <FormSection title="Prazo e observações">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-fonte-prazo">Inscrição até</Label>
                  <Input id="capt-fonte-prazo" type="date" value={form.data.inscricao_ate} onChange={(e) => form.setData('inscricao_ate', e.target.value)} />
                  <Erro msg={form.errors.inscricao_ate} />
                </div>
                <div className="flex items-center gap-3 pt-6">
                  <Switch id="capt-fonte-ativa" checked={form.data.ativa} onCheckedChange={(v) => form.setData('ativa', v === true)} />
                  <Label htmlFor="capt-fonte-ativa">Fonte ativa</Label>
                </div>
              </FormGrid>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-fonte-obs">Observação</Label>
                <Textarea id="capt-fonte-obs" rows={3} value={form.data.observacao} onChange={(e) => form.setData('observacao', e.target.value)} />
                <Erro msg={form.errors.observacao} />
              </div>
            </FormSection>
          </div>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="capt-fonte-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null} aria-describedby={falta ? 'capt-fonte-falta' : undefined}>
              {fonte ? 'Salvar fonte' : 'Cadastrar fonte'}
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
export default function Fontes({ filtros, pode_editar, tipos, fontes }: Props) {
  const [editando, setEditando] = useState<Fonte | 'nova' | null>(null);
  const [busca, setBusca] = useState(filtros.q);
  const primeira = useRef(true);
  const filtrar = (f: { q: string; tipo: string }) => {
    router.get('/captacao/fontes', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
  };
  useEffect(() => {
    if (primeira.current) { primeira.current = false; return undefined; }
    const t = setTimeout(() => filtrar({ ...filtros, q: busca.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [busca]);

  const filtrado = Boolean(filtros.q || filtros.tipo);

  return (
    <div data-screen-label="Captação · Fontes de recurso">
      <div data-contract="cabecalho">
        <CaptacaoHeader
          active="fontes"
          title="Fontes de recurso"
          subtitle="Editais, leis de incentivo, emendas parlamentares, fundos, doações, parcerias e voluntariado"
          actions={pode_editar ? <Button onClick={() => setEditando('nova')}><Plus className="size-4" aria-hidden="true" /> Nova fonte</Button> : undefined}
        />
      </div>
      <div className="flex flex-col gap-4 p-4">
        <div data-contract="filtros" className="flex flex-wrap items-end gap-3">
          <div className="flex w-72 flex-col gap-1.5">
            <Label htmlFor="capt-fontes-busca">Buscar</Label>
            <div className="relative">
              <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
              <Input id="capt-fontes-busca" className="cw-input-icon-left" placeholder="Nome, órgão ou nº do edital" value={busca} onChange={(e) => setBusca(e.target.value)} />
            </div>
          </div>
          <div className="flex w-56 flex-col gap-1.5">
            <Label>Tipo</Label>
            <Select value={filtros.tipo || TODOS} onValueChange={(v) => filtrar({ ...filtros, tipo: v === TODOS ? '' : v })}>
              <SelectTrigger aria-label="Filtrar por tipo"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODOS}>Todos os tipos</SafeSelectItem>
                {tipos.map((t) => <SafeSelectItem key={t} value={t}>{ROTULO_TIPO_FONTE[t] ?? t}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </div>
        </div>
        <div data-contract="lista">
          <Deferred data="fontes" fallback={<Skeleton className="h-40 w-full" />}>
            <DataTable<Fonte>
              columns={colunas(pode_editar, setEditando)}
              data={fontes ?? []}
              caption="Fontes de recurso"
              rowKey={(f) => f.id}
              emptyMessage={filtrado ? 'Nenhuma fonte com estes filtros.' : 'Nenhuma fonte cadastrada ainda. Comece pelo edital ou pela emenda que a associação está acompanhando.'}
            />
          </Deferred>
        </div>
      </div>
      {editando && <FormFonte fonte={editando === 'nova' ? null : editando} tipos={tipos} onClose={() => setEditando(null)} />}
    </div>
  );
}

Fontes.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaCaptacao('Fontes')}>{page}</AppShellV2>;