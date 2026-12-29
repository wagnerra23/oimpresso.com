// @memcofre
//   tela: /associacoes/atividades
//   module: Associacoes
//   stories: US-ASSOC-035 (UC-ASSOCA-00..07)
//   permissao: associacoes.access · registrar, editar, anexar lista e guardar o relatório exigem associacoes.editar
//
// Atividades da associação (canvas AssocAtividades): oficinas, encontros, palestras, feiras e ações de
// rua já realizadas, com presentes, responsável e o projeto da Captação ligado. A lista de presença
// assinada vira documento da associação. "Gerar relatório de atividades" abre o PDF A4 do ano (canvas
// AssocRelatorioAtividades). Só números e nomes de atividade: nada de saúde, nenhuma lista nominal.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { FileText, Paperclip, Plus } from 'lucide-react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import KpiCard from '@/Components/shared/KpiCard';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { VazioPrimeiraVez, VazioSemResultado } from './_components/VaziosDaGestao';
import PresencaPeloCelular from './_components/PresencaPeloCelular';
import { hojeLocal } from '@/Lib/datetime-br';

interface Atividade {
  id: number; data: string; titulo: string; tipo: string; local: string | null; duracao_min: number | null;
  responsavel: string | null; presentes: number; associadas_presentes: number | null;
  captacao_projeto_id: number | null; projeto: string | null; observacao: string | null;
  /** US-ASSOC-011: item do plano de trabalho (meta) no projeto ligado. */
  plano_item?: number | null;
  lista_url: string | null; associacao: string | null;
}
interface Painel {
  resumo: { atividades: number; participacoes: number; media: number | null; minutos: number; sem_lista: number };
  por_projeto: { projeto: string; ligado: boolean; atividades: number; presentes: number; minutos: number }[];
  atividades: Atividade[];
}
interface Props {
  ano: number;
  anos: number[];
  associacao: { id: number; nome: string; sigla: string | null } | null;
  associacoes: { id: number; nome: string }[];
  pode_editar: boolean;
  tipos: Record<string, string>;
  projetos: { id: number; titulo: string }[];
  painel?: Painel;
}

const TOM_TIPO: Record<string, 'info' | 'neutral' | 'outline' | 'success' | 'warning'> = {
  oficina: 'info', encontro: 'neutral', palestra: 'outline', feira: 'success', rua: 'warning', outro: 'neutral',
};
const dataCurta = (iso: string) => iso.slice(5, 10).split('-').reverse().join('/');
const horas = (min: number | null) => (min ? `${Math.floor(min / 60)}h${min % 60 ? String(min % 60).padStart(2, '0') : ''}` : '—');
const TODOS = '__todos';
const PROPRIO = '__proprio';

export default function Atividades(props: Props) {
  const { ano, pode_editar, painel } = props;
  const [editando, setEditando] = useState<Atividade | 'nova' | null>(null);
  const [anexando, setAnexando] = useState<Atividade | null>(null);
  const [tipo, setTipo] = useState(TODOS);
  const [projeto, setProjeto] = useState(TODOS);

  const relatorioUrl = `/associacoes/atividades/relatorio?ano=${ano}${props.associacao ? '' : props.associacoes[0] ? `&associacao_id=${props.associacoes[0].id}` : ''}`;
  // US-ASSOC-012: relatório do mês corrente, montado do que foi lançado (sem digitação).
  const mesAtual = hojeLocal().slice(0, 7);
  const relatorioMesUrl = `/associacoes/atividades/relatorio-do-mes?mes=${mesAtual}${props.associacao ? '' : props.associacoes[0] ? `&associacao_id=${props.associacoes[0].id}` : ''}`;

  return (
    <div data-screen-label="Associação · Atividades">
      <div data-contract="cabecalho">
        <AssociacaoHeader
          active="atividades"
          title="Atividades da associação"
          subtitle={painel ? `${painel.resumo.atividades} ${painel.resumo.atividades === 1 ? 'realizada' : 'realizadas'} em ${ano} · ${painel.resumo.participacoes} ${painel.resumo.participacoes === 1 ? 'participação' : 'participações'}${painel.resumo.sem_lista ? ` · ${painel.resumo.sem_lista} sem lista de presença` : ''}` : `Atividades de ${ano}`}
          badges={{ atividades: painel?.resumo.atividades ?? null }}
          actions={
            <Inline gap={2} wrap>
              <Button variant="ghost" asChild><a href={relatorioUrl} target="_blank" rel="noreferrer"><FileText className="size-4" aria-hidden="true" /> Gerar relatório de atividades</a></Button>
              <Button variant="ghost" asChild><a href={relatorioMesUrl} target="_blank" rel="noreferrer"><FileText className="size-4" aria-hidden="true" /> Relatório do mês</a></Button>
              {pode_editar && <Button onClick={() => setEditando('nova')}><Plus className="size-4" aria-hidden="true" /> Registrar atividade</Button>}
            </Inline>
          }
        />
      </div>
      <DeferredComErro data="painel" titulo="Não foi possível carregar as atividades." className="m-4" fallback={<Stack gap={3} className="p-4"><Skeleton className="h-20 w-full" /><Skeleton className="h-64 w-full" /></Stack>}>
        <Corpo {...props} painel={painel as Painel} tipo={tipo} setTipo={setTipo} projeto={projeto} setProjeto={setProjeto} onEditar={setEditando} onAnexar={setAnexando} />
      </DeferredComErro>
      {editando && <FormAtividade props={props} atividade={editando === 'nova' ? null : editando} onClose={() => setEditando(null)} />}
      {anexando && <AnexarLista atividade={anexando} onClose={() => setAnexando(null)} />}
    </div>
  );
}

function Corpo({ ano, anos, pode_editar, tipos, projetos, painel, tipo, setTipo, projeto, setProjeto, onEditar, onAnexar }: Props & {
  painel: Painel; tipo: string; setTipo: (v: string) => void; projeto: string; setProjeto: (v: string) => void;
  onEditar: (a: Atividade | 'nova') => void; onAnexar: (a: Atividade) => void;
}) {
  const lista = useMemo(() => painel.atividades.filter((a) =>
    (tipo === TODOS || a.tipo === tipo)
    && (projeto === TODOS || (projeto === PROPRIO ? a.captacao_projeto_id === null : String(a.captacao_projeto_id) === projeto)),
  ), [painel.atividades, tipo, projeto]);
  const semLista = painel.atividades.filter((a) => !a.lista_url);
  const total = lista.reduce((s, a) => s + a.presentes, 0);

  return (
    <Stack gap={4} className="p-4">
      <Grid fit="sm" gap={3} data-contract="kpis">
        <KpiCard label={`Realizadas em ${ano}`} value={String(painel.resumo.atividades)} />
        <KpiCard label="Participações" value={String(painel.resumo.participacoes)} description={painel.resumo.media !== null ? `${String(painel.resumo.media).replace('.', ',')} por atividade` : undefined} />
        <KpiCard label="Sem lista de presença" value={String(painel.resumo.sem_lista)} tone={painel.resumo.sem_lista > 0 ? 'warning' : 'default'} />
      </Grid>

      {semLista.length > 0 && (
        <Alert data-contract="aviso-sem-lista">
          <AlertTitle>{semLista.length === 1 ? '1 atividade sem lista anexada' : `${semLista.length} atividades sem lista anexada`}</AlertTitle>
          <AlertDescription>
            {semLista.slice(0, 3).map((a) => `${a.titulo} de ${dataCurta(a.data)}`).join(', ')}{semLista.length > 3 ? ' e outras' : ''}. Sem a lista, a atividade não entra na prestação de contas e aparece no relatório anual só como realizada. Anexe a lista assinada.
          </AlertDescription>
        </Alert>
      )}

      <Inline gap={3} wrap align="end" data-contract="filtros">
        <Stack gap={1} className="w-full sm:w-44">
          <span className="text-sm font-medium">Período</span>
          <Select value={String(ano)} onValueChange={(v) => router.get('/associacoes/atividades', { ano: v }, { preserveState: false })}>
            <SelectTrigger aria-label="Ano das atividades"><SelectValue /></SelectTrigger>
            <SelectContent>{anos.map((a) => <SafeSelectItem key={a} value={String(a)}>Ano de {a}</SafeSelectItem>)}</SelectContent>
          </Select>
        </Stack>
        <Stack gap={1} className="w-full sm:w-48">
          <span className="text-sm font-medium">Tipo</span>
          <Select value={tipo} onValueChange={setTipo}>
            <SelectTrigger aria-label="Tipo da atividade"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SafeSelectItem value={TODOS}>Todos os tipos</SafeSelectItem>
              {Object.entries(tipos).map(([v, l]) => <SafeSelectItem key={v} value={v}>{l}</SafeSelectItem>)}
            </SelectContent>
          </Select>
        </Stack>
        <Stack gap={1} className="w-full sm:w-64">
          <span className="text-sm font-medium">Projeto</span>
          <Select value={projeto} onValueChange={setProjeto}>
            <SelectTrigger aria-label="Projeto ligado"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SafeSelectItem value={TODOS}>Todos os projetos</SafeSelectItem>
              {projetos.map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.titulo}</SafeSelectItem>)}
              <SafeSelectItem value={PROPRIO}>Recurso próprio</SafeSelectItem>
            </SelectContent>
          </Select>
        </Stack>
      </Inline>

      {painel.atividades.length === 0 ? (
        <VazioPrimeiraVez
          icone="calendar-days"
          titulo={`Nenhuma atividade em ${ano}`}
          descricao="Registre oficinas, encontros, palestras, feiras e ações de rua. Elas entram no relatório de atividades e na prestação de contas dos projetos."
          acao={pode_editar ? <Button onClick={() => onEditar('nova')}><Plus className="size-4" aria-hidden="true" /> Registrar atividade</Button> : undefined}
        />
      ) : lista.length === 0 ? (
        <VazioSemResultado titulo="Nenhuma atividade com esse filtro" descricao="Tire o filtro de tipo ou de projeto para ver todas." rotulo="Ver todas" onLimpar={() => { setTipo(TODOS); setProjeto(TODOS); }} />
      ) : (
        <Grid gap={4} className="lg:grid-cols-[1fr_280px]">
          <Card className="p-0" data-contract="lista">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <caption className="sr-only">Atividades realizadas</caption>
                <thead className="border-b border-border text-left text-xs text-muted-foreground">
                  <tr>
                    <th scope="col" className="p-3">Data</th><th scope="col" className="p-3">Atividade</th><th scope="col" className="p-3">Tipo</th>
                    <th scope="col" className="p-3">Responsável</th><th scope="col" className="p-3">Projeto ligado</th>
                    <th scope="col" className="p-3 text-right">Presentes</th><th scope="col" className="p-3">Comprovação</th>
                  </tr>
                </thead>
                <tbody>
                  {lista.map((a) => (
                    <tr key={a.id} className={a.lista_url ? 'border-b border-border' : 'border-b border-border bg-warning/5'}>
                      <td className="p-3 font-mono tabular-nums">{dataCurta(a.data)}</td>
                      <td className="p-3">
                        {pode_editar
                          ? <Button type="button" variant="link" className="h-auto justify-start whitespace-normal p-0 text-left font-semibold text-foreground" title="Editar atividade" onClick={() => onEditar(a)}>{a.titulo}</Button>
                          : <span className="font-semibold">{a.titulo}</span>}
                        <span className="block text-xs text-muted-foreground">{[a.local, horas(a.duracao_min)].filter((x) => x && x !== '—').join(' · ')}</span>
                      </td>
                      <td className="p-3"><Badge variant={TOM_TIPO[a.tipo] ?? 'neutral'}>{tipos[a.tipo] ?? a.tipo}</Badge></td>
                      <td className="p-3">{a.responsavel ?? '—'}</td>
                      <td className="p-3">{a.projeto ? <Link href="/captacao/projetos" className="text-primary underline-offset-4 hover:underline">{a.projeto}</Link> : <span className="text-muted-foreground">Recurso próprio</span>}</td>
                      <td className="p-3 text-right font-mono tabular-nums">{pode_editar ? <PresencaPeloCelular id={a.id} presentes={a.presentes} titulo={a.titulo} /> : a.presentes}</td>
                      <td className="p-3">
                        {a.lista_url
                          ? <a href={a.lista_url} target="_blank" rel="noreferrer"><Badge variant="success">Lista ✓</Badge></a>
                          : pode_editar
                            ? <Button variant="ghost" size="sm" onClick={() => onAnexar(a)}><Paperclip className="size-4" aria-hidden="true" /> Anexar lista</Button>
                            : <Badge variant="warning">Lista faltando</Badge>}
                      </td>
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  <tr className="text-sm font-semibold">
                    <td className="p-3" colSpan={5}>Total · {lista.length} {lista.length === 1 ? 'atividade' : 'atividades'}</td>
                    <td className="p-3 text-right font-mono tabular-nums">{total}</td>
                    <td />
                  </tr>
                </tfoot>
              </table>
            </div>
          </Card>
          <Card className="p-4" data-contract="por-projeto">
            <Stack gap={3}>
              <Text weight="semibold">Por projeto</Text>
              {painel.por_projeto.map((p) => (
                <Inline key={p.projeto} justify="between" align="start" gap={3}>
                  <Stack gap={0}>
                    <Text size="sm" weight="medium">{p.projeto}</Text>
                    <Text size="xs" tone="muted">{p.atividades} {p.atividades === 1 ? 'atividade' : 'atividades'} · {horas(p.minutos)}</Text>
                  </Stack>
                  <Text size="sm" weight="semibold" numeric="tabular">{p.presentes}</Text>
                </Inline>
              ))}
              <Text size="xs" tone="muted">A presença entra como número. Nada de saúde aqui. Assembleia não é atividade: fica em Assembleias.</Text>
            </Stack>
          </Card>
        </Grid>
      )}
    </Stack>
  );
}

/** Registrar ou editar a atividade (canvas AssocAtividades · "Registrar atividade"). */
function FormAtividade({ props, atividade, onClose }: { props: Props; atividade: Atividade | null; onClose: () => void }) {
  const form = useForm({
    data: atividade?.data ?? hojeLocal(),
    titulo: atividade?.titulo ?? '',
    tipo: atividade?.tipo ?? 'oficina',
    local: atividade?.local ?? '',
    duracao_min: atividade?.duracao_min ?? (null as number | null),
    responsavel: atividade?.responsavel ?? '',
    presentes: atividade?.presentes ?? 0,
    associadas_presentes: atividade?.associadas_presentes ?? (null as number | null),
    captacao_projeto_id: atividade?.captacao_projeto_id ?? (null as number | null),
    plano_item: atividade?.plano_item ?? (null as number | null),
    observacao: atividade?.observacao ?? '',
    associacao_id: props.associacao?.id ?? (null as number | null),
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    const opts = { preserveScroll: true, onSuccess: onClose };
    if (atividade) form.put(`/associacoes/atividades/${atividade.id}`, opts);
    else form.post('/associacoes/atividades', opts);
  };
  const erro = (k: keyof typeof form.errors | string): ReactNode => {
    const m = (form.errors as Record<string, string | undefined>)[k];
    return m ? <Text size="xs" tone="destructive" role="alert">{m}</Text> : null;
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar}>
          <SheetHeader>
            <SheetTitle>{atividade ? 'Editar atividade' : 'Registrar atividade'}</SheetTitle>
            <SheetDescription>Só números e nomes de atividade. A lista de presença assinada se anexa depois, na linha da atividade.</SheetDescription>
          </SheetHeader>
          <Stack gap={4} className="mx-4 pb-4">
            {props.associacoes.length > 1 && !atividade && (
              <Stack gap={1}>
                <Label>Associação</Label>
                <Select value={form.data.associacao_id ? String(form.data.associacao_id) : ''} onValueChange={(v) => form.setData('associacao_id', Number(v))}>
                  <SelectTrigger aria-label="Associação da atividade"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>{props.associacoes.map((a) => <SafeSelectItem key={a.id} value={String(a.id)}>{a.nome}</SafeSelectItem>)}</SelectContent>
                </Select>
                {erro('associacao_id')}
              </Stack>
            )}
            <Stack gap={1}>
              <Label htmlFor="ativ-titulo">Atividade</Label>
              <Input id="ativ-titulo" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
              {erro('titulo')}
            </Stack>
            <Grid cols={2} gap={3}>
              <Stack gap={1}>
                <Label htmlFor="ativ-data">Data</Label>
                <Input id="ativ-data" type="date" value={form.data.data} onChange={(e) => form.setData('data', e.target.value)} />
                {erro('data')}
              </Stack>
              <Stack gap={1}>
                <Label>Tipo</Label>
                <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                  <SelectTrigger aria-label="Tipo"><SelectValue /></SelectTrigger>
                  <SelectContent>{Object.entries(props.tipos).map(([v, l]) => <SafeSelectItem key={v} value={v}>{l}</SafeSelectItem>)}</SelectContent>
                </Select>
                {erro('tipo')}
              </Stack>
            </Grid>
            <Grid cols={2} gap={3}>
              <Stack gap={1}>
                <Label htmlFor="ativ-local">Local</Label>
                <Input id="ativ-local" value={form.data.local} onChange={(e) => form.setData('local', e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="ativ-duracao">Duração (minutos)</Label>
                <Input id="ativ-duracao" type="number" min={1} value={form.data.duracao_min ?? ''} onChange={(e) => form.setData('duracao_min', e.target.value === '' ? null : Number(e.target.value))} />
                {erro('duracao_min')}
              </Stack>
            </Grid>
            <Stack gap={1}>
              <Label htmlFor="ativ-resp">Responsável</Label>
              <Input id="ativ-resp" value={form.data.responsavel} onChange={(e) => form.setData('responsavel', e.target.value)} />
            </Stack>
            <Grid cols={2} gap={3}>
              <Stack gap={1}>
                <Label htmlFor="ativ-pres">Presentes</Label>
                <Input id="ativ-pres" type="number" min={0} value={form.data.presentes} onChange={(e) => form.setData('presentes', Number(e.target.value || 0))} />
                {erro('presentes')}
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="ativ-assoc">Associados entre os presentes</Label>
                <Input id="ativ-assoc" type="number" min={0} value={form.data.associadas_presentes ?? ''} onChange={(e) => form.setData('associadas_presentes', e.target.value === '' ? null : Number(e.target.value))} />
                {erro('associadas_presentes')}
              </Stack>
            </Grid>
            <Stack gap={1}>
              <Label>Projeto ligado</Label>
              <Select value={form.data.captacao_projeto_id ? String(form.data.captacao_projeto_id) : PROPRIO} onValueChange={(v) => form.setData('captacao_projeto_id', v === PROPRIO ? null : Number(v))}>
                <SelectTrigger aria-label="Projeto ligado"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value={PROPRIO}>Recurso próprio</SafeSelectItem>
                  {props.projetos.map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.titulo}</SafeSelectItem>)}
                </SelectContent>
              </Select>
              {erro('captacao_projeto_id')}
            </Stack>
            {form.data.captacao_projeto_id !== null && (
              <Stack gap={1}>
                <Label htmlFor="ativ-item">Item do plano de trabalho (meta)</Label>
                <Input id="ativ-item" type="number" min={1} value={form.data.plano_item ?? ''} onChange={(e) => form.setData('plano_item', e.target.value === '' ? null : Number(e.target.value))} placeholder="Ex.: 2" />
                {erro('plano_item')}
              </Stack>
            )}
            <Stack gap={1}>
              <Label htmlFor="ativ-obs">Observação</Label>
              <Textarea id="ativ-obs" rows={3} value={form.data.observacao} onChange={(e) => form.setData('observacao', e.target.value)} />
            </Stack>
            {erro('atividade')}
          </Stack>
          <SheetFooter>
            <Button type="submit" disabled={form.processing}>{atividade ? 'Salvar' : 'Registrar atividade'}</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

/** Anexar a lista de presença assinada (PDF ou foto). */
function AnexarLista({ atividade, onClose }: { atividade: Atividade; onClose: () => void }) {
  const form = useForm<{ arquivo: File | null }>({ arquivo: null });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/associacoes/atividades/${atividade.id}/lista`, { preserveScroll: true, forceFormData: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar}>
          <SheetHeader>
            <SheetTitle>Lista de presença anexada</SheetTitle>
            <SheetDescription>{atividade.titulo} · {dataCurta(atividade.data)}. A lista também fica em Documentos e diretoria.</SheetDescription>
          </SheetHeader>
          <Stack gap={1} className="mx-4 pb-4">
            <Label htmlFor="ativ-lista">PDF ou foto da lista assinada (até 10 MB)</Label>
            <Input id="ativ-lista" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
            {form.errors.arquivo && <Text size="xs" tone="destructive" role="alert">{form.errors.arquivo}</Text>}
          </Stack>
          <SheetFooter>
            <Button type="submit" disabled={form.processing || !form.data.arquivo}><Paperclip className="size-4" aria-hidden="true" /> Anexar</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

Atividades.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Atividades')}>{page}</AppShellV2>;
