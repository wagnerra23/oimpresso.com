// @memcofre
//   tela: /associacoes/processos
//   module: Associacoes
//   stories: US-ASSOC-008 · 009 · 012 (UC-ASSOCP-01..05 · UC-INICIO-10/11)
//   permissao: associacoes.access · cadastrar, abrir, avançar e anotar exigem associacoes.editar
//
// Processos da associação (ADR 0463 D4). Processo novo é CADASTRO: nome, etapas com prazo em dias,
// checklist de documentos (do catálogo) e documento de apoio do site. Cada pedido aberto tem a linha do
// tempo. Modelos prontos: cadastros oficiais (SIGEF, Transferegov, conselho, utilidade pública) e pedidos
// de direito (IPVA/ICMS, CNH, INSS, passe livre, cota). Atraso avisa e não trava nada.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { CheckCircle2, CircleDashed, ExternalLink, HeartPulse, Plus, Trash2 } from 'lucide-react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import EmptyState from '@/Components/shared/EmptyState';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import type { TipoCatalogo } from './_components/MotorDeDocumentos';
import type { PedidoProcesso } from './_components/PedidosEConferencia';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { useAcao } from './_components/useAcao';

interface Modelo { id: number; nome: string; categoria: string; descricao: string | null; etapas: { nome: string; prazo_dias: number | null }[]; documentos: string[]; modelo_url: string | null; pronto: boolean }
interface Linha { id: number; titulo: string; modelo: string | null; situacao: string; etapa: string; atraso: number | null; da_associada: boolean }
interface Props {
  pode_editar: boolean;
  catalogo: TipoCatalogo[];
  categorias: Record<string, string>;
  ver: number | null;
  modelos?: Modelo[];
  processos?: Linha[];
  detalhe?: PedidoProcesso | null;
  responsaveis?: { id: number; nome: string }[];
}

const ESTADO = { tem: 'Enviado', falta: 'Falta', no_nucleo: 'No app de saúde da pessoa' } as const;
const EVENTO: Record<string, string> = { aberto: 'Aberto', etapa: 'Etapa concluída', nota: 'Anotação', concluido: 'Concluído' };

function NovoModelo({ catalogo, categorias, onClose }: { catalogo: TipoCatalogo[]; categorias: Record<string, string>; onClose: () => void }) {
  const form = useForm<{ nome: string; categoria: string; descricao: string; etapas: { nome: string; prazo_dias: string }[]; documentos: string[]; modelo_url: string }>({
    nome: '', categoria: 'associacao', descricao: '', etapas: [{ nome: '', prazo_dias: '' }], documentos: [], modelo_url: '',
  });
  const muda = (i: number, campo: 'nome' | 'prazo_dias', v: string) => form.setData('etapas', form.data.etapas.map((e, j) => (j === i ? { ...e, [campo]: v } : e)));
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, etapas: d.etapas.filter((x) => x.nome.trim()).map((x) => ({ nome: x.nome, prazo_dias: x.prazo_dias ? Number(x.prazo_dias) : null })) }));
    form.post('/associacoes/processos/modelos', { preserveScroll: true, onSuccess: onClose });
  };
  const docs = catalogo.filter((t) => t.chave !== 'outro');
  return (
    <Card className="p-4" data-contract="novo-modelo">
      <form onSubmit={salvar}>
        <Stack gap={3}>
          <Text weight="semibold">Cadastrar processo</Text>
          <Grid cols={2} gap={3}>
            <Stack gap={1} className="col-span-2 md:col-span-1">
              <Label htmlFor="mod-nome">Nome</Label>
              <Input id="mod-nome" value={form.data.nome} onChange={(e) => form.setData('nome', e.target.value)} />
              {form.errors.nome && <Text size="xs" tone="destructive" role="alert">{form.errors.nome}</Text>}
            </Stack>
            <Stack gap={1} className="col-span-2 md:col-span-1">
              <Label>Tipo</Label>
              <Select value={form.data.categoria} onValueChange={(v) => form.setData('categoria', v)}>
                <SelectTrigger aria-label="Tipo do processo"><SelectValue /></SelectTrigger>
                <SelectContent>{Object.entries(categorias).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
              </Select>
            </Stack>
          </Grid>
          <Stack gap={1}>
            <Label htmlFor="mod-desc">Para que serve (opcional)</Label>
            <Textarea id="mod-desc" rows={2} value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
          </Stack>
          <Stack gap={2}>
            <Label>Etapas</Label>
            {form.data.etapas.map((et, i) => (
              <Inline key={i} gap={2} align="end">
                <Input aria-label={`Etapa ${i + 1}`} placeholder={`Etapa ${i + 1}`} value={et.nome} onChange={(e) => muda(i, 'nome', e.target.value)} />
                <Input aria-label={`Prazo da etapa ${i + 1} em dias`} placeholder="dias" type="number" min={1} className="w-24" value={et.prazo_dias} onChange={(e) => muda(i, 'prazo_dias', e.target.value)} />
                <Button type="button" variant="ghost" size="sm" aria-label={`Tirar etapa ${i + 1}`} onClick={() => form.setData('etapas', form.data.etapas.filter((_, j) => j !== i))}><Trash2 className="size-4" aria-hidden="true" /></Button>
              </Inline>
            ))}
            <Button type="button" variant="ghost" size="sm" className="self-start" onClick={() => form.setData('etapas', [...form.data.etapas, { nome: '', prazo_dias: '' }])}><Plus className="size-4" aria-hidden="true" /> Mais uma etapa</Button>
            {form.errors.etapas && <Text size="xs" tone="destructive" role="alert">{form.errors.etapas}</Text>}
          </Stack>
          <Stack gap={1}>
            <Label>Documentos exigidos</Label>
            <Grid fit="sm" gap={1}>
              {docs.map((t) => (
                <Inline key={t.chave} gap={2} asChild>
                  <label className="min-h-11 text-sm">
                    <Checkbox checked={form.data.documentos.includes(t.chave)} onCheckedChange={(v) => form.setData('documentos', v === true ? [...form.data.documentos, t.chave] : form.data.documentos.filter((d) => d !== t.chave))} />
                    {t.nome}{t.sensivel ? ' (fica no app de saúde)' : ''}
                  </label>
                </Inline>
              ))}
            </Grid>
          </Stack>
          <Stack gap={1}>
            <Label htmlFor="mod-url">Documento de apoio do site (opcional)</Label>
            <Input id="mod-url" placeholder="/uniafibro/modelos/..." value={form.data.modelo_url} onChange={(e) => form.setData('modelo_url', e.target.value)} />
            {form.errors.modelo_url && <Text size="xs" tone="destructive" role="alert">{form.errors.modelo_url}</Text>}
          </Stack>
          <Inline gap={2}>
            <Button type="submit" disabled={form.processing || !form.data.nome.trim()}>Cadastrar</Button>
            <Button type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
          </Inline>
        </Stack>
      </form>
    </Card>
  );
}

function Detalhe({ p, podeEditar }: { p: PedidoProcesso; podeEditar: boolean }) {
  const [nota, setNota] = useState('');
  const { erro, fecharErro, ocupado, enviar } = useAcao();
  return (
    <Card className="p-4" data-contract="detalhe-processo">
      <Stack gap={3}>
        <Inline justify="between" gap={2} wrap>
          <Text weight="semibold">{p.titulo}</Text>
          {p.situacao === 'concluido' ? <Badge variant="success">Concluído</Badge> : p.atraso ? <Badge variant="warning">{p.atraso} dias de atraso</Badge> : <Badge variant="info">Em dia</Badge>}
        </Inline>
        <Stack gap={1} aria-label="Etapas">
          {p.etapas.map((e) => (
            <Inline key={e.n} gap={2}>
              {e.n < p.etapa || p.situacao === 'concluido' ? <CheckCircle2 className="size-4 text-success" aria-hidden="true" /> : <CircleDashed className={e.n === p.etapa ? 'size-4 text-primary' : 'size-4 text-muted-foreground'} aria-hidden="true" />}
              <Text size="sm" weight={e.n === p.etapa ? 'semibold' : 'normal'}>{e.nome}{e.prazo_dias ? ` · ${e.prazo_dias} dias` : ''}</Text>
            </Inline>
          ))}
        </Stack>
        {p.checklist.length > 0 && (
          <Stack gap={1}>
            <Text size="sm" weight="medium">Documentos</Text>
            {p.checklist.map((c) => (
              <Inline key={c.tipo} gap={2}>
                {c.estado === 'no_nucleo' ? <HeartPulse className="size-4 text-muted-foreground" aria-hidden="true" /> : c.estado === 'tem' ? <CheckCircle2 className="size-4 text-success" aria-hidden="true" /> : <CircleDashed className="size-4 text-warning" aria-hidden="true" />}
                <Text size="sm">{c.nome} · <span className="text-muted-foreground">{ESTADO[c.estado]}</span></Text>
              </Inline>
            ))}
          </Stack>
        )}
        {p.modelo_url && <Button variant="outline" size="sm" asChild className="self-start"><a href={p.modelo_url} target="_blank" rel="noreferrer"><ExternalLink className="size-4" aria-hidden="true" /> Documento de apoio do site</a></Button>}
        <Stack gap={1} data-contract="linha-do-tempo">
          <Text size="sm" weight="medium">Linha do tempo</Text>
          <Stack gap={0} divider>
            {p.linha_do_tempo.map((ev, i) => (
              <Stack key={i} gap={0} className="py-2">
                <Text size="sm">{EVENTO[ev.tipo] ?? ev.tipo}{ev.etapa !== null && ev.tipo === 'etapa' ? `: ${p.etapas[ev.etapa]?.nome ?? ''}` : ''}{ev.texto ? ` — ${ev.texto}` : ''}</Text>
                <Text size="xs" tone="muted">{ev.em.slice(8, 10)}/{ev.em.slice(5, 7)} {ev.em.slice(11, 16)}{ev.quem ? ` · ${ev.quem}` : ''}</Text>
              </Stack>
            ))}
          </Stack>
        </Stack>
        {podeEditar && p.situacao === 'aberto' && (
          <Stack gap={2}>
            <Textarea aria-label="Anotação" rows={2} maxLength={500} placeholder="Anotação (opcional)" value={nota} onChange={(e) => setNota(e.target.value)} />
            <Inline gap={2} wrap>
              <Button disabled={ocupado} onClick={() => enviar(`/associacoes/processos/${p.id}/avancar`, { nota }, () => setNota(''))}>{p.etapa >= p.etapas.length - 1 ? 'Concluir o processo' : 'Concluir esta etapa'}</Button>
              <Button variant="ghost" disabled={ocupado || nota.trim().length < 2} onClick={() => enviar(`/associacoes/processos/${p.id}/notas`, { texto: nota }, () => setNota(''))}>Só anotar</Button>
            </Inline>
            <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
          </Stack>
        )}
      </Stack>
    </Card>
  );
}

export default function Processos({ pode_editar, catalogo, categorias, ver, modelos, processos, detalhe }: Props) {
  const [cadastrando, setCadastrando] = useState(false);
  const { erro, fecharErro, ocupado, enviar } = useAcao();
  return (
    <div data-screen-label="Associação · Processos">
      <div data-contract="cabecalho">
        <AssociacaoHeader
          active="documentos"
          title="Processos"
          subtitle="Cada pedido com etapas, prazo e o que falta. Atraso avisa e não trava nada."
          actions={pode_editar ? (
            <Inline gap={2}>
              <Button variant="outline" disabled={ocupado} onClick={() => enviar('/associacoes/processos/modelos/prontos')}>Usar os modelos prontos</Button>
              <Button onClick={() => setCadastrando(true)}><Plus className="size-4" aria-hidden="true" /> Cadastrar processo</Button>
            </Inline>
          ) : undefined}
        />
      </div>
      <Stack gap={4} className="p-4">
        <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
        {cadastrando && <NovoModelo catalogo={catalogo} categorias={categorias} onClose={() => setCadastrando(false)} />}
        <Grid cols={3} gap={4}>
          <Card className="col-span-3 p-0 lg:col-span-2" data-contract="lista-processos">
            <DeferredComErro data="processos" titulo="Não foi possível carregar os processos." className="m-4" fallback={<Skeleton className="h-48 w-full" />}>
              {(processos ?? []).length === 0 ? (
                <EmptyState icon="list-checks" title="Nenhum pedido aberto" description="Cadastre um processo ou use os modelos prontos e comece pelo primeiro pedido." />
              ) : (
                <div className="overflow-x-auto"><table className="w-full text-sm">
                  <caption className="sr-only">Processos</caption>
                  <thead className="border-b border-border text-left text-xs text-muted-foreground">
                    <tr><th scope="col" className="p-3">Pedido</th><th scope="col" className="p-3">Etapa</th><th scope="col" className="p-3">Situação</th></tr>
                  </thead>
                  <tbody>
                    {(processos ?? []).map((l) => (
                      <tr key={l.id} aria-current={l.id === ver ? 'true' : undefined} className={l.id === ver ? 'border-b border-border bg-muted/50' : 'border-b border-border'}>
                        <td className="p-3"><Link href={`/associacoes/processos?ver=${l.id}`} className="font-medium underline-offset-4 hover:underline">{l.titulo}</Link>{l.da_associada && <Text size="xs" tone="muted">Pedido de uma associada</Text>}</td>
                        <td className="p-3">{l.etapa}</td>
                        <td className="p-3">{l.situacao === 'concluido' ? <Badge variant="success">Concluído</Badge> : l.atraso ? <Badge variant="warning">{l.atraso} dias de atraso</Badge> : <Badge variant="info">Em dia</Badge>}</td>
                      </tr>
                    ))}
                  </tbody>
                </table></div>
              )}
            </DeferredComErro>
          </Card>
          <Stack gap={4} className="col-span-3 lg:col-span-1">
            <DeferredComErro data="detalhe" titulo="Não foi possível carregar este processo." fallback={ver ? <Skeleton className="h-48 w-full" /> : <span />}>
              {detalhe ? <Detalhe p={detalhe} podeEditar={pode_editar} /> : <span />}
            </DeferredComErro>
            <Card className="p-4" data-contract="modelos">
              <DeferredComErro data="modelos" titulo="Não foi possível carregar os processos cadastrados." fallback={<Skeleton className="h-32 w-full" />}>
                <Stack gap={2}>
                  <Text weight="semibold">Processos cadastrados</Text>
                  {(modelos ?? []).length === 0 && <Text size="sm" tone="muted">Nenhum ainda.</Text>}
                  <Stack gap={0} divider>
                    {(modelos ?? []).map((m) => (
                      <Inline key={m.id} justify="between" gap={2} className="py-2">
                        <Stack gap={0}>
                          <Text size="sm" weight="medium">{m.nome}</Text>
                          <Text size="xs" tone="muted">{categorias[m.categoria] ?? m.categoria} · {m.etapas.length} etapas</Text>
                        </Stack>
                        {pode_editar && m.categoria !== 'direito' && <Button variant="ghost" size="sm" disabled={ocupado} aria-label={`Abrir um pedido de ${m.nome}`} onClick={() => enviar('/associacoes/processos', { modelo_id: m.id })}>Abrir</Button>}
                      </Inline>
                    ))}
                  </Stack>
                  <Text size="xs" tone="muted">Pedido de direito se abre na ficha da associada, aba Direitos.</Text>
                </Stack>
              </DeferredComErro>
            </Card>
          </Stack>
        </Grid>
      </Stack>
    </div>
  );
}

Processos.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Processos')}>{page}</AppShellV2>;
