// @memcofre
//   tela: /captacao/prestacao
//   module: Captacao
//   stories: US-CAPT-004 (UC-CAPTC-00..08)
//   permissao: captacao.access · gravar exige captacao.editar
//
// Prestação de contas dos projetos (PT-01 Lista · ADR 0452 onda 4, D6 · MROSC). Plano de trabalho
// com meta e valor previsto; despesa só com nota, comprovante e item do plano; resultado de cada
// meta; prazo com alerta; relatórios de execução do objeto e financeira em PDF. As contas vêm
// prontas do servidor; valores chegam como número e são formatados aqui, em runtime, com Intl.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { FileText, Plus } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import CaptacaoHeader from './_components/CaptacaoHeader';
import { trilhaCaptacao } from './_components/trilhaCaptacao';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { FormGrid, FormSection } from '@/Components/ui/form-section';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';

interface Item {
  id: number;
  numero: number;
  descricao: string;
  meta: string | null;
  previsto: number;
  executado: number;
  saldo: number;
  despesas: number;
  resultado: string | null;
  resultado_em: string | null;
  /** E1-08: `rubrica_tecnologia` = orçada pela tabela aprovada (nunca digitada). */
  origem?: string | null;
}
interface Despesa {
  id: number;
  plano_item_id: number | null;
  item: number | null;
  descricao: string;
  rubrica: string | null;
  numero_nota: string | null;
  fornecedor: string | null;
  fornecedor_cnpj: string | null;
  valor: number;
  pago_em: string;
  comprovante_url: string | null;
  completa: boolean;
}
interface Prazo { prazo: string | null; origem: 'definido' | 'mrosc' | null; estado: string; dias: number | null; entregue_em: string | null }
interface Alerta extends Prazo { projeto_id: number; titulo: string }
interface DadosProjeto {
  projeto: { id: number; titulo: string; situacao: string; execucao_inicio: string | null; execucao_fim: string | null };
  prazo: Prazo;
  financeiro: {
    itens: Item[];
    sem_item: { executado: number; quantas: number };
    previsto: number;
    executado: number;
    recebido: number;
    saldo: number;
    despesas: number;
    incompletas: number;
  };
  despesas: Despesa[];
}
interface Props {
  filtros: { projeto: number | null };
  pode_editar: boolean;
  projetos: { id: number; titulo: string }[];
  alertas?: Alerta[];
  prestacao?: DadosProjeto | null;
}

const NENHUM = '__nenhum__';
const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const hoje = () => new Date().toLocaleDateString('en-CA');
const dataBr = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—');
const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-xs text-destructive">{msg}</p> : null);
type Selo = { rotulo: string; tom: 'success' | 'info' | 'warning' | 'destructive' | 'neutral' };
const SEM_PRAZO: Selo = { rotulo: 'Sem prazo', tom: 'neutral' };
const ESTADO: Record<string, Selo> = {
  entregue: { rotulo: 'Contas entregues', tom: 'success' },
  em_dia: { rotulo: 'No prazo', tom: 'info' },
  vencendo: { rotulo: 'Prazo perto', tom: 'warning' },
  atrasado: { rotulo: 'Atrasada', tom: 'destructive' },
  sem_prazo: SEM_PRAZO,
  fora_do_periodo: { rotulo: 'Ainda não corre', tom: 'neutral' },
};
const diasTexto = (dias: number | null) => {
  if (dias === null) return '';
  if (dias < 0) return `vencida há ${-dias} dia${dias === -1 ? '' : 's'}`;
  if (dias === 0) return 'vence hoje';
  return `faltam ${dias} dia${dias === 1 ? '' : 's'}`;
};

function SeloPrazo({ p }: { p: Prazo }) {
  const e = ESTADO[p.estado] ?? SEM_PRAZO;
  return <Badge variant={e.tom}>{e.rotulo}</Badge>;
}

function Alertas({ alertas, onAbrir }: { alertas: Alerta[]; onAbrir: (id: number) => void }) {
  if (alertas.length === 0) {
    return <p className="text-sm text-muted-foreground">Nenhuma prestação de contas com prazo perto ou vencido.</p>;
  }
  return (
    <ul className="flex flex-col gap-2">
      {alertas.map((a) => (
        <li key={a.projeto_id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-3">
          <div className="flex min-w-0 flex-col">
            <span className="truncate font-medium">{a.titulo}</span>
            <span className="text-xs text-muted-foreground">
              Prazo {dataBr(a.prazo)} · {diasTexto(a.dias)}{a.origem === 'mrosc' ? ' · 90 dias do fim da execução (MROSC)' : ''}
            </span>
          </div>
          <div className="flex items-center gap-2">
            <SeloPrazo p={a} />
            <Button variant="outline" size="sm" onClick={() => onAbrir(a.projeto_id)}>Abrir</Button>
          </div>
        </li>
      ))}
    </ul>
  );
}
/** Prazo, dinheiro recebido contra executado e as pendências do MROSC. */
function Resumo({ d, podeEditar, onEntrega }: { d: DadosProjeto; podeEditar: boolean; onEntrega: () => void }) {
  const f = d.financeiro;
  const numeros: [string, number][] = [
    ['Recebido em dinheiro', f.recebido],
    ['Previsto no plano', f.previsto],
    ['Executado', f.executado],
    ['Saldo', f.saldo],
  ];
  return (
    <section aria-label="Resumo da prestação de contas" className="flex flex-col gap-3 rounded-lg border border-border bg-card px-4 py-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-col">
          <span className="text-sm font-medium">Prazo da prestação de contas</span>
          <span className="text-xs text-muted-foreground">
            {d.prazo.estado === 'entregue'
              ? `Entregue em ${dataBr(d.prazo.entregue_em)}`
              : d.prazo.prazo
                ? `${dataBr(d.prazo.prazo)} · ${diasTexto(d.prazo.dias)}${d.prazo.origem === 'mrosc' ? ' · calculado: 90 dias do fim da execução (MROSC)' : ' · definido no projeto'}`
                : 'Sem prazo: grave o prazo ou o fim da execução no projeto.'}
          </span>
        </div>
        <div className="flex items-center gap-2">
          <SeloPrazo p={d.prazo} />
          {podeEditar && d.prazo.estado !== 'entregue' && <Button variant="outline" size="sm" onClick={onEntrega}>Registrar entrega</Button>}
        </div>
      </div>
      <dl className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {numeros.map(([rotulo, valor]) => (
          <div key={rotulo} className="flex flex-col">
            <dt className="text-xs text-muted-foreground">{rotulo}</dt>
            <dd className={`font-semibold tabular-nums ${rotulo === 'Saldo' && valor < 0 ? 'text-destructive' : ''}`}>{moeda.format(valor)}</dd>
          </div>
        ))}
      </dl>
      {f.incompletas > 0 && (
        <p className="text-sm text-warning-fg">
          {f.incompletas} despesa{f.incompletas === 1 ? '' : 's'} sem nota, comprovante ou item do plano. O MROSC pede os três em cada despesa.
        </p>
      )}
    </section>
  );
}

function PlanoTrabalho({ itens, semItem, podeEditar, onIncluir, onResultado, onTirar }: {
  itens: Item[];
  semItem: { executado: number; quantas: number };
  podeEditar: boolean;
  onIncluir: () => void;
  onResultado: (i: Item) => void;
  onTirar: (i: Item) => void;
}) {
  return (
    <section aria-label="Plano de trabalho" className="flex flex-col gap-2">
      <div className="flex items-center justify-between gap-3">
        <h2 className="text-base font-semibold">Plano de trabalho</h2>
        {podeEditar && <Button variant="outline" size="sm" onClick={onIncluir}><Plus className="size-4" aria-hidden="true" /> Incluir item</Button>}
      </div>
      {itens.length === 0 && <p className="text-sm text-muted-foreground">Sem itens no plano. Inclua as metas do plano de trabalho antes de lançar despesas: cada despesa aponta o item que executa.</p>}
      <ol className="flex flex-col gap-2">
        {itens.map((i) => (
          <li key={i.id} className="flex flex-col gap-2 rounded-lg border border-border bg-card px-4 py-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div className="flex min-w-0 flex-col">
                <span className="font-medium">{i.numero}. {i.descricao}</span>
                {i.origem === 'rubrica_tecnologia' && (
                  <Badge variant="success" className="w-fit" data-contract="selo-tabela-aprovada">Tabela aprovada · valor não digitado</Badge>
                )}
                {i.meta && <span className="text-xs text-muted-foreground">Meta: {i.meta}</span>}
              </div>
              <div className="flex flex-col items-end text-sm tabular-nums">
                <span>{moeda.format(i.executado)} de {moeda.format(i.previsto)}</span>
                <span className={`text-xs ${i.saldo < 0 ? 'text-destructive' : 'text-muted-foreground'}`}>
                  {i.saldo < 0 ? `passou ${moeda.format(-i.saldo)} do previsto` : `saldo ${moeda.format(i.saldo)}`} · {i.despesas} despesa{i.despesas === 1 ? '' : 's'}
                </span>
              </div>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="text-sm">
                {i.resultado
                  ? <><span className="text-muted-foreground">Resultado ({dataBr(i.resultado_em)}): </span>{i.resultado}</>
                  : <span className="text-muted-foreground">Resultado da meta ainda não registrado.</span>}
              </p>
              {podeEditar && (
                <div className="flex gap-1">
                  <Button variant="ghost" size="sm" onClick={() => onResultado(i)}>{i.resultado ? 'Reescrever resultado' : 'Registrar resultado'}</Button>
                  {i.despesas === 0 && <Button variant="ghost" size="sm" onClick={() => onTirar(i)}>Tirar do plano</Button>}
                </div>
              )}
            </div>
          </li>
        ))}
      </ol>
      {semItem.quantas > 0 && (
        <p className="text-sm text-warning-fg">{semItem.quantas} despesa{semItem.quantas === 1 ? '' : 's'} antiga{semItem.quantas === 1 ? '' : 's'} sem item do plano, somando {moeda.format(semItem.executado)}.</p>
      )}
    </section>
  );
}

function colunas(podeEditar: boolean, onRetirar: (d: Despesa) => void): ColumnDef<Despesa, unknown>[] {
  const cols: ColumnDef<Despesa, unknown>[] = [
    { id: 'pago_em', accessorFn: (d) => d.pago_em, header: 'Pago em', cell: ({ row: { original: d } }) => <span className="tabular-nums">{dataBr(d.pago_em)}</span> },
    { id: 'item', accessorFn: (d) => d.item ?? 0, header: 'Item', cell: ({ row: { original: d } }) => <span className="tabular-nums">{d.item ?? '—'}</span> },
    {
      id: 'descricao',
      accessorFn: (d) => d.descricao,
      header: 'Despesa',
      cell: ({ row: { original: d } }) => (
        <div className="flex flex-col">
          <span className="font-medium">{d.descricao}</span>
          <span className="text-xs text-muted-foreground">{d.fornecedor ?? 'fornecedor não informado'}{d.fornecedor_cnpj ? ` · CNPJ ${d.fornecedor_cnpj}` : ''}{d.rubrica ? ` · ${d.rubrica}` : ''}</span>
        </div>
      ),
    },
    {
      id: 'nota',
      accessorFn: (d) => d.numero_nota ?? '',
      header: 'Nota e comprovante',
      cell: ({ row: { original: d } }) => (
        <div className="flex flex-col gap-1">
          <span>{d.numero_nota ? `Nota ${d.numero_nota}` : 'sem nota'}</span>
          {d.comprovante_url
            ? <a className="text-xs text-primary underline-offset-4 hover:underline" href={d.comprovante_url} target="_blank" rel="noreferrer">Ver comprovante</a>
            : <span className="text-xs text-muted-foreground">sem comprovante</span>}
        </div>
      ),
    },
    { id: 'situacao', accessorFn: (d) => (d.completa ? 1 : 0), header: 'MROSC', cell: ({ row: { original: d } }) => <Badge variant={d.completa ? 'success' : 'warning'}>{d.completa ? 'Completa' : 'Falta dado'}</Badge> },
    { id: 'valor', accessorFn: (d) => d.valor, header: 'Valor', cell: ({ row: { original: d } }) => <div className="text-right tabular-nums">{moeda.format(d.valor)}</div> },
  ];
  if (podeEditar) {
    cols.push({
      id: 'acoes',
      header: '',
      enableSorting: false,
      cell: ({ row: { original: d } }) => <div className="flex justify-end"><Button variant="ghost" size="sm" onClick={() => onRetirar(d)}>Retirar</Button></div>,
    });
  }
  return cols;
}
function FormItem({ projetoId, onClose }: { projetoId: number; onClose: () => void }) {
  const form = useForm({ descricao: '', meta: '', valor_previsto: 0 });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/captacao/prestacao/projetos/${projetoId}/plano`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Incluir item no plano de trabalho</SheetTitle>
            <SheetDescription>Cada item é uma meta do plano aprovado, com o valor previsto. As despesas apontam o item que executam.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="capt-item-desc">Item</Label>
              <Input id="capt-item-desc" autoComplete="off" placeholder="Ex.: Oficinas de alongamento" value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
              <Erro msg={form.errors.descricao} />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="capt-item-meta">Meta (opcional)</Label>
              <Textarea id="capt-item-meta" rows={2} placeholder="Ex.: 24 encontros com 20 pessoas cada" value={form.data.meta} onChange={(e) => form.setData('meta', e.target.value)} />
              <Erro msg={form.errors.meta} />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="capt-item-valor">Valor previsto</Label>
              <NumericInputPtBR id="capt-item-valor" value={form.data.valor_previsto} onChange={(n) => form.setData('valor_previsto', n)} />
              <Erro msg={form.errors.valor_previsto} />
            </div>
          </div>
          <SheetFooter>
            <Button type="submit" disabled={form.processing || form.data.descricao.trim().length < 3}>Incluir item</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function FormDespesa({ d, onClose }: { d: DadosProjeto; onClose: () => void }) {
  const form = useForm({
    plano_item_id: '',
    descricao: '',
    rubrica: '',
    numero_nota: '',
    fornecedor: '',
    fornecedor_cnpj: '',
    valor: null as number | null,
    pago_em: hoje(),
    arquivo: null as File | null,
  });
  const inicio = d.projeto.execucao_inicio;
  const fim = d.projeto.execucao_fim && d.projeto.execucao_fim < hoje() ? d.projeto.execucao_fim : hoje();
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/captacao/prestacao/projetos/${d.projeto.id}/despesas`, { preserveScroll: true, forceFormData: true, onSuccess: onClose });
  };
  const falta = !form.data.plano_item_id ? 'Escolha o item do plano de trabalho.'
    : form.data.descricao.trim().length < 3 ? 'Descreva a despesa.'
      : !form.data.numero_nota.trim() ? 'Informe o número da nota ou do recibo.'
        : form.data.fornecedor.trim().length < 2 ? 'Informe quem recebeu o pagamento.'
          : !form.data.valor ? 'Informe o valor.'
            : !form.data.arquivo ? 'Anexe o comprovante.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Lançar despesa</SheetTitle>
            <SheetDescription>Pelo MROSC, toda despesa tem nota, comprovante e o item do plano de trabalho que executa, paga dentro do período de execução.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            <FormSection title="A despesa">
              <div className="flex flex-col gap-1.5">
                <Label>Item do plano de trabalho</Label>
                <Select value={form.data.plano_item_id} onValueChange={(v) => form.setData('plano_item_id', v)}>
                  <SelectTrigger aria-label="Item do plano de trabalho"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>
                    {d.financeiro.itens.map((i) => <SafeSelectItem key={i.id} value={String(i.id)}>{i.numero}. {i.descricao}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
                <Erro msg={form.errors.plano_item_id} />
              </div>
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-desc">Descrição</Label>
                  <Input id="capt-desp-desc" autoComplete="off" value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
                  <Erro msg={form.errors.descricao} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-rubrica">Rubrica (opcional)</Label>
                  <Input id="capt-desp-rubrica" autoComplete="off" placeholder="Ex.: material de consumo" value={form.data.rubrica} onChange={(e) => form.setData('rubrica', e.target.value)} />
                  <Erro msg={form.errors.rubrica} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-valor">Valor</Label>
                  <NumericInputPtBR id="capt-desp-valor" value={form.data.valor ?? 0} onChange={(n) => form.setData('valor', n > 0 ? n : null)} />
                  <Erro msg={form.errors.valor} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-data">Pago em</Label>
                  <Input id="capt-desp-data" type="date" min={inicio ?? undefined} max={fim} value={form.data.pago_em} onChange={(e) => form.setData('pago_em', e.target.value)} />
                  <Erro msg={form.errors.pago_em} />
                </div>
              </FormGrid>
            </FormSection>
            <FormSection title="Nota e comprovante">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-nota">Número da nota ou recibo</Label>
                  <Input id="capt-desp-nota" autoComplete="off" value={form.data.numero_nota} onChange={(e) => form.setData('numero_nota', e.target.value)} />
                  <Erro msg={form.errors.numero_nota} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-forn">Fornecedor</Label>
                  <Input id="capt-desp-forn" autoComplete="off" value={form.data.fornecedor} onChange={(e) => form.setData('fornecedor', e.target.value)} />
                  <Erro msg={form.errors.fornecedor} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-cnpj">CNPJ do fornecedor (opcional)</Label>
                  <Input id="capt-desp-cnpj" autoComplete="off" inputMode="numeric" value={form.data.fornecedor_cnpj} onChange={(e) => form.setData('fornecedor_cnpj', e.target.value)} />
                  <Erro msg={form.errors.fornecedor_cnpj} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-desp-arquivo">Comprovante (PDF ou foto)</Label>
                  <Input id="capt-desp-arquivo" type="file" accept="application/pdf,image/jpeg,image/png,image/webp" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
                  <Erro msg={form.errors.arquivo} />
                </div>
              </FormGrid>
            </FormSection>
          </div>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="capt-desp-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null} aria-describedby={falta ? 'capt-desp-falta' : undefined}>Lançar despesa</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
/** Uma caixa de texto e um botão: resultado da meta ou motivo de tirar da lista. */
function FormTexto({ titulo, descricao, rotulo, campo, minimo, url, acao, destrutivo, inicial, onClose }: {
  titulo: string;
  descricao: string;
  rotulo: string;
  campo: 'resultado' | 'motivo';
  minimo: number;
  url: string;
  acao: string;
  destrutivo?: boolean;
  inicial?: string;
  onClose: () => void;
}) {
  const form = useForm<Record<string, string>>({ [campo]: inicial ?? '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(url, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>{titulo}</SheetTitle>
            <SheetDescription>{descricao}</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-1.5">
            <Label htmlFor="capt-prest-texto">{rotulo}</Label>
            <Textarea id="capt-prest-texto" rows={4} value={form.data[campo]} onChange={(e) => form.setData(campo, e.target.value)} />
            <Erro msg={form.errors[campo]} />
          </div>
          <SheetFooter>
            <Button type="submit" variant={destrutivo ? 'destructive' : 'default'} disabled={form.processing || (form.data[campo] ?? '').trim().length < minimo}>{acao}</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function FormEntrega({ projetoId, onClose }: { projetoId: number; onClose: () => void }) {
  const form = useForm({ entregue_em: hoje() });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/captacao/prestacao/projetos/${projetoId}/entregue`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Registrar entrega da prestação de contas</SheetTitle>
            <SheetDescription>Depois da entrega ao órgão, o projeto sai da lista de prazos.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-1.5">
            <Label htmlFor="capt-prest-entrega">Entregue em</Label>
            <Input id="capt-prest-entrega" type="date" max={hoje()} value={form.data.entregue_em} onChange={(e) => form.setData('entregue_em', e.target.value)} />
            <Erro msg={form.errors.entregue_em} />
          </div>
          <SheetFooter>
            <Button type="submit" disabled={form.processing || !form.data.entregue_em}>Registrar entrega</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

type Painel =
  | { tipo: 'item' }
  | { tipo: 'despesa' }
  | { tipo: 'entrega' }
  | { tipo: 'resultado'; item: Item }
  | { tipo: 'tirar_item'; item: Item }
  | { tipo: 'retirar_despesa'; despesa: Despesa };

export default function Prestacao({ filtros, pode_editar, projetos, alertas, prestacao }: Props) {
  const [painel, setPainel] = useState<Painel | null>(null);
  const fechar = () => setPainel(null);
  const abrir = (id: number | null) => router.get('/captacao/prestacao', id ? { projeto: id } : {}, { preserveState: false, replace: true });
  const id = filtros.projeto;
  const semItens = (prestacao?.financeiro.itens ?? []).length === 0;

  return (
    <div data-screen-label="Captação · Prestação de contas">
      <div data-contract="cabecalho">
        <CaptacaoHeader
          active="prestacao"
          title="Prestação de contas"
          subtitle="Plano de trabalho, despesas com nota e comprovante, resultado das metas e os relatórios do MROSC"
          actions={id ? (
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" asChild><a href={`/captacao/prestacao/projetos/${id}/relatorio-objeto.pdf`} target="_blank" rel="noreferrer"><FileText className="size-4" aria-hidden="true" /> Relatório do objeto</a></Button>
              <Button variant="outline" asChild><a href={`/captacao/prestacao/projetos/${id}/relatorio-financeiro.pdf`} target="_blank" rel="noreferrer"><FileText className="size-4" aria-hidden="true" /> Relatório financeiro</a></Button>
              {pode_editar && prestacao && !semItens && <Button onClick={() => setPainel({ tipo: 'despesa' })}><Plus className="size-4" aria-hidden="true" /> Lançar despesa</Button>}
            </div>
          ) : undefined}
        />
      </div>
      <div className="flex flex-col gap-4 p-4">
        <div data-contract="filtros" className="flex flex-wrap items-end gap-3">
          <div className="flex w-96 max-w-full flex-col gap-1.5">
            <Label>Projeto</Label>
            <Select value={id ? String(id) : NENHUM} onValueChange={(v) => abrir(v === NENHUM ? null : Number(v))}>
              <SelectTrigger aria-label="Escolher o projeto"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={NENHUM}>Escolha um projeto</SafeSelectItem>
                {projetos.map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.titulo}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </div>
        </div>
        <section aria-label="Prazos da prestação de contas" className="flex flex-col gap-2">
          <h2 className="text-base font-semibold">Prazos perto ou vencidos</h2>
          <Deferred data="alertas" fallback={<Skeleton className="h-16 w-full" />}>
            <Alertas alertas={alertas ?? []} onAbrir={(p) => abrir(p)} />
          </Deferred>
        </section>
        {!id && <p className="text-sm text-muted-foreground">{projetos.length === 0 ? 'Cadastre um projeto antes de prestar contas.' : 'Escolha um projeto para ver o plano de trabalho, as despesas e os relatórios.'}</p>}
        {id && (
          <Deferred data="prestacao" fallback={<Skeleton className="h-64 w-full" />}>
            {prestacao ? (
              <div className="flex flex-col gap-4">
                <Resumo d={prestacao} podeEditar={pode_editar} onEntrega={() => setPainel({ tipo: 'entrega' })} />
                <PlanoTrabalho
                  itens={prestacao.financeiro.itens}
                  semItem={prestacao.financeiro.sem_item}
                  podeEditar={pode_editar}
                  onIncluir={() => setPainel({ tipo: 'item' })}
                  onResultado={(item) => setPainel({ tipo: 'resultado', item })}
                  onTirar={(item) => setPainel({ tipo: 'tirar_item', item })}
                />
                <section aria-label="Despesas" className="flex flex-col gap-2" data-contract="lista">
                  <h2 className="text-base font-semibold">Despesas</h2>
                  <DataTable<Despesa>
                    columns={colunas(pode_editar, (despesa) => setPainel({ tipo: 'retirar_despesa', despesa }))}
                    data={prestacao.despesas}
                    caption="Despesas do projeto"
                    rowKey={(d) => d.id}
                    emptyMessage={semItens ? 'Inclua o plano de trabalho para lançar despesas.' : 'Nenhuma despesa lançada ainda.'}
                  />
                </section>
              </div>
            ) : <p className="text-sm text-muted-foreground">Projeto não encontrado.</p>}
          </Deferred>
        )}
      </div>
      {painel?.tipo === 'item' && id && <FormItem projetoId={id} onClose={fechar} />}
      {painel?.tipo === 'despesa' && prestacao && <FormDespesa d={prestacao} onClose={fechar} />}
      {painel?.tipo === 'entrega' && id && <FormEntrega projetoId={id} onClose={fechar} />}
      {painel?.tipo === 'resultado' && (
        <FormTexto
          titulo={`Resultado do item ${painel.item.numero}`}
          descricao={painel.item.meta ? `Meta: ${painel.item.meta}` : painel.item.descricao}
          rotulo="O que foi alcançado"
          campo="resultado"
          minimo={5}
          inicial={painel.item.resultado ?? ''}
          url={`/captacao/prestacao/plano/${painel.item.id}/resultado`}
          acao="Registrar resultado"
          onClose={fechar}
        />
      )}
      {painel?.tipo === 'tirar_item' && (
        <FormTexto
          titulo="Tirar item do plano"
          descricao={`${painel.item.numero}. ${painel.item.descricao}. O item não é apagado: sai do plano e o motivo fica guardado.`}
          rotulo="Motivo"
          campo="motivo"
          minimo={5}
          url={`/captacao/prestacao/plano/${painel.item.id}/remover`}
          acao="Tirar do plano"
          destrutivo
          onClose={fechar}
        />
      )}
      {painel?.tipo === 'retirar_despesa' && (
        <FormTexto
          titulo="Retirar despesa da lista"
          descricao={`${painel.despesa.descricao}, ${moeda.format(painel.despesa.valor)} em ${dataBr(painel.despesa.pago_em)}. A despesa e o comprovante continuam guardados; só saem da prestação de contas.`}
          rotulo="Motivo"
          campo="motivo"
          minimo={5}
          url={`/captacao/prestacao/despesas/${painel.despesa.id}/remover`}
          acao="Retirar despesa"
          destrutivo
          onClose={fechar}
        />
      )}
    </div>
  );
}

Prestacao.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaCaptacao('Prestação de contas')}>{page}</AppShellV2>;