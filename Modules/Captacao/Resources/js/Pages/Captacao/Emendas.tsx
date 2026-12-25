// @memcofre
//   tela: /captacao/emendas
//   module: Captacao
//   stories: US-CAPT-006 (UC-CAPTE-00..06) · US-CAPT-008 (UC-CAPTE-07)
//   permissao: captacao.access · cadastrar, editar, mudar situação e registrar pendência exigem captacao.editar
//
// Emendas parlamentares até o pagamento (PT-01 Lista · ADR 0452, recorte do lote C2). Deputado,
// indicação, beneficiária (município ou entidade, em texto), valor indicado e pago, situação da
// indicação à prestação de contas, cadastro no SIGEF/SC Transferências e as pendências que o órgão
// aponta, com prazo. O envio ao SIGEF continua no sistema do Estado. Valores formatados em runtime.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Plus, Search, X } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import CaptacaoHeader from './_components/CaptacaoHeader';
import { trilhaCaptacao } from './_components/trilhaCaptacao';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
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

interface Pendencia { id: number; descricao: string; prazo: string | null; resolvida_em: string | null }
interface Emenda {
  id: number;
  numero: string;
  ano: number;
  deputado_nome: string;
  deputado_partido: string | null;
  indicada_em: string | null;
  objeto: string | null;
  beneficiaria_tipo: string;
  beneficiaria_nome: string;
  beneficiaria_cnpj: string | null;
  valor_indicado: number;
  valor_pago: number | null;
  situacao: string;
  situacao_desde: string | null;
  sigef_numero: string | null;
  sigef_cadastrada_em: string | null;
  prestacao_contas_ate: string | null;
  projeto_id: number | null;
  projeto: string | null;
  fonte_id: number | null;
  pendencias: Pendencia[];
}
interface Opcao { id: number; nome: string }
interface Props {
  filtros: { q: string; situacao: string; projeto: number | null; fonte: number | null };
  pode_editar: boolean;
  situacoes: string[];
  beneficiarias: string[];
  projetos: Opcao[];
  fontes: Opcao[];
  emendas?: Emenda[];
}
type Tom = 'neutral' | 'info' | 'warning' | 'success' | 'danger' | 'secondary' | 'outline';

const TODAS = '__todas__';
const SEM = '__sem__';
const ROTULO_SITUACAO: Record<string, string> = {
  indicada: 'Indicada',
  cadastrada_sigef: 'Cadastrada no SIGEF',
  em_analise: 'Em análise',
  com_pendencia: 'Com pendência',
  aprovada: 'Aprovada',
  empenhada: 'Empenhada',
  paga: 'Paga',
  prestada_contas: 'Contas prestadas',
  cancelada: 'Cancelada',
};
const TOM_SITUACAO: Record<string, Tom> = {
  indicada: 'neutral',
  cadastrada_sigef: 'secondary',
  em_analise: 'info',
  com_pendencia: 'warning',
  aprovada: 'info',
  empenhada: 'info',
  paga: 'success',
  prestada_contas: 'outline',
  cancelada: 'danger',
};
const ROTULO_BENEFICIARIA: Record<string, string> = { municipio: 'Município', entidade: 'Entidade' };
const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const hoje = () => new Date().toLocaleDateString('en-CA');
const dataBr = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—');
const diasAte = (d: string) => Math.round((new Date(`${d}T00:00:00`).getTime() - new Date(`${hoje()}T00:00:00`).getTime()) / 86_400_000);
const abertas = (e: Emenda) => e.pendencias.filter((p) => p.resolvida_em === null);
const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-xs text-destructive">{msg}</p> : null);

/** Prazo: vencido, perto (até 15 dias) ou só a data. */
function Prazo({ data, rotulo }: { data: string; rotulo: string }) {
  const dias = diasAte(data);
  if (dias < 0) return <Badge variant="danger">{rotulo} vencido em {dataBr(data)}</Badge>;
  if (dias <= 15) return <Badge variant="warning">{rotulo}: {dias === 0 ? 'vence hoje' : `faltam ${dias} dia${dias === 1 ? '' : 's'}`}</Badge>;
  return <span className="text-xs text-muted-foreground tabular-nums">{rotulo} até {dataBr(data)}</span>;
}

function Prazos({ e }: { e: Emenda }) {
  const pend = abertas(e);
  const proxima = pend.map((p) => p.prazo).filter((d): d is string => d !== null).sort()[0];
  const contasAbertas = e.prestacao_contas_ate && !['prestada_contas', 'cancelada'].includes(e.situacao);
  if (pend.length === 0 && !contasAbertas) return <span className="text-muted-foreground">—</span>;
  return (
    <div className="flex flex-col items-start gap-1">
      {pend.length > 0 && <span className="text-sm">{pend.length} pendência{pend.length === 1 ? '' : 's'} aberta{pend.length === 1 ? '' : 's'}</span>}
      {proxima && <Prazo data={proxima} rotulo="Pendência" />}
      {contasAbertas && e.prestacao_contas_ate && <Prazo data={e.prestacao_contas_ate} rotulo="Prestação de contas" />}
    </div>
  );
}

function colunas(podeEditar: boolean, acoes: { editar: (e: Emenda) => void; situacao: (e: Emenda) => void; pendencias: (e: Emenda) => void }): ColumnDef<Emenda, unknown>[] {
  const cols: ColumnDef<Emenda, unknown>[] = [
    {
      id: 'emenda',
      accessorFn: (e) => `${e.ano}-${e.numero}`,
      header: 'Emenda',
      cell: ({ row: { original: e } }) => (
        <div className="flex flex-col">
          <span className="font-medium tabular-nums">nº {e.numero}/{e.ano}</span>
          <span className="text-xs text-muted-foreground">{e.deputado_nome}{e.deputado_partido ? ` (${e.deputado_partido})` : ''}</span>
        </div>
      ),
    },
    {
      id: 'beneficiaria',
      accessorFn: (e) => e.beneficiaria_nome,
      header: 'Beneficiária',
      cell: ({ row: { original: e } }) => (
        <div className="flex flex-col">
          <span>{e.beneficiaria_nome}</span>
          <span className="text-xs text-muted-foreground">{ROTULO_BENEFICIARIA[e.beneficiaria_tipo] ?? e.beneficiaria_tipo}{e.beneficiaria_cnpj ? ` · ${e.beneficiaria_cnpj}` : ''}</span>
          {e.projeto && (
            <Link href={`/captacao/projetos?q=${encodeURIComponent(e.projeto)}`} className="text-xs text-primary underline-offset-4 hover:underline">Projeto: {e.projeto}</Link>
          )}
        </div>
      ),
    },
    {
      id: 'valor',
      accessorFn: (e) => e.valor_indicado,
      header: 'Indicado / pago',
      cell: ({ row: { original: e } }) => (
        <div className="flex flex-col tabular-nums">
          <span>{moeda.format(e.valor_indicado)}</span>
          <span className="text-xs text-muted-foreground">{e.valor_pago === null ? 'ainda não pago' : `pago ${moeda.format(e.valor_pago)}`}</span>
        </div>
      ),
    },
    {
      id: 'situacao',
      accessorFn: (e) => e.situacao,
      header: 'Situação',
      cell: ({ row: { original: e } }) => (
        <div className="flex flex-col items-start gap-0.5">
          <Badge variant={TOM_SITUACAO[e.situacao] ?? 'neutral'}>{ROTULO_SITUACAO[e.situacao] ?? e.situacao}</Badge>
          {e.situacao_desde && <span className="text-xs text-muted-foreground tabular-nums">desde {dataBr(e.situacao_desde)}</span>}
        </div>
      ),
    },
    {
      id: 'sigef',
      accessorFn: (e) => e.sigef_numero ?? '',
      header: 'SIGEF/SC Transferências',
      cell: ({ row: { original: e } }) => (e.sigef_numero
        ? <div className="flex flex-col tabular-nums"><span>{e.sigef_numero}</span><span className="text-xs text-muted-foreground">{dataBr(e.sigef_cadastrada_em)}</span></div>
        : <span className="text-muted-foreground">não cadastrada</span>),
    },
    { id: 'prazos', accessorFn: (e) => abertas(e).length, header: 'Pendências e prazos', cell: ({ row: { original: e } }) => <Prazos e={e} /> },
  ];
  if (podeEditar) {
    cols.push({
      id: 'acoes',
      header: '',
      enableSorting: false,
      cell: ({ row: { original: e } }) => (
        <div className="flex justify-end gap-1">
          <Button variant="ghost" size="sm" onClick={() => acoes.situacao(e)}>Situação</Button>
          <Button variant="ghost" size="sm" onClick={() => acoes.pendencias(e)}>Pendências</Button>
          <Button variant="ghost" size="sm" onClick={() => acoes.editar(e)}>Editar</Button>
        </div>
      ),
    });
  }
  return cols;
}
function MudarSituacao({ emenda, situacoes, onClose }: { emenda: Emenda; situacoes: string[]; onClose: () => void }) {
  const form = useForm({
    situacao: emenda.situacao,
    sigef_numero: emenda.sigef_numero ?? '',
    sigef_cadastrada_em: emenda.sigef_cadastrada_em ?? '',
    valor_pago: emenda.valor_pago,
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      situacao: d.situacao,
      sigef_numero: d.sigef_numero.trim() || null,
      sigef_cadastrada_em: d.sigef_cadastrada_em || null,
      valor_pago: d.valor_pago,
    }));
    form.post(`/captacao/emendas/${emenda.id}/situacao`, { preserveScroll: true, onSuccess: onClose });
  };
  const pedeSigef = form.data.situacao === 'cadastrada_sigef';
  const pedePago = form.data.situacao === 'paga';
  const falta = pedeSigef && !form.data.sigef_numero.trim() ? 'Informe o número do cadastro no SIGEF.'
    : pedePago && !form.data.valor_pago ? 'Informe o valor pago.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Situação da emenda</SheetTitle>
            <SheetDescription>Emenda nº {emenda.numero}/{emenda.ano}, {emenda.deputado_nome}. A data da mudança fica registrada.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            <div className="flex flex-col gap-1.5">
              <Label>Situação</Label>
              <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
                <SelectTrigger aria-label="Nova situação da emenda"><SelectValue /></SelectTrigger>
                <SelectContent>
                  {situacoes.map((s) => <SafeSelectItem key={s} value={s}>{ROTULO_SITUACAO[s] ?? s}</SafeSelectItem>)}
                </SelectContent>
              </Select>
              <Erro msg={form.errors.situacao} />
            </div>
            {pedeSigef && (
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-sit-sigef">Nº do cadastro no SIGEF</Label>
                  <Input id="capt-emenda-sit-sigef" autoComplete="off" value={form.data.sigef_numero} onChange={(e) => form.setData('sigef_numero', e.target.value)} />
                  <Erro msg={form.errors.sigef_numero} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-sit-sigef-data">Cadastrada em</Label>
                  <Input id="capt-emenda-sit-sigef-data" type="date" value={form.data.sigef_cadastrada_em} onChange={(e) => form.setData('sigef_cadastrada_em', e.target.value)} />
                </div>
              </FormGrid>
            )}
            {pedePago && (
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-emenda-sit-pago">Valor pago</Label>
                <NumericInputPtBR id="capt-emenda-sit-pago" value={form.data.valor_pago ?? 0} onChange={(n) => form.setData('valor_pago', n > 0 ? n : null)} />
                <Erro msg={form.errors.valor_pago} />
              </div>
            )}
          </div>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="capt-emenda-sit-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null || form.data.situacao === emenda.situacao} aria-describedby={falta ? 'capt-emenda-sit-falta' : undefined}>Mudar situação</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function Pendencias({ emenda, podeEditar, onClose }: { emenda: Emenda; podeEditar: boolean; onClose: () => void }) {
  const form = useForm({ descricao: '', prazo: '' });
  const [resolvendo, setResolvendo] = useState<number | null>(null);
  const registrar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ descricao: d.descricao.trim(), prazo: d.prazo || null }));
    form.post(`/captacao/emendas/${emenda.id}/pendencias`, { preserveScroll: true, onSuccess: () => form.reset() });
  };
  const resolver = (p: Pendencia) => {
    setResolvendo(p.id);
    router.post(`/captacao/emendas/${emenda.id}/pendencias/${p.id}/resolver`, {}, { preserveScroll: true, onFinish: () => setResolvendo(null) });
  };

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Pendências no SIGEF/SC Transferências</SheetTitle>
          <SheetDescription>O que o órgão pediu para a emenda nº {emenda.numero}/{emenda.ano} andar, com o prazo de cada item. Pendência resolvida continua aqui.</SheetDescription>
        </SheetHeader>
        <div className="mx-4 flex flex-col gap-4">
          <ul className="flex flex-col gap-2" aria-label="Pendências da emenda">
            {emenda.pendencias.length === 0 && <li className="text-sm text-muted-foreground">Nenhuma pendência registrada.</li>}
            {emenda.pendencias.map((p) => (
              <li key={p.id} className="flex items-start justify-between gap-3 rounded-md border border-border px-3 py-2">
                <div className="flex flex-col gap-1">
                  <span className="text-sm">{p.descricao}</span>
                  {p.resolvida_em
                    ? <Badge variant="success">Resolvida em {dataBr(p.resolvida_em)}</Badge>
                    : p.prazo ? <Prazo data={p.prazo} rotulo="Prazo" /> : <span className="text-xs text-muted-foreground">sem prazo</span>}
                </div>
                {podeEditar && !p.resolvida_em && (
                  <Button type="button" variant="outline" size="sm" disabled={resolvendo === p.id} onClick={() => resolver(p)}>Marcar resolvida</Button>
                )}
              </li>
            ))}
          </ul>
          {podeEditar && (
            <form onSubmit={registrar}>
              <FormSection title="Nova pendência">
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-pend-desc">O que o órgão pediu</Label>
                  <Textarea id="capt-pend-desc" rows={2} placeholder="Ex.: certidão negativa vencida, plano de trabalho sem cronograma" value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
                  <Erro msg={form.errors.descricao} />
                </div>
                <div className="flex items-end gap-3">
                  <div className="flex flex-col gap-1.5">
                    <Label htmlFor="capt-pend-prazo">Prazo</Label>
                    <Input id="capt-pend-prazo" type="date" value={form.data.prazo} onChange={(e) => form.setData('prazo', e.target.value)} />
                  </div>
                  <Button type="submit" disabled={form.processing || !form.data.descricao.trim()}>Registrar pendência</Button>
                </div>
              </FormSection>
            </form>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}
function FormEmenda({ emenda, beneficiarias, projetos, fontes, onClose }: { emenda: Emenda | null; beneficiarias: string[]; projetos: Opcao[]; fontes: Opcao[]; onClose: () => void }) {
  const form = useForm({
    numero: emenda?.numero ?? '',
    ano: emenda ? String(emenda.ano) : String(new Date().getFullYear()),
    deputado_nome: emenda?.deputado_nome ?? '',
    deputado_partido: emenda?.deputado_partido ?? '',
    indicada_em: emenda?.indicada_em ?? '',
    objeto: emenda?.objeto ?? '',
    beneficiaria_tipo: emenda?.beneficiaria_tipo ?? '',
    beneficiaria_nome: emenda?.beneficiaria_nome ?? '',
    beneficiaria_cnpj: emenda?.beneficiaria_cnpj ?? '',
    valor_indicado: emenda?.valor_indicado ?? (null as number | null),
    valor_pago: emenda?.valor_pago ?? (null as number | null),
    sigef_numero: emenda?.sigef_numero ?? '',
    sigef_cadastrada_em: emenda?.sigef_cadastrada_em ?? '',
    prestacao_contas_ate: emenda?.prestacao_contas_ate ?? '',
    projeto_id: emenda?.projeto_id ? String(emenda.projeto_id) : '',
    fonte_id: emenda?.fonte_id ? String(emenda.fonte_id) : '',
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      ano: Number(d.ano),
      deputado_partido: d.deputado_partido.trim() || null,
      indicada_em: d.indicada_em || null,
      objeto: d.objeto.trim() || null,
      beneficiaria_cnpj: d.beneficiaria_cnpj.trim() || null,
      sigef_numero: d.sigef_numero.trim() || null,
      sigef_cadastrada_em: d.sigef_cadastrada_em || null,
      prestacao_contas_ate: d.prestacao_contas_ate || null,
      projeto_id: d.projeto_id ? Number(d.projeto_id) : null,
      fonte_id: d.fonte_id ? Number(d.fonte_id) : null,
    }));
    if (emenda) form.put(`/captacao/emendas/${emenda.id}`, { preserveScroll: true, onSuccess: onClose });
    else form.post('/captacao/emendas', { preserveScroll: true, onSuccess: onClose });
  };
  const falta = !form.data.numero.trim() ? 'Informe o número da emenda.'
    : !form.data.deputado_nome.trim() ? 'Informe o deputado.'
      : !form.data.beneficiaria_tipo ? 'Diga se a beneficiária é município ou entidade.'
        : !form.data.beneficiaria_nome.trim() ? 'Informe a beneficiária.'
          : !form.data.valor_indicado ? 'Informe o valor indicado.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>{emenda ? 'Editar emenda' : 'Nova emenda parlamentar'}</SheetTitle>
            <SheetDescription>A emenda nasce como indicada. O cadastro no SIGEF/SC Transferências continua no sistema do Estado; aqui fica o acompanhamento.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            <FormSection title="Indicação">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-numero">Nº da emenda</Label>
                  <Input id="capt-emenda-numero" autoComplete="off" value={form.data.numero} onChange={(e) => form.setData('numero', e.target.value)} />
                  <Erro msg={form.errors.numero} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-ano">Ano</Label>
                  <Input id="capt-emenda-ano" inputMode="numeric" autoComplete="off" value={form.data.ano} onChange={(e) => form.setData('ano', e.target.value.replace(/\D/g, '').slice(0, 4))} />
                  <Erro msg={form.errors.ano} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-deputado">Deputado</Label>
                  <Input id="capt-emenda-deputado" autoComplete="off" value={form.data.deputado_nome} onChange={(e) => form.setData('deputado_nome', e.target.value)} />
                  <Erro msg={form.errors.deputado_nome} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-partido">Partido</Label>
                  <Input id="capt-emenda-partido" autoComplete="off" value={form.data.deputado_partido} onChange={(e) => form.setData('deputado_partido', e.target.value)} />
                  <Erro msg={form.errors.deputado_partido} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-indicada">Indicada em</Label>
                  <Input id="capt-emenda-indicada" type="date" value={form.data.indicada_em} onChange={(e) => form.setData('indicada_em', e.target.value)} />
                  <Erro msg={form.errors.indicada_em} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-valor">Valor indicado</Label>
                  <NumericInputPtBR id="capt-emenda-valor" value={form.data.valor_indicado ?? 0} onChange={(n) => form.setData('valor_indicado', n > 0 ? n : null)} />
                  <Erro msg={form.errors.valor_indicado} />
                </div>
              </FormGrid>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-emenda-objeto">Objeto</Label>
                <Textarea id="capt-emenda-objeto" rows={2} placeholder="Para que o recurso foi indicado" value={form.data.objeto} onChange={(e) => form.setData('objeto', e.target.value)} />
                <Erro msg={form.errors.objeto} />
              </div>
            </FormSection>
            <FormSection title="Beneficiária">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label>Tipo</Label>
                  <Select value={form.data.beneficiaria_tipo} onValueChange={(v) => form.setData('beneficiaria_tipo', v)}>
                    <SelectTrigger aria-label="Tipo da beneficiária"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>
                      {beneficiarias.map((b) => <SafeSelectItem key={b} value={b}>{ROTULO_BENEFICIARIA[b] ?? b}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.beneficiaria_tipo} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-benef">{form.data.beneficiaria_tipo === 'municipio' ? 'Município' : 'Nome da entidade'}</Label>
                  <Input id="capt-emenda-benef" autoComplete="off" value={form.data.beneficiaria_nome} onChange={(e) => form.setData('beneficiaria_nome', e.target.value)} />
                  <Erro msg={form.errors.beneficiaria_nome} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-cnpj">CNPJ</Label>
                  <DocumentInput id="capt-emenda-cnpj" tipo="cnpj" placeholder="Da prefeitura ou da entidade" value={form.data.beneficiaria_cnpj} onValueChange={({ masked }) => form.setData('beneficiaria_cnpj', masked)} />
                  <Erro msg={form.errors.beneficiaria_cnpj} />
                </div>
              </FormGrid>
            </FormSection>
            <FormSection title="SIGEF/SC Transferências e prazos">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-sigef">Nº do cadastro no SIGEF</Label>
                  <Input id="capt-emenda-sigef" autoComplete="off" value={form.data.sigef_numero} onChange={(e) => form.setData('sigef_numero', e.target.value)} />
                  <Erro msg={form.errors.sigef_numero} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-sigef-data">Cadastrada em</Label>
                  <Input id="capt-emenda-sigef-data" type="date" value={form.data.sigef_cadastrada_em} onChange={(e) => form.setData('sigef_cadastrada_em', e.target.value)} />
                  <Erro msg={form.errors.sigef_cadastrada_em} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-pago">Valor pago</Label>
                  <NumericInputPtBR id="capt-emenda-pago" value={form.data.valor_pago ?? 0} onChange={(n) => form.setData('valor_pago', n > 0 ? n : null)} />
                  <Erro msg={form.errors.valor_pago} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-emenda-contas">Prestação de contas até</Label>
                  <Input id="capt-emenda-contas" type="date" value={form.data.prestacao_contas_ate} onChange={(e) => form.setData('prestacao_contas_ate', e.target.value)} />
                  <Erro msg={form.errors.prestacao_contas_ate} />
                </div>
              </FormGrid>
            </FormSection>
            <FormSection title="Ligações (opcional)">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label>Projeto que a emenda financia</Label>
                  <Select value={form.data.projeto_id || SEM} onValueChange={(v) => form.setData('projeto_id', v === SEM ? '' : v)}>
                    <SelectTrigger aria-label="Projeto da emenda"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SafeSelectItem value={SEM}>Sem projeto</SafeSelectItem>
                      {projetos.map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.nome}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.projeto_id} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label>Fonte de recurso</Label>
                  <Select value={form.data.fonte_id || SEM} onValueChange={(v) => form.setData('fonte_id', v === SEM ? '' : v)}>
                    <SelectTrigger aria-label="Fonte da emenda"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SafeSelectItem value={SEM}>Sem fonte</SafeSelectItem>
                      {fontes.map((f) => <SafeSelectItem key={f.id} value={String(f.id)}>{f.nome}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro msg={form.errors.fonte_id} />
                </div>
              </FormGrid>
            </FormSection>
          </div>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="capt-emenda-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null} aria-describedby={falta ? 'capt-emenda-falta' : undefined}>
              {emenda ? 'Salvar emenda' : 'Cadastrar emenda'}
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
export default function Emendas({ filtros, pode_editar, situacoes, beneficiarias, projetos, fontes, emendas }: Props) {
  const [editando, setEditando] = useState<Emenda | 'nova' | null>(null);
  const [mudando, setMudando] = useState<Emenda | null>(null);
  const [pendenciasDe, setPendenciasDe] = useState<number | null>(null);
  const [busca, setBusca] = useState(filtros.q);
  const primeira = useRef(true);
  const filtrar = (f: Props['filtros']) => {
    router.get('/captacao/emendas', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
  };
  useEffect(() => {
    if (primeira.current) { primeira.current = false; return undefined; }
    const t = setTimeout(() => filtrar({ ...filtros, q: busca.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [busca]);

  const filtrado = Boolean(filtros.q || filtros.situacao || filtros.projeto || filtros.fonte);
  const projetoFiltrado = filtros.projeto ? projetos.find((p) => p.id === filtros.projeto) : undefined;
  const fonteFiltrada = filtros.fonte ? fontes.find((f) => f.id === filtros.fonte) : undefined;
  // A lista recarrega depois de registrar ou resolver: o painel lê a emenda da lista atual.
  const emPendencias = pendenciasDe !== null ? (emendas ?? []).find((e) => e.id === pendenciasDe) ?? null : null;

  return (
    <div data-screen-label="Captação · Emendas parlamentares">
      <div data-contract="cabecalho">
        <CaptacaoHeader
          active="emendas"
          title="Emendas parlamentares"
          subtitle="Da indicação do deputado ao pagamento e à prestação de contas, com o cadastro e as pendências no SIGEF/SC Transferências"
          actions={pode_editar ? <Button onClick={() => setEditando('nova')}><Plus className="size-4" aria-hidden="true" /> Nova emenda</Button> : undefined}
        />
      </div>
      <div className="flex flex-col gap-4 p-4">
        <div data-contract="filtros" className="flex flex-wrap items-end gap-3">
          <div className="flex w-80 flex-col gap-1.5">
            <Label htmlFor="capt-emendas-busca">Buscar</Label>
            <div className="relative">
              <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
              <Input id="capt-emendas-busca" className="cw-input-icon-left" placeholder="Nº, deputado, beneficiária ou nº do SIGEF" value={busca} onChange={(e) => setBusca(e.target.value)} />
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
          {projetoFiltrado && (
            <Badge variant="info" className="mb-1.5 gap-1.5">
              Projeto: {projetoFiltrado.nome}
              <button type="button" aria-label="Tirar o filtro de projeto" onClick={() => filtrar({ ...filtros, projeto: null })}><X className="size-3" aria-hidden="true" /></button>
            </Badge>
          )}
          {fonteFiltrada && (
            <Badge variant="info" className="mb-1.5 gap-1.5">
              Fonte: {fonteFiltrada.nome}
              <button type="button" aria-label="Tirar o filtro de fonte" onClick={() => filtrar({ ...filtros, fonte: null })}><X className="size-3" aria-hidden="true" /></button>
            </Badge>
          )}
        </div>
        <div data-contract="lista">
          <Deferred data="emendas" fallback={<Skeleton className="h-40 w-full" />}>
            <DataTable<Emenda>
              columns={colunas(pode_editar, { editar: setEditando, situacao: setMudando, pendencias: (e) => setPendenciasDe(e.id) })}
              data={emendas ?? []}
              caption="Emendas parlamentares"
              rowKey={(e) => e.id}
              emptyMessage={filtrado ? 'Nenhuma emenda com estes filtros.' : 'Nenhuma emenda cadastrada ainda. Comece pela indicação do deputado: a situação anda depois.'}
            />
          </Deferred>
        </div>
      </div>
      {editando && <FormEmenda emenda={editando === 'nova' ? null : editando} beneficiarias={beneficiarias} projetos={projetos} fontes={fontes} onClose={() => setEditando(null)} />}
      {mudando && <MudarSituacao emenda={mudando} situacoes={situacoes} onClose={() => setMudando(null)} />}
      {emPendencias && <Pendencias emenda={emPendencias} podeEditar={pode_editar} onClose={() => setPendenciasDe(null)} />}
    </div>
  );
}

Emendas.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaCaptacao('Emendas')}>{page}</AppShellV2>;