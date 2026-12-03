// @memcofre
//   tela: /captacao/aportes
//   module: Captacao
//   stories: US-CAPT-003 (UC-CAPTA-00..06)
//   permissao: captacao.access · lançar e retirar exigem captacao.editar
//
// Aportes dos projetos (PT-01 Lista · ADR 0452 D4/D8, onda 3). Cada recurso que entra num projeto:
// dinheiro, bens, serviços ou horas de voluntário. O resumo compara o total captado com o aprovado,
// numa conta só, feita no servidor. Aporte não se apaga: sai da lista com motivo. Valores chegam
// como número e são formatados aqui, em runtime, com Intl (nunca texto fixo de moeda).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Plus } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import CaptacaoHeader from './_components/CaptacaoHeader';
import { trilhaCaptacao } from './_components/trilhaCaptacao';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { FormGrid, FormSection } from '@/Components/ui/form-section';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';

interface Aporte {
  id: number;
  projeto_id: number;
  projeto: string;
  fonte: string | null;
  natureza: string;
  doador: string | null;
  descricao: string | null;
  valor: number;
  horas: number | null;
  recebido_em: string;
}
interface Resumo {
  projeto_id: number;
  titulo: string;
  aprovado: number | null;
  captado: number;
  dinheiro: number;
  horas: number;
  quantos: number;
}
interface Opcao { id: number; titulo?: string; nome?: string }
interface Props {
  filtros: { projeto: number | null; natureza: string };
  pode_editar: boolean;
  naturezas: string[];
  projetos: Opcao[];
  fontes: Opcao[];
  resumo?: Resumo[];
  aportes?: Aporte[];
}
interface ContatoOpcao { id: number; nome: string }

const TODOS = '__todos__';
const SEM = '__sem__';
const ROTULO_NATUREZA: Record<string, string> = {
  financeiro: 'Dinheiro',
  bens: 'Bens',
  servicos: 'Serviços',
  horas_voluntarias: 'Horas de voluntário',
};
const TOM_NATUREZA: Record<string, 'success' | 'info' | 'secondary' | 'warning'> = {
  financeiro: 'success',
  bens: 'info',
  servicos: 'secondary',
  horas_voluntarias: 'warning',
};
const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const numero = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
const porcento = new Intl.NumberFormat('pt-BR', { style: 'percent', maximumFractionDigits: 0 });
const hoje = () => new Date().toLocaleDateString('en-CA');
const dataBr = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—');
const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-xs text-destructive">{msg}</p> : null);

/** Captado contra aprovado de um projeto. Sem aprovação, mostra só o captado. */
function LinhaResumo({ r }: { r: Resumo }) {
  const parte = r.aprovado && r.aprovado > 0 ? r.captado / r.aprovado : null;
  const falta = r.aprovado !== null ? r.aprovado - r.captado : null;
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-3">
      <div className="flex min-w-0 flex-col">
        <span className="truncate font-medium">{r.titulo}</span>
        <span className="text-xs text-muted-foreground">
          {r.quantos} aporte{r.quantos === 1 ? '' : 's'} · em dinheiro {moeda.format(r.dinheiro)}{r.horas > 0 ? ` · ${numero.format(r.horas)} h de voluntário` : ''}
        </span>
      </div>
      <div className="flex items-center gap-3 tabular-nums">
        <div className="flex flex-col items-end">
          <span className="font-semibold">{moeda.format(r.captado)}</span>
          <span className="text-xs text-muted-foreground">{r.aprovado === null ? 'projeto sem valor aprovado' : `de ${moeda.format(r.aprovado)} aprovado`}</span>
        </div>
        {parte !== null && (
          <Badge variant={parte >= 1 ? 'success' : 'info'}>
            {parte >= 1 ? 'Meta atingida' : `${porcento.format(parte)} · faltam ${moeda.format(falta ?? 0)}`}
          </Badge>
        )}
      </div>
    </div>
  );
}

function colunas(podeEditar: boolean, onRemover: (a: Aporte) => void): ColumnDef<Aporte, unknown>[] {
  const cols: ColumnDef<Aporte, unknown>[] = [
    { id: 'recebido_em', accessorFn: (a) => a.recebido_em, header: 'Entrou em', cell: ({ row: { original: a } }) => <span className="tabular-nums">{dataBr(a.recebido_em)}</span> },
    {
      id: 'projeto',
      accessorFn: (a) => a.projeto,
      header: 'Projeto',
      cell: ({ row: { original: a } }) => (
        <div className="flex flex-col">
          <Link href={`/captacao/projetos?q=${encodeURIComponent(a.projeto)}`} className="font-medium text-primary underline-offset-4 hover:underline">{a.projeto}</Link>
          {a.descricao && <span className="text-xs text-muted-foreground">{a.descricao}</span>}
        </div>
      ),
    },
    { id: 'natureza', accessorFn: (a) => ROTULO_NATUREZA[a.natureza] ?? a.natureza, header: 'O que entrou', cell: ({ row: { original: a } }) => <Badge variant={TOM_NATUREZA[a.natureza] ?? 'neutral'}>{ROTULO_NATUREZA[a.natureza] ?? a.natureza}</Badge> },
    {
      id: 'origem',
      accessorFn: (a) => a.fonte ?? a.doador ?? '',
      header: 'Fonte e doador',
      cell: ({ row: { original: a } }) => (
        <div className="flex flex-col">
          <span>{a.fonte ?? '—'}</span>
          {a.doador && <span className="text-xs text-muted-foreground">doador {a.doador}</span>}
        </div>
      ),
    },
    {
      id: 'valor',
      accessorFn: (a) => a.valor,
      header: 'Valor',
      cell: ({ row: { original: a } }) => (
        <div className="flex flex-col items-end tabular-nums">
          <span>{moeda.format(a.valor)}</span>
          {a.horas !== null && <span className="text-xs text-muted-foreground">{numero.format(a.horas)} h{a.valor > 0 ? ' · valor estimado' : ''}</span>}
          {a.horas === null && a.natureza !== 'financeiro' && <span className="text-xs text-muted-foreground">valor estimado</span>}
        </div>
      ),
    },
  ];
  if (podeEditar) {
    cols.push({
      id: 'acoes',
      header: '',
      enableSorting: false,
      cell: ({ row: { original: a } }) => <div className="flex justify-end"><Button variant="ghost" size="sm" onClick={() => onRemover(a)}>Retirar</Button></div>,
    });
  }
  return cols;
}
function BuscaDoador({ doadorId, doadorNome, onDoador }: { doadorId: number | null; doadorNome: string | null; onDoador: (c: ContatoOpcao | null) => void }) {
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
      {doadorId !== null && (
        <div className="flex items-center justify-between rounded-md border border-border px-3 py-2 text-sm">
          <span>{doadorNome ?? 'Contato escolhido'}</span>
          <Button type="button" variant="ghost" size="sm" onClick={() => onDoador(null)}>Tirar doador</Button>
        </div>
      )}
      <Command shouldFilter={false} className="rounded-lg border border-border">
        <CommandInput aria-label="Buscar doador nos contatos" placeholder="Buscar contato pelo nome" value={termo} onValueChange={setTermo} />
        <CommandList>
          <CommandEmpty>{carregando ? 'Buscando…' : 'Nenhum contato encontrado. Cadastre a pessoa ou a empresa em Contatos.'}</CommandEmpty>
          <CommandGroup>
            {contatos.map((c) => (
              <CommandItem key={c.id} value={String(c.id)} onSelect={() => onDoador(doadorId === c.id ? null : c)} data-checked={doadorId === c.id}>
                {c.nome}{doadorId === c.id ? ' · escolhido' : ''}
              </CommandItem>
            ))}
          </CommandGroup>
        </CommandList>
      </Command>
    </div>
  );
}

function FormAporte({ projetoInicial, projetos, fontes, naturezas, onClose }: { projetoInicial: number | null; projetos: Opcao[]; fontes: Opcao[]; naturezas: string[]; onClose: () => void }) {
  const [doadorNome, setDoadorNome] = useState<string | null>(null);
  const form = useForm({
    projeto_id: projetoInicial ? String(projetoInicial) : '',
    natureza: '',
    fonte_id: '',
    contact_id: null as number | null,
    descricao: '',
    valor: null as number | null,
    horas: '',
    recebido_em: hoje(),
  });
  const ehHoras = form.data.natureza === 'horas_voluntarias';
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      projeto_id: Number(d.projeto_id),
      fonte_id: d.fonte_id ? Number(d.fonte_id) : null,
      descricao: d.descricao.trim() || null,
      horas: ehHoras && d.horas ? Number(d.horas.replace(',', '.')) : null,
    }));
    form.post('/captacao/aportes', { preserveScroll: true, onSuccess: onClose });
  };
  const falta = !form.data.projeto_id ? 'Escolha o projeto.'
    : !form.data.natureza ? 'Escolha o que entrou.'
      : ehHoras && !form.data.horas ? 'Informe as horas de voluntário.'
        : ehHoras && !form.data.descricao.trim() ? 'Descreva o trabalho voluntário.'
          : !ehHoras && !form.data.valor ? 'Informe o valor.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Lançar aporte</SheetTitle>
            <SheetDescription>Tudo que entrou no projeto: dinheiro, bens doados, serviços ou horas de voluntário. Bens, serviços e horas entram pelo valor estimado.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            <FormSection title="O que entrou">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label>Projeto</Label>
                  <Select value={form.data.projeto_id} onValueChange={(v) => form.setData('projeto_id', v)}>
                    <SelectTrigger aria-label="Projeto do aporte"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>
                      {projetos.map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.titulo}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.projeto_id} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label>Natureza</Label>
                  <Select value={form.data.natureza} onValueChange={(v) => form.setData('natureza', v)}>
                    <SelectTrigger aria-label="Natureza do aporte"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>
                      {naturezas.map((n) => <SafeSelectItem key={n} value={n}>{ROTULO_NATUREZA[n] ?? n}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.natureza} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-aporte-valor">{ehHoras ? 'Valor estimado (opcional)' : form.data.natureza && form.data.natureza !== 'financeiro' ? 'Valor estimado' : 'Valor'}</Label>
                  <NumericInputPtBR id="capt-aporte-valor" value={form.data.valor ?? 0} onChange={(n) => form.setData('valor', n > 0 ? n : null)} />
                  <Erro msg={form.errors.valor} />
                </div>
                {ehHoras && (
                  <div className="flex flex-col gap-1.5">
                    <Label htmlFor="capt-aporte-horas">Horas</Label>
                    <Input id="capt-aporte-horas" inputMode="decimal" autoComplete="off" value={form.data.horas} onChange={(e) => form.setData('horas', e.target.value)} />
                    <Erro msg={form.errors.horas} />
                  </div>
                )}
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-aporte-data">Entrou em</Label>
                  <Input id="capt-aporte-data" type="date" max={hoje()} value={form.data.recebido_em} onChange={(e) => form.setData('recebido_em', e.target.value)} />
                  <Erro msg={form.errors.recebido_em} />
                </div>
              </FormGrid>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-aporte-desc">{ehHoras ? 'Trabalho voluntário' : 'Descrição (opcional)'}</Label>
                <Textarea id="capt-aporte-desc" rows={2} placeholder={ehHoras ? 'O que foi feito e por quem, sem dado de saúde' : 'Ex.: cestas doadas, sala cedida, parcela do edital'} value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
                <Erro msg={form.errors.descricao} />
              </div>
            </FormSection>
            <FormSection title="De onde veio">
              <div className="flex flex-col gap-1.5">
                <Label>Fonte (opcional)</Label>
                <Select value={form.data.fonte_id || SEM} onValueChange={(v) => form.setData('fonte_id', v === SEM ? '' : v)}>
                  <SelectTrigger aria-label="Fonte do aporte"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SafeSelectItem value={SEM}>Sem fonte cadastrada</SafeSelectItem>
                    {fontes.map((f) => <SafeSelectItem key={f.id} value={String(f.id)}>{f.nome}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
                <Erro msg={form.errors.fonte_id} />
              </div>
              <div className="flex flex-col gap-1.5">
                <Label>Doador (opcional)</Label>
                <BuscaDoador
                  doadorId={form.data.contact_id}
                  doadorNome={doadorNome}
                  onDoador={(c) => { form.setData('contact_id', c?.id ?? null); setDoadorNome(c?.nome ?? null); }}
                />
                <Erro msg={form.errors.contact_id} />
              </div>
            </FormSection>
          </div>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="capt-aporte-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null} aria-describedby={falta ? 'capt-aporte-falta' : undefined}>Lançar aporte</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
function RetirarAporte({ aporte, onClose }: { aporte: Aporte; onClose: () => void }) {
  const form = useForm({ motivo: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/captacao/aportes/${aporte.id}/remover`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Retirar aporte da lista</SheetTitle>
            <SheetDescription>
              {ROTULO_NATUREZA[aporte.natureza] ?? aporte.natureza} de {moeda.format(aporte.valor)} em {dataBr(aporte.recebido_em)}, no projeto {aporte.projeto}. O aporte não é apagado: sai da lista e do total, e o motivo fica guardado.
            </SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-1.5">
            <Label htmlFor="capt-aporte-motivo">Motivo</Label>
            <Textarea id="capt-aporte-motivo" rows={3} placeholder="Ex.: lançado em dobro, valor errado" value={form.data.motivo} onChange={(e) => form.setData('motivo', e.target.value)} />
            <Erro msg={form.errors.motivo} />
          </div>
          <SheetFooter>
            <Button type="submit" variant="destructive" disabled={form.processing || form.data.motivo.trim().length < 5}>Retirar aporte</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

export default function Aportes({ filtros, pode_editar, naturezas, projetos, fontes, resumo, aportes }: Props) {
  const [lancando, setLancando] = useState(false);
  const [retirando, setRetirando] = useState<Aporte | null>(null);
  const filtrar = (f: { projeto: number | null; natureza: string }) => {
    router.get('/captacao/aportes', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
  };
  const filtrado = Boolean(filtros.projeto || filtros.natureza);
  const semProjeto = projetos.length === 0;

  return (
    <div data-screen-label="Captação · Aportes">
      <div data-contract="cabecalho">
        <CaptacaoHeader
          active="aportes"
          title="Aportes"
          subtitle="O que já entrou em cada projeto (dinheiro, bens, serviços e horas de voluntário) contra o valor aprovado"
          actions={pode_editar && !semProjeto ? <Button onClick={() => setLancando(true)}><Plus className="size-4" aria-hidden="true" /> Lançar aporte</Button> : undefined}
        />
      </div>
      <div className="flex flex-col gap-4 p-4">
        <div data-contract="filtros" className="flex flex-wrap items-end gap-3">
          <div className="flex w-80 flex-col gap-1.5">
            <Label>Projeto</Label>
            <Select value={filtros.projeto ? String(filtros.projeto) : TODOS} onValueChange={(v) => filtrar({ ...filtros, projeto: v === TODOS ? null : Number(v) })}>
              <SelectTrigger aria-label="Filtrar por projeto"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODOS}>Todos os projetos</SafeSelectItem>
                {projetos.map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.titulo}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </div>
          <div className="flex w-56 flex-col gap-1.5">
            <Label>O que entrou</Label>
            <Select value={filtros.natureza || TODOS} onValueChange={(v) => filtrar({ ...filtros, natureza: v === TODOS ? '' : v })}>
              <SelectTrigger aria-label="Filtrar por natureza"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODOS}>Tudo</SafeSelectItem>
                {naturezas.map((n) => <SafeSelectItem key={n} value={n}>{ROTULO_NATUREZA[n] ?? n}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </div>
        </div>
        <section aria-label="Captado contra aprovado" className="flex flex-col gap-2">
          <Deferred data="resumo" fallback={<Skeleton className="h-16 w-full" />}>
            {(resumo ?? []).length === 0
              ? <p className="text-sm text-muted-foreground">{semProjeto ? 'Cadastre um projeto antes de lançar aportes.' : 'Nenhum aporte lançado ainda. O total captado aparece aqui, projeto a projeto.'}</p>
              : (resumo ?? []).map((r) => <LinhaResumo key={r.projeto_id} r={r} />)}
          </Deferred>
        </section>
        <div data-contract="lista">
          <Deferred data="aportes" fallback={<Skeleton className="h-40 w-full" />}>
            <DataTable<Aporte>
              columns={colunas(pode_editar, setRetirando)}
              data={aportes ?? []}
              caption="Aportes dos projetos"
              rowKey={(a) => a.id}
              emptyMessage={filtrado ? 'Nenhum aporte com estes filtros.' : 'Nenhum aporte lançado ainda.'}
            />
          </Deferred>
        </div>
      </div>
      {lancando && <FormAporte projetoInicial={filtros.projeto} projetos={projetos} fontes={fontes} naturezas={naturezas} onClose={() => setLancando(false)} />}
      {retirando && <RetirarAporte aporte={retirando} onClose={() => setRetirando(null)} />}
    </div>
  );
}

Aportes.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaCaptacao('Aportes')}>{page}</AppShellV2>;