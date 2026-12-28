// @memcofre
//   tela: /captacao/projetos
//   module: Captacao
//   stories: US-CAPT-002 (UC-CAPTP-00..07) · US-CAPT-008 (UC-CAPTP-08..09)
//   permissao: captacao.access · cadastrar, editar e mudar situação exigem captacao.editar
//
// Projetos de captação (PT-01 Lista · ADR 0452 D3/D5/D8). O proponente é texto no projeto (nome e
// CNPJ, vazio para grupo em formação). O líder é um contato da empresa, buscado no servidor. A
// situação anda pela lista fechada do D5 e guarda a data da mudança. Valores chegam como número e
// são formatados aqui, em runtime, com Intl (nunca texto fixo de moeda).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Plus, Search, X } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Card } from '@/Components/ui/card';
import { Segmented } from '@/Components/ui/segmented';
import CaptacaoHeader from './_components/CaptacaoHeader';
import { ROTULO_INSTRUMENTO, textoPrazo, type ProximoPrazo } from './_components/rotulos';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { DocumentInput } from '@/Components/ui/document-input';
import { FormGrid, FormSection } from '@/Components/ui/form-section';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';

interface Projeto {
  id: number;
  titulo: string;
  objetivo: string | null;
  proponente_nome: string;
  proponente_cnpj: string | null;
  lider_contact_id: number | null;
  lider: string | null;
  fonte_id: number | null;
  fonte: string | null;
  aportes: number;
  emendas: number;
  tipo: string;
  area: string | null;
  situacao: string;
  situacao_desde: string | null;
  valor_solicitado: number | null;
  valor_aprovado: number | null;
  execucao_inicio: string | null;
  execucao_fim: string | null;
  prestacao_contas_ate: string | null;
  // ADR 0470: MROSC e gestão do projeto.
  instrumento: string | null;
  numero_termo: string | null;
  prazo_inscricao: string | null;
  progresso: number | null;
  proximo_prazo: ProximoPrazo | null;
}
interface Props {
  filtros: { q: string; situacao: string; fonte: number | null };
  fontes: FonteOpcao[];
  pode_editar: boolean;
  situacoes: string[];
  tipos: string[];
  instrumentos: string[];
  areas: string[];
  dias_urgente: number;
  projetos?: Projeto[];
}
type Visao = 'quadro' | 'lista' | 'prazos';
/** Colunas do quadro (protótipo CaptProjetos). Reprovado e encerrado ficam só na lista. */
const COLUNAS_QUADRO: Array<{ chave: string; rotulo: string; situacoes: string[] }> = [
  { chave: 'ideia', rotulo: 'Ideia', situacoes: ['ideia'] },
  { chave: 'elaboracao', rotulo: 'Em elaboração', situacoes: ['elaboracao'] },
  { chave: 'inscrito', rotulo: 'Inscrito', situacoes: ['inscrito'] },
  { chave: 'execucao', rotulo: 'Aprovado · execução', situacoes: ['aprovado', 'captando', 'execucao'] },
  { chave: 'prestacao', rotulo: 'Prestação de contas', situacoes: ['prestacao_contas'] },
];
interface ContatoOpcao { id: number; nome: string }
interface FonteOpcao { id: number; nome: string; tipo: string; ativa: boolean }
type Tom = 'neutral' | 'info' | 'warning' | 'success' | 'danger' | 'secondary' | 'outline';

const TODAS = '__todas__';
const SEM_FONTE = '__sem_fonte__';
const ROTULO_SITUACAO: Record<string, string> = {
  ideia: 'Ideia',
  elaboracao: 'Em elaboração',
  inscrito: 'Inscrito',
  aprovado: 'Aprovado',
  reprovado: 'Reprovado',
  captando: 'Captando',
  execucao: 'Em execução',
  prestacao_contas: 'Prestação de contas',
  encerrado: 'Encerrado',
};
const TOM_SITUACAO: Record<string, Tom> = {
  ideia: 'neutral',
  elaboracao: 'secondary',
  inscrito: 'info',
  aprovado: 'success',
  reprovado: 'danger',
  captando: 'info',
  execucao: 'warning',
  prestacao_contas: 'warning',
  encerrado: 'outline',
};
const ROTULO_TIPO: Record<string, string> = {
  edital_municipal: 'Edital municipal',
  edital_estadual: 'Edital estadual',
  lei_incentivo: 'Lei de incentivo',
  emenda_parlamentar: 'Emenda parlamentar',
  convenio_sus: 'Convênio SUS',
  captacao_privada: 'Captação privada',
  voluntariado: 'Voluntariado',
  formalizacao_juridica: 'Formalização jurídica',
  chamamento_mrosc: 'Chamamento público (MROSC)',
  outro: 'Outro',
};
const ROTULO_AREA: Record<string, string> = {
  saude: 'Saúde',
  assistencia_social: 'Assistência social',
  direitos: 'Direitos',
  cultura: 'Cultura',
  educacao: 'Educação',
  esporte: 'Esporte',
  outro: 'Outra',
};
const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const valor = (v: number | null) => (v === null ? '—' : moeda.format(v));
const dataBr = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—');
const periodo = (ini: string | null, fim: string | null) => (ini || fim ? `${dataBr(ini)} a ${dataBr(fim)}` : '—');
const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-xs text-destructive">{msg}</p> : null);

function SituacaoBadge({ situacao, desde }: { situacao: string; desde?: string | null }) {
  return (
    <div className="flex flex-col items-start gap-0.5">
      <Badge variant={TOM_SITUACAO[situacao] ?? 'neutral'}>{ROTULO_SITUACAO[situacao] ?? situacao}</Badge>
      {desde && <span className="text-xs text-muted-foreground tabular-nums">desde {dataBr(desde)}</span>}
    </div>
  );
}
/** Próximo prazo do projeto; até 7 dias (ou vencido) em destaque. */
function PrazoCelula({ prazo }: { prazo: ProximoPrazo | null }) {
  if (!prazo) return <span className="text-muted-foreground">—</span>;
  return (
    <Stack gap={0}>
      <Text size="sm" numeric="tabular" weight={prazo.urgente ? 'semibold' : 'normal'} tone={prazo.urgente ? 'destructive' : 'default'}>{dataBr(prazo.data)}</Text>
      <Text size="xs" tone="muted">{prazo.rotulo} · {textoPrazo(prazo)}</Text>
    </Stack>
  );
}

/** Barra de progresso (etapas concluídas + exigências atendidas). */
function Barra({ valor }: { valor: number | null }) {
  if (valor === null) return <span className="text-xs text-muted-foreground">sem etapas</span>;
  return (
    <Inline gap={2}>
      <div role="progressbar" aria-label="Progresso" aria-valuemin={0} aria-valuemax={100} aria-valuenow={valor} className="h-1.5 w-20 overflow-hidden rounded-full bg-muted">
        <div className="h-full rounded-full bg-primary" style={{ width: `${valor}%` }} />
      </div>
      <Text size="xs" numeric="tabular">{valor}%</Text>
    </Inline>
  );
}

/** Cartão do quadro: título, tipo, líder e próximo prazo. */
function CartaoProjeto({ p }: { p: Projeto }) {
  return (
    <Link href={`/captacao/projetos/${p.id}`} className="block rounded-lg border border-border bg-card p-3 hover:border-primary">
      <Stack gap={1}>
        <Text size="sm" weight="medium">{p.titulo}</Text>
        <Text size="xs" tone="muted">{ROTULO_TIPO[p.tipo] ?? p.tipo}{p.lider ? ` · ${p.lider}` : ''}</Text>
        <Inline justify="between">
          <Text size="xs" numeric="tabular">{valor(p.valor_solicitado)}</Text>
          {p.proximo_prazo && <Badge variant={p.proximo_prazo.urgente ? 'danger' : 'neutral'}>{dataBr(p.proximo_prazo.data)}</Badge>}
        </Inline>
        <Barra valor={p.progresso} />
      </Stack>
    </Link>
  );
}

function colunas(podeEditar: boolean, onEditar: (p: Projeto) => void, onSituacao: (p: Projeto) => void): ColumnDef<Projeto, unknown>[] {
  const cols: ColumnDef<Projeto, unknown>[] = [
    {
      id: 'titulo',
      accessorFn: (p) => p.titulo,
      header: 'Projeto',
      cell: ({ row: { original: p } }) => (
        <div className="flex flex-col">
          <Link href={`/captacao/projetos/${p.id}`} className="font-medium text-foreground underline-offset-4 hover:underline">{p.titulo}</Link>
          <span className="text-xs text-muted-foreground">
            {p.proponente_nome}{p.proponente_cnpj ? ` · ${p.proponente_cnpj}` : ' · sem CNPJ'}{p.lider ? ` · líder ${p.lider}` : ''}
          </span>
          {p.fonte && p.fonte_id !== null && (
            <Link href={`/captacao/fontes?q=${encodeURIComponent(p.fonte)}`} className="text-xs text-primary underline-offset-4 hover:underline">Fonte: {p.fonte}</Link>
          )}
        </div>
      ),
    },
    {
      id: 'tipo',
      accessorFn: (p) => ROTULO_TIPO[p.tipo] ?? p.tipo,
      header: 'Tipo e área',
      cell: ({ row: { original: p } }) => (
        <div className="flex flex-col">
          <span>{ROTULO_TIPO[p.tipo] ?? p.tipo}</span>
          {p.area && <span className="text-xs text-muted-foreground">{ROTULO_AREA[p.area] ?? p.area}</span>}
        </div>
      ),
    },
    { id: 'situacao', accessorFn: (p) => p.situacao, header: 'Situação', cell: ({ row: { original: p } }) => <SituacaoBadge situacao={p.situacao} desde={p.situacao_desde} /> },
    {
      id: 'valores',
      accessorFn: (p) => p.valor_aprovado ?? p.valor_solicitado ?? 0,
      header: 'Solicitado / aprovado',
      cell: ({ row: { original: p } }) => (
        <div className="flex flex-col tabular-nums">
          <span>{valor(p.valor_solicitado)}</span>
          <span className="text-xs text-muted-foreground">{p.valor_aprovado === null ? 'sem aprovação' : `aprovado ${valor(p.valor_aprovado)}`}</span>
        </div>
      ),
    },
    {
      id: 'prazo',
      accessorFn: (p) => p.proximo_prazo?.data ?? '9999',
      header: 'Próximo prazo',
      cell: ({ row: { original: p } }) => <PrazoCelula prazo={p.proximo_prazo} />,
    },
    {
      id: 'progresso',
      accessorFn: (p) => p.progresso ?? -1,
      header: 'Progresso',
      cell: ({ row: { original: p } }) => <Barra valor={p.progresso} />,
    },
    { id: 'execucao', accessorFn: (p) => p.execucao_inicio ?? '', header: 'Execução', cell: ({ row: { original: p } }) => <span className="tabular-nums">{periodo(p.execucao_inicio, p.execucao_fim)}</span> },
    { id: 'prestacao', accessorFn: (p) => p.prestacao_contas_ate ?? '', header: 'Prestação de contas até', cell: ({ row: { original: p } }) => <span className="tabular-nums">{dataBr(p.prestacao_contas_ate)}</span> },
    {
      id: 'ligacoes',
      header: 'Ligado a',
      enableSorting: false,
      cell: ({ row: { original: p } }) => (
        <nav aria-label={`Ligações de ${p.titulo}`} className="flex flex-col gap-0.5 text-xs">
          <Link href={`/captacao/aportes?projeto=${p.id}`} className="text-primary underline-offset-4 hover:underline">{p.aportes === 1 ? '1 aporte' : `${p.aportes} aportes`}</Link>
          <Link href={`/captacao/emendas?projeto=${p.id}`} className="text-primary underline-offset-4 hover:underline">{p.emendas === 1 ? '1 emenda' : `${p.emendas} emendas`}</Link>
          <Link href={`/captacao/prestacao?projeto=${p.id}`} className="text-primary underline-offset-4 hover:underline">Prestação de contas</Link>
        </nav>
      ),
    },
  ];
  if (podeEditar) {
    cols.push({
      id: 'acoes',
      header: '',
      enableSorting: false,
      cell: ({ row: { original: p } }) => (
        <div className="flex justify-end gap-1">
          <Button variant="ghost" size="sm" onClick={() => onSituacao(p)}>Situação</Button>
          <Button variant="ghost" size="sm" onClick={() => onEditar(p)}>Editar</Button>
        </div>
      ),
    });
  }
  return cols;
}

function BuscaLider({ liderId, liderNome, onLider }: { liderId: number | null; liderNome: string | null; onLider: (c: ContatoOpcao | null) => void }) {
  const [termo, setTermo] = useState('');
  const [contatos, setContatos] = useState<ContatoOpcao[]>([]);
  const [carregando, setCarregando] = useState(false);

  useEffect(() => {
    const ctl = new AbortController();
    const t = setTimeout(() => {
      setCarregando(true);
      fetch(`/captacao/projetos/contatos?q=${encodeURIComponent(termo.trim())}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal: ctl.signal,
      })
        .then((r) => (r.ok ? r.json() : { contatos: [] }))
        .then((d) => setContatos(d.contatos ?? []))
        .catch(() => undefined)
        .finally(() => setCarregando(false));
    }, 250);
    return () => { clearTimeout(t); ctl.abort(); };
  }, [termo]);

  return (
    <div className="flex flex-col gap-2">
      {liderId !== null && (
        <div className="flex items-center justify-between rounded-md border border-border px-3 py-2 text-sm">
          <span>{liderNome ?? contatos.find((c) => c.id === liderId)?.nome ?? 'Contato escolhido'}</span>
          <Button type="button" variant="ghost" size="sm" onClick={() => onLider(null)}>Tirar líder</Button>
        </div>
      )}
      <Command shouldFilter={false} className="rounded-lg border border-border">
        <CommandInput aria-label="Buscar líder nos contatos" placeholder="Buscar contato pelo nome" value={termo} onValueChange={setTermo} />
        <CommandList>
          <CommandEmpty>{carregando ? 'Buscando…' : 'Nenhum contato encontrado. Cadastre a pessoa em Contatos.'}</CommandEmpty>
          <CommandGroup>
            {contatos.map((c) => (
              <CommandItem key={c.id} value={String(c.id)} onSelect={() => onLider(liderId === c.id ? null : c)} data-checked={liderId === c.id}>
                {c.nome}{liderId === c.id ? ' · escolhido' : ''}
              </CommandItem>
            ))}
          </CommandGroup>
        </CommandList>
      </Command>
    </div>
  );
}

function MudarSituacao({ projeto, situacoes, onClose }: { projeto: Projeto; situacoes: string[]; onClose: () => void }) {
  const form = useForm({ situacao: projeto.situacao });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/captacao/projetos/${projeto.id}/situacao`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Situação do projeto</SheetTitle>
            <SheetDescription>{projeto.titulo}. A data da mudança fica registrada.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-1.5">
            <Label>Situação</Label>
            <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
              <SelectTrigger aria-label="Nova situação"><SelectValue /></SelectTrigger>
              <SelectContent>
                {situacoes.map((s) => <SafeSelectItem key={s} value={s}>{ROTULO_SITUACAO[s] ?? s}</SafeSelectItem>)}
              </SelectContent>
            </Select>
            <Erro msg={form.errors.situacao} />
          </div>
          <SheetFooter>
            <Button type="submit" disabled={form.processing || form.data.situacao === projeto.situacao}>Mudar situação</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
function FormProjeto({ projeto, tipos, instrumentos, areas, fontes, onClose }: { projeto: Projeto | null; tipos: string[]; instrumentos: string[]; areas: string[]; fontes: FonteOpcao[]; onClose: () => void }) {
  const [liderNome, setLiderNome] = useState<string | null>(projeto?.lider ?? null);
  const form = useForm({
    titulo: projeto?.titulo ?? '',
    objetivo: projeto?.objetivo ?? '',
    proponente_nome: projeto?.proponente_nome ?? '',
    proponente_cnpj: projeto?.proponente_cnpj ?? '',
    lider_contact_id: projeto?.lider_contact_id ?? (null as number | null),
    fonte_id: projeto?.fonte_id ?? (null as number | null),
    tipo: projeto?.tipo ?? '',
    area: projeto?.area ?? '',
    valor_solicitado: projeto?.valor_solicitado ?? (null as number | null),
    valor_aprovado: projeto?.valor_aprovado ?? (null as number | null),
    instrumento: projeto?.instrumento ?? '',
    numero_termo: projeto?.numero_termo ?? '',
    prazo_inscricao: projeto?.prazo_inscricao ?? '',
    execucao_inicio: projeto?.execucao_inicio ?? '',
    execucao_fim: projeto?.execucao_fim ?? '',
    prestacao_contas_ate: projeto?.prestacao_contas_ate ?? '',
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      objetivo: d.objetivo.trim() || null,
      proponente_cnpj: d.proponente_cnpj.trim() || null,
      area: d.area || null,
      instrumento: d.tipo === 'chamamento_mrosc' ? d.instrumento || null : null,
      numero_termo: d.tipo === 'chamamento_mrosc' ? d.numero_termo.trim() || null : null,
      prazo_inscricao: d.prazo_inscricao || null,
      execucao_inicio: d.execucao_inicio || null,
      execucao_fim: d.execucao_fim || null,
      prestacao_contas_ate: d.prestacao_contas_ate || null,
    }));
    if (projeto) form.put(`/captacao/projetos/${projeto.id}`, { preserveScroll: true, onSuccess: onClose });
    else form.post('/captacao/projetos', { preserveScroll: true, onSuccess: onClose });
  };
  const falta = !form.data.titulo.trim() ? 'Informe o título do projeto.'
    : !form.data.proponente_nome.trim() ? 'Informe quem é o proponente.'
      : !form.data.tipo ? 'Escolha o tipo do projeto.'
        : form.data.tipo === 'chamamento_mrosc' && !form.data.instrumento ? 'No chamamento público, escolha o instrumento.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>{projeto ? 'Editar projeto' : 'Novo projeto de captação'}</SheetTitle>
            <SheetDescription>O proponente é quem inscreve o projeto. Grupo ainda sem CNPJ pode ser cadastrado: deixe o CNPJ vazio.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            <FormSection title="Projeto">
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-proj-titulo">Título</Label>
                <Input id="capt-proj-titulo" autoComplete="off" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
                <Erro msg={form.errors.titulo} />
              </div>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-proj-objetivo">Objetivo</Label>
                <Textarea id="capt-proj-objetivo" rows={3} value={form.data.objetivo} onChange={(e) => form.setData('objetivo', e.target.value)} />
                <Erro msg={form.errors.objetivo} />
              </div>
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label>Tipo</Label>
                  <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                    <SelectTrigger aria-label="Tipo do projeto"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>
                      {tipos.map((t) => <SafeSelectItem key={t} value={t}>{ROTULO_TIPO[t] ?? t}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.tipo} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label>Área</Label>
                  <Select value={form.data.area} onValueChange={(v) => form.setData('area', v)}>
                    <SelectTrigger aria-label="Área do projeto"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>
                      {areas.map((a) => <SafeSelectItem key={a} value={a}>{ROTULO_AREA[a] ?? a}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.area} />
                </div>
              </FormGrid>
              <div className="flex flex-col gap-1.5">
                <Label>Fonte do recurso</Label>
                <Select value={form.data.fonte_id === null ? SEM_FONTE : String(form.data.fonte_id)} onValueChange={(v) => form.setData('fonte_id', v === SEM_FONTE ? null : Number(v))}>
                  <SelectTrigger aria-label="Fonte do recurso"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SafeSelectItem value={SEM_FONTE}>Ainda sem fonte</SafeSelectItem>
                    {fontes.filter((f) => f.ativa || f.id === form.data.fonte_id).map((f) => <SafeSelectItem key={f.id} value={String(f.id)}>{f.nome}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
                <p className="text-xs text-muted-foreground">O edital, a lei de incentivo ou a emenda a que o projeto concorre. Cadastre em Fontes de recurso.</p>
                <Erro msg={form.errors.fonte_id} />
              </div>
            </FormSection>
            {form.data.tipo === 'chamamento_mrosc' && (
              <FormSection title="Chamamento público (MROSC)">
                <FormGrid>
                  <div className="flex flex-col gap-1.5">
                    <Label>Instrumento</Label>
                    <Select value={form.data.instrumento} onValueChange={(v) => form.setData('instrumento', v)}>
                      <SelectTrigger aria-label="Instrumento do MROSC"><SelectValue placeholder="Escolha" /></SelectTrigger>
                      <SelectContent>
                        {instrumentos.map((i) => <SafeSelectItem key={i} value={i}>{ROTULO_INSTRUMENTO[i] ?? i}</SafeSelectItem>)}
                      </SelectContent>
                    </Select>
                    <p className="text-xs text-muted-foreground">Lei 13.019/2014: fomento (a ideia é da associação), colaboração (o plano é do governo) ou cooperação (sem dinheiro).</p>
                    <Erro msg={form.errors.instrumento} />
                  </div>
                  <div className="flex flex-col gap-1.5">
                    <Label htmlFor="capt-proj-termo">Nº do termo</Label>
                    <Input id="capt-proj-termo" placeholder="Depois da aprovação" value={form.data.numero_termo} onChange={(e) => form.setData('numero_termo', e.target.value)} />
                    <Erro msg={form.errors.numero_termo} />
                  </div>
                </FormGrid>
              </FormSection>
            )}
            <FormSection title="Proponente e líder">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-proponente">Proponente</Label>
                  <Input id="capt-proj-proponente" autoComplete="off" placeholder="Associação ou grupo que inscreve" value={form.data.proponente_nome} onChange={(e) => form.setData('proponente_nome', e.target.value)} />
                  <Erro msg={form.errors.proponente_nome} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-cnpj">CNPJ do proponente</Label>
                  <DocumentInput id="capt-proj-cnpj" tipo="cnpj" placeholder="Vazio se o grupo ainda não tem" value={form.data.proponente_cnpj} onValueChange={({ masked }) => form.setData('proponente_cnpj', masked)} />
                  <Erro msg={form.errors.proponente_cnpj} />
                </div>
              </FormGrid>
              <div className="flex flex-col gap-1.5">
                <Label>Líder do projeto (opcional)</Label>
                <BuscaLider
                  liderId={form.data.lider_contact_id}
                  liderNome={liderNome}
                  onLider={(c) => { form.setData('lider_contact_id', c?.id ?? null); setLiderNome(c?.nome ?? null); }}
                />
                <Erro msg={form.errors.lider_contact_id} />
              </div>
            </FormSection>            <FormSection title="Valores e prazos">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-solicitado">Valor solicitado</Label>
                  <NumericInputPtBR id="capt-proj-solicitado" value={form.data.valor_solicitado ?? 0} onChange={(n) => form.setData('valor_solicitado', n > 0 ? n : null)} />
                  <Erro msg={form.errors.valor_solicitado} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-aprovado">Valor aprovado</Label>
                  <NumericInputPtBR id="capt-proj-aprovado" value={form.data.valor_aprovado ?? 0} onChange={(n) => form.setData('valor_aprovado', n > 0 ? n : null)} />
                  <Erro msg={form.errors.valor_aprovado} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-inscricao">Inscrição até</Label>
                  <Input id="capt-proj-inscricao" type="date" value={form.data.prazo_inscricao} onChange={(e) => form.setData('prazo_inscricao', e.target.value)} />
                  <Erro msg={form.errors.prazo_inscricao} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-inicio">Início da execução</Label>
                  <Input id="capt-proj-inicio" type="date" value={form.data.execucao_inicio} onChange={(e) => form.setData('execucao_inicio', e.target.value)} />
                  <Erro msg={form.errors.execucao_inicio} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-fim">Fim da execução</Label>
                  <Input id="capt-proj-fim" type="date" min={form.data.execucao_inicio || undefined} value={form.data.execucao_fim} onChange={(e) => form.setData('execucao_fim', e.target.value)} />
                  <Erro msg={form.errors.execucao_fim} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-proj-prestacao">Prestação de contas até</Label>
                  <Input id="capt-proj-prestacao" type="date" value={form.data.prestacao_contas_ate} onChange={(e) => form.setData('prestacao_contas_ate', e.target.value)} />
                  <Erro msg={form.errors.prestacao_contas_ate} />
                </div>
              </FormGrid>
            </FormSection>
          </div>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="capt-proj-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null} aria-describedby={falta ? 'capt-proj-falta' : undefined}>
              {projeto ? 'Salvar projeto' : 'Cadastrar projeto'}
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

/** Quadro por situação (protótipo CaptProjetos · visão "Quadro"). */
function Quadro({ projetos }: { projetos: Projeto[] }) {
  return (
    <div className="overflow-x-auto">
      <Grid cols={5} gap={3} className="min-w-[60rem]">
        {COLUNAS_QUADRO.map((c) => {
          const cartoes = projetos.filter((p) => c.situacoes.includes(p.situacao));
          return (
            <Stack key={c.chave} gap={2} className="rounded-lg bg-muted/40 p-2" aria-label={`Coluna ${c.rotulo}`}>
              <Inline justify="between" className="px-1">
                <Text size="sm" weight="semibold">{c.rotulo}</Text>
                <Badge variant="neutral">{cartoes.length}</Badge>
              </Inline>
              {cartoes.length === 0 ? <Text size="xs" tone="muted" className="px-1">Nenhum projeto</Text> : cartoes.map((p) => <CartaoProjeto key={p.id} p={p} />)}
            </Stack>
          );
        })}
      </Grid>
    </div>
  );
}

/** Próximos prazos de todos os projetos (visão "Prazos"). */
function Prazos({ projetos }: { projetos: Projeto[] }) {
  const lista = projetos.filter((p) => p.proximo_prazo).sort((a, b) => (a.proximo_prazo!.data < b.proximo_prazo!.data ? -1 : 1));
  if (lista.length === 0) return <Text size="sm" tone="muted">Nenhum prazo aberto nos projetos.</Text>;
  return (
    <Card className="p-0">
      <Stack gap={0} divider>
        {lista.map((p) => (
          <Inline key={p.id} gap={4} className="px-4 py-3">
            <Text size="lg" weight="semibold" numeric="tabular" tone={p.proximo_prazo!.urgente ? 'destructive' : 'default'} className="w-24">{dataBr(p.proximo_prazo!.data)}</Text>
            <Text size="sm" weight="medium" className="min-w-0 flex-1">{p.proximo_prazo!.rotulo}</Text>
            <Link href={`/captacao/projetos/${p.id}`} className="w-64 truncate text-sm text-primary underline-offset-4 hover:underline">{p.titulo}</Link>
            <Text size="sm" tone="muted" className="w-40">{p.lider ?? '—'}</Text>
          </Inline>
        ))}
      </Stack>
    </Card>
  );
}

export default function Projetos({ filtros, fontes, pode_editar, situacoes, tipos, instrumentos, areas, dias_urgente, projetos }: Props) {
  const novoNaUrl = typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('novo') === '1';
  const [editando, setEditando] = useState<Projeto | 'novo' | null>(novoNaUrl && pode_editar ? 'novo' : null);
  const [visao, setVisao] = useState<Visao>('lista');
  const urgentes = (projetos ?? []).filter((p) => p.proximo_prazo?.urgente);
  const [mudando, setMudando] = useState<Projeto | null>(null);
  const [busca, setBusca] = useState(filtros.q);
  const primeira = useRef(true);
  const filtrar = (f: Props['filtros']) => {
    router.get('/captacao/projetos', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
  };
  const fonteFiltrada = filtros.fonte ? fontes.find((f) => f.id === filtros.fonte) : undefined;
  useEffect(() => {
    if (primeira.current) { primeira.current = false; return undefined; }
    const t = setTimeout(() => filtrar({ ...filtros, q: busca.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [busca]);

  const filtrado = Boolean(filtros.q || filtros.situacao || filtros.fonte);

  return (
    <div data-screen-label="Captação · Projetos">

      <div data-contract="cabecalho">
        <CaptacaoHeader
          active="projetos"
          title="Projetos"
          subtitle="Do primeiro rascunho à prestação de contas: quem propõe, quanto pede e em que pé está"
          actions={
            <Inline gap={2}>
              <Segmented value={visao} onValueChange={(v) => setVisao(v as Visao)} options={[{ value: 'quadro', label: 'Quadro' }, { value: 'lista', label: 'Lista' }, { value: 'prazos', label: 'Prazos' }]} />
              {pode_editar && <Button onClick={() => setEditando('novo')}><Plus className="size-4" aria-hidden="true" /> Novo projeto</Button>}
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        {urgentes.length > 0 && (
          <Alert data-contract="alerta-prazos">
            <AlertTitle>{urgentes.length === 1 ? '1 prazo' : `${urgentes.length} prazos`} nos próximos {dias_urgente} dias</AlertTitle>
            <AlertDescription>
              {urgentes.map((p) => `${p.proximo_prazo!.rotulo} de ${p.titulo}: ${textoPrazo(p.proximo_prazo!)} (${dataBr(p.proximo_prazo!.data)}).`).join(' ')}
            </AlertDescription>
          </Alert>
        )}
        <div data-contract="filtros" className="flex flex-wrap items-end gap-3">
          <div className="flex w-72 flex-col gap-1.5">
            <Label htmlFor="capt-proj-busca">Buscar</Label>
            <div className="relative">
              <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
              <Input id="capt-proj-busca" className="cw-input-icon-left" placeholder="Título ou proponente" value={busca} onChange={(e) => setBusca(e.target.value)} />
            </div>
          </div>
          <div className="flex w-56 flex-col gap-1.5">
            <Label>Situação</Label>
            <Select value={filtros.situacao || TODAS} onValueChange={(v) => filtrar({ ...filtros, situacao: v === TODAS ? '' : v })}>
              <SelectTrigger aria-label="Filtrar por situação"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODAS}>Todas as situações</SafeSelectItem>
                {situacoes.map((s) => <SafeSelectItem key={s} value={s}>{ROTULO_SITUACAO[s] ?? s}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </div>
          {fonteFiltrada && (
            <Badge variant="info" className="mb-1.5 gap-1.5">
              Fonte: {fonteFiltrada.nome}
              <button type="button" aria-label="Tirar o filtro de fonte" onClick={() => filtrar({ ...filtros, fonte: null })}><X className="size-3" aria-hidden="true" /></button>
            </Badge>
          )}
        </div>
        <div data-contract="lista">
          <Deferred data="projetos" fallback={<Skeleton className="h-40 w-full" />}>
            {visao === 'quadro' ? <Quadro projetos={projetos ?? []} /> : visao === 'prazos' ? <Prazos projetos={projetos ?? []} /> : (
            <DataTable<Projeto>
              columns={colunas(pode_editar, setEditando, setMudando)}
              data={projetos ?? []}
              caption="Projetos de captação"
              rowKey={(p) => p.id}
              emptyMessage={filtrado ? 'Nenhum projeto com estes filtros.' : 'Nenhum projeto cadastrado ainda. Comece pela ideia: a situação anda depois.'}
            />
            )}
          </Deferred>
        </div>
      </Stack>
      {editando && <FormProjeto projeto={editando === 'novo' ? null : editando} tipos={tipos} instrumentos={instrumentos} areas={areas} fontes={fontes} onClose={() => setEditando(null)} />}
      {mudando && <MudarSituacao projeto={mudando} situacoes={situacoes} onClose={() => setMudando(null)} />}
    </div>
  );
}

Projetos.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={[{ label: 'Captação', href: '/captacao/projetos' }, { label: 'Projetos' }]}>{page}</AppShellV2>;