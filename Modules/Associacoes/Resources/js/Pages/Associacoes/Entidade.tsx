// @memcofre
//   tela: /associacoes/mapa/{id} (+ /pesquisa, /documentos, /contatos, /ativar)
//   module: Associacoes
//   stories: US-ASSOC-030 · ADR 0477 (UC-ENT-00..09)
//   permissao: superadmin (empresa da plataforma)
//
// Ficha de uma entidade mapeada (canvas PlatEntidadeFicha, PlatEntidadePesquisa e PlatEntidadeAtivar).
// Abas: Dados (dados editáveis, último contato e próximo passo, oportunidades, histórico, a conta da
// prioridade), Pesquisa de nível (checklist de 9 itens do nível 1 + níveis 2 e 3, resultado e alcance
// pelo MROSC), Dossiê (tela própria; a aba só aparece se a rota existir), Documentos (links), Contatos e Ativação ("Ativar como
// cliente" cria a empresa da associação pelo EmpresaDaAssociacao, com confirmação; idempotente).
import { useState, type FormEvent, type ReactNode } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Check, ExternalLink, FileDown, ListPlus, MessageSquarePlus, Pencil, Plus, Trash2 } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { useConfirmar } from './_components/ConfirmarAcao';
import { dataBR, nomeCurto, ondeFica, ordinal, rotuloContato, varianteContato, type EntidadeFicha } from './_components/entidades';
import { hojeLocal } from '@/Lib/datetime-br';

type Aba = 'dados' | 'pesquisa' | 'documentos' | 'contatos' | 'ativar';
interface NivelDef { titulo: string; permite: string; itens: Record<string, string> }
interface Props {
  entidade: EntidadeFicha;
  aba: Aba;
  niveis: Record<string, NivelDef>;
  utilidadePublica: Record<string, string>;
  cadastroEstadual: Record<string, string>;
  canais: Record<string, string>;
  resultados: Record<string, string>;
  decisoes: Record<string, string>;
  motivos: Record<string, string>;
  situacoesOportunidade: Record<string, string>;
  oQueVai: Array<{ t: string; d: string }>;
  dossieUrl: string | null;
  temPacote: boolean | null;
  podeEditar: boolean;
}

function Campo({ rotulo, children }: { rotulo: string; children: ReactNode }) {
  return (
    <Stack gap={0}>
      <Text size="xs" tone="muted" weight="medium" className="uppercase tracking-wider">{rotulo}</Text>
      <Text size="sm">{children}</Text>
    </Stack>
  );
}

function Erro({ msg }: { msg?: string }) {
  return msg ? <Text size="xs" tone="destructive" role="alert">{msg}</Text> : null;
}

/* ───────────── Editar dados ───────────── */
function EditarDados({ e, onClose }: { e: EntidadeFicha; onClose: () => void }) {
  const form = useForm({
    nome: e.nome, sigla: e.sigla ?? '', uf: e.uf ?? '', cidade: e.cidade ?? '', regiao: e.regiao ?? '', cnpj: e.cnpj ?? '',
    abertura: e.abertura ?? '', tipo: e.tipo ?? '', status: e.status ?? '', verificacao: e.verificacao ?? '',
    lider: e.lider ?? '', telefone: e.telefone ?? '', email: e.email ?? '', homens: e.homens,
  });
  const enviar = (ev: FormEvent) => { ev.preventDefault(); form.put(`/associacoes/mapa/${e.id}`, { preserveScroll: true, onSuccess: onClose }); };
  const campo = (k: Exclude<keyof typeof form.data, 'homens'>, rotulo: string, placeholder?: string) => (
    <Stack gap={1}>
      <Label htmlFor={`ent-${k}`}>{rotulo}</Label>
      <Input id={`ent-${k}`} value={form.data[k]} placeholder={placeholder} onChange={(ev) => form.setData(k, ev.target.value)} />
      <Erro msg={form.errors[k]} />
    </Stack>
  );
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar}>
          <Stack gap={4}>
            <SheetHeader>
              <SheetTitle>Editar dados</SheetTitle>
              <SheetDescription>Do levantamento (Receita/BrasilAPI). Corrija o que a pesquisa confirmou.</SheetDescription>
            </SheetHeader>
            <Stack gap={3} className="mx-4">
              {campo('nome', 'Nome')}
              <Grid cols={2} gap={3}>{campo('sigla', 'Sigla')}{campo('uf', 'UF')}</Grid>
              <Grid cols={2} gap={3}>{campo('cidade', 'Cidade')}{campo('regiao', 'Região')}</Grid>
              <Grid cols={2} gap={3}>{campo('cnpj', 'CNPJ')}{campo('abertura', 'Abertura', 'AAAA-MM-DD')}</Grid>
              <Grid cols={2} gap={3}>{campo('tipo', 'Tipo', 'Associação formal')}{campo('status', 'Situação do CNPJ', 'ativa')}</Grid>
              {campo('verificacao', 'Fonte / verificação', 'Receita Federal · confirmada')}
              {campo('lider', 'Liderança', 'Nome (presidente)')}
              <Grid cols={2} gap={3}>{campo('telefone', 'Telefone')}{campo('email', 'E-mail')}</Grid>
              <Inline gap={2}>
                <Switch id="ent-homens" checked={form.data.homens} onCheckedChange={(v) => form.setData('homens', v === true)} />
                <Label htmlFor="ent-homens">Tem homens no grupo</Label>
              </Inline>
            </Stack>
            <SheetFooter><Button type="submit" disabled={form.processing}>Salvar dados</Button></SheetFooter>
          </Stack>
        </form>
      </SheetContent>
    </Sheet>
  );
}

/* ───────────── Registrar contato ───────────── */
function RegistrarContato({ e, canais, resultados, onClose }: { e: EntidadeFicha; canais: Record<string, string>; resultados: Record<string, string>; onClose?: () => void }) {
  const form = useForm({ data: hojeLocal(), canal: 'whatsapp', resultado: 'enviada', texto: '', proximo_passo: '' });
  const enviar = (ev: FormEvent) => {
    ev.preventDefault();
    form.post(`/associacoes/mapa/${e.id}/contatos`, { preserveScroll: true, onSuccess: () => { form.reset(); onClose?.(); } });
  };
  return (
    <form onSubmit={enviar}>
      <Stack gap={3}>
        <Grid cols={3} gap={3}>
          <Stack gap={1}>
            <Label htmlFor="ct-data">Data</Label>
            <Input id="ct-data" type="date" value={form.data.data} max={hojeLocal()} onChange={(ev) => form.setData('data', ev.target.value)} />
            <Erro msg={form.errors.data} />
          </Stack>
          <Stack gap={1}>
            <Label>Canal</Label>
            <Select value={form.data.canal} onValueChange={(v) => form.setData('canal', v)}>
              <SelectTrigger aria-label="Canal"><SelectValue /></SelectTrigger>
              <SelectContent>{Object.entries(canais).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
            </Select>
          </Stack>
          <Stack gap={1}>
            <Label>Resultado</Label>
            <Select value={form.data.resultado} onValueChange={(v) => form.setData('resultado', v)}>
              <SelectTrigger aria-label="Resultado"><SelectValue /></SelectTrigger>
              <SelectContent>{Object.entries(resultados).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
            </Select>
          </Stack>
        </Grid>
        <Stack gap={1}>
          <Label htmlFor="ct-nota">O que aconteceu</Label>
          <Textarea id="ct-nota" rows={3} value={form.data.texto} placeholder="Respondeu por áudio, propôs reunião…" onChange={(ev) => form.setData('texto', ev.target.value)} />
        </Stack>
        <Stack gap={1}>
          <Label htmlFor="ct-prox">Próximo passo (opcional)</Label>
          <Input id="ct-prox" value={form.data.proximo_passo} onChange={(ev) => form.setData('proximo_passo', ev.target.value)} />
        </Stack>
        <Inline justify="end"><Button type="submit" disabled={form.processing}><MessageSquarePlus className="size-4" aria-hidden="true" /> Registrar contato</Button></Inline>
      </Stack>
    </form>
  );
}

function CriarTarefa({ e, onClose }: { e: EntidadeFicha; onClose: () => void }) {
  const form = useForm({ titulo: e.proximo_passo ?? '', detalhe: '' });
  const enviar = (ev: FormEvent) => { ev.preventDefault(); form.post(`/associacoes/mapa/${e.id}/tarefas`, { preserveScroll: true, onSuccess: onClose }); };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar}>
          <Stack gap={4}>
            <SheetHeader>
              <SheetTitle>Criar tarefa</SheetTitle>
              <SheetDescription>Entra nas tarefas da plataforma, no grupo {nomeCurto(e)}.</SheetDescription>
            </SheetHeader>
            <Stack gap={3} className="mx-4">
              <Stack gap={1}>
                <Label htmlFor="tf-titulo">Tarefa</Label>
                <Input id="tf-titulo" value={form.data.titulo} onChange={(ev) => form.setData('titulo', ev.target.value)} />
                <Erro msg={form.errors.titulo} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="tf-det">Detalhe (opcional)</Label>
                <Textarea id="tf-det" rows={3} value={form.data.detalhe} onChange={(ev) => form.setData('detalhe', ev.target.value)} />
              </Stack>
            </Stack>
            <SheetFooter><Button type="submit" disabled={form.processing || !form.data.titulo.trim()}>Criar tarefa</Button></SheetFooter>
          </Stack>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function Historico({ e, canais, resultados }: { e: EntidadeFicha; canais: Record<string, string>; resultados: Record<string, string> }) {
  if (e.historico.length === 0) {
    return <Text size="sm" tone="muted">{e.contato_levantamento ? `Do levantamento: ${e.contato_levantamento}. ` : ''}Nenhum contato registrado na plataforma ainda.</Text>;
  }
  return (
    <ol className="relative ms-2 border-s border-border">
      {e.historico.map((h, i) => (
        <li key={`${h.data}-${i}`} className="ms-4 pb-4 last:pb-0">
          <span className={`absolute -start-1.5 mt-1.5 size-3 rounded-full border border-background ${h.resultado === 'respondeu' ? 'bg-success' : 'bg-primary'}`} aria-hidden="true" />
          <Stack gap={0}>
            <Text size="xs" tone="muted">{dataBR(h.data)} · {canais[h.canal] ?? h.canal}{h.por ? ` · ${h.por}` : ''}</Text>
            <Text size="sm"><strong>{resultados[h.resultado] ?? h.resultado}</strong>{h.texto ? ` — ${h.texto}` : ''}</Text>
          </Stack>
        </li>
      ))}
    </ol>
  );
}

function ProximoPasso({ e, onClose }: { e: EntidadeFicha; onClose: () => void }) {
  const form = useForm({ proximo_passo: e.proximo_passo ?? '' });
  return (
    <form onSubmit={(ev) => { ev.preventDefault(); form.post(`/associacoes/mapa/${e.id}/proximo-passo`, { preserveScroll: true, onSuccess: onClose }); }}>
      <Inline gap={2} align="end">
        <Stack gap={1} className="min-w-0 flex-1">
          <Label htmlFor="pp">Próximo passo</Label>
          <Input id="pp" autoFocus value={form.data.proximo_passo} placeholder="Marcar a reunião por vídeo com os homens" onChange={(ev) => form.setData('proximo_passo', ev.target.value)} />
        </Stack>
        <Button size="sm" type="submit" disabled={form.processing}>Salvar</Button>
        <Button size="sm" type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
      </Inline>
    </form>
  );
}

function Oportunidades({ e, situacoes, podeEditar }: { e: EntidadeFicha; situacoes: Record<string, string>; podeEditar: boolean }) {
  const form = useForm({ titulo: '', detalhe: '', situacao: 'a_avaliar' });
  const [pedirConfirmacao, dialogoConfirmacao] = useConfirmar();
  const tirar = (id?: string) => {
    if (!id) return;
    pedirConfirmacao({
      titulo: 'Tirar esta oportunidade da lista?',
      descricao: 'Ela deixa de aparecer na ficha da entidade. Se precisar dela de novo, anote outra vez.',
      rotulo: 'Tirar da lista',
      destrutiva: true,
      aoConfirmar: () => router.delete(`/associacoes/mapa/${e.id}/oportunidades/${id}`, { preserveScroll: true }),
    });
  };
  return (
    <Stack gap={3}>
      {dialogoConfirmacao}
      {e.oportunidades.length === 0
        ? <Text size="sm" tone="muted">Nenhuma oportunidade anotada. Emenda de vereador, edital estadual, parceria com a UBS…</Text>
        : (
          <Stack gap={0} divider>
            {e.oportunidades.map((o, i) => (
              <Inline key={o.id ?? i} justify="between" align="start" gap={3} className="py-2">
                <Stack gap={0} className="min-w-0">
                  <Text size="sm" weight="medium">{o.titulo}</Text>
                  {o.detalhe && <Text size="xs" tone="muted">{o.detalhe}</Text>}
                </Stack>
                <Inline gap={1}>
                  {o.situacao && <Badge variant={o.situacao === 'conseguida' ? 'success' : o.situacao === 'perdida' ? 'neutral' : 'info'}>{situacoes[o.situacao] ?? o.situacao}</Badge>}
                  {podeEditar && o.id && <Button variant="ghost" size="sm" aria-label={`Tirar ${o.titulo}`} onClick={() => tirar(o.id)}><Trash2 className="size-4" aria-hidden="true" /></Button>}
                </Inline>
              </Inline>
            ))}
          </Stack>
        )}
      {podeEditar && (
        <form onSubmit={(ev) => { ev.preventDefault(); form.post(`/associacoes/mapa/${e.id}/oportunidades`, { preserveScroll: true, onSuccess: () => form.reset() }); }}>
          <Grid cols={12} gap={2} className="items-end">
            <Stack gap={1} className="col-span-12 sm:col-span-4">
              <Label htmlFor="op-titulo">Oportunidade</Label>
              <Input id="op-titulo" value={form.data.titulo} onChange={(ev) => form.setData('titulo', ev.target.value)} />
            </Stack>
            <Stack gap={1} className="col-span-12 sm:col-span-4">
              <Label htmlFor="op-det">Detalhe</Label>
              <Input id="op-det" value={form.data.detalhe} onChange={(ev) => form.setData('detalhe', ev.target.value)} />
            </Stack>
            <Stack gap={1} className="col-span-8 sm:col-span-2">
              <Label>Situação</Label>
              <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
                <SelectTrigger aria-label="Situação da oportunidade"><SelectValue /></SelectTrigger>
                <SelectContent>{Object.entries(situacoes).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
              </Select>
            </Stack>
            <Button className="col-span-4 sm:col-span-2" size="sm" type="submit" disabled={form.processing || !form.data.titulo.trim()}><Plus className="size-4" aria-hidden="true" /> Anotar</Button>
          </Grid>
        </form>
      )}
    </Stack>
  );
}

/* ───────────── Aba Dados ───────────── */
function AbaDados(p: Props) {
  const { entidade: e, podeEditar, canais, resultados, decisoes, motivos } = p;
  const [editando, setEditando] = useState(false);
  const [contato, setContato] = useState(false);
  const [tarefa, setTarefa] = useState(false);
  const [passo, setPasso] = useState(false);
  const ultimo = e.historico[0];
  const decidir = (decisao: string | null) => router.post(`/associacoes/mapa/${e.id}/decisao`, { decisao }, { preserveScroll: true });

  return (
    <Grid cols={3} gap={4} className="items-start p-4">
      <Stack gap={4} className="col-span-3 min-w-0 lg:col-span-2">
        <Card data-contract="dados">
          <CardHeader note="Do levantamento (Receita/BrasilAPI) · editável">
            <Inline justify="between"><CardTitle>Dados</CardTitle>{podeEditar && <Button variant="ghost" size="sm" onClick={() => setEditando(true)}><Pencil className="size-4" aria-hidden="true" /> Editar</Button>}</Inline>
          </CardHeader>
          <CardContent>
            <Grid cols={3} gap={4}>
              <Campo rotulo="CNPJ"><span className="tabular-nums">{e.cnpj ?? '—'}</span></Campo>
              <Campo rotulo="Abertura"><span className="tabular-nums">{dataBR(e.abertura)}{e.mrosc.aproximada ? ' · aproximada' : ''}</span></Campo>
              <Campo rotulo="Cidade">{ondeFica(e)}{e.regiao ? ` · ${e.regiao}` : ''}</Campo>
              <Campo rotulo="Liderança">{e.lider ?? 'a descobrir'}</Campo>
              <Campo rotulo="Tipo">{e.tipo ?? '—'}{e.status ? ` · ${e.status}` : ''}</Campo>
              <Campo rotulo="Fonte">{e.verificacao ?? e.fonte ?? '—'}</Campo>
              {(e.telefone || e.email || e.instagram) && <Campo rotulo="Contatos">{[e.telefone, e.email, e.instagram].filter(Boolean).join(' · ')}</Campo>}
              <Campo rotulo="Grupo de homens">{e.homens ? 'tem' : 'não informado'}</Campo>
            </Grid>
            {e.obs && <Text size="xs" tone="muted" className="mt-3">{e.obs}</Text>}
          </CardContent>
        </Card>

        <Card data-contract="proximo-passo">
          <CardHeader><CardTitle>Último contato e próximo passo</CardTitle></CardHeader>
          <CardContent>
            <Stack gap={3}>
              <Text size="sm">
                {ultimo
                  ? <>{dataBR(ultimo.data)} · {canais[ultimo.canal] ?? ultimo.canal} · <strong>{resultados[ultimo.resultado] ?? ultimo.resultado}</strong>{ultimo.texto ? `. ${ultimo.texto}` : ''}</>
                  : e.contato_levantamento ? `Do levantamento: ${e.contato_levantamento}` : 'Ainda sem contato.'}
              </Text>
              {passo
                ? <ProximoPasso e={e} onClose={() => setPasso(false)} />
                : e.proximo_passo && <Alert><AlertTitle>Próximo passo</AlertTitle><AlertDescription>{e.proximo_passo}</AlertDescription></Alert>}
              {podeEditar && !passo && (
                <Inline gap={2} wrap>
                  <Button size="sm" onClick={() => setContato(true)}><MessageSquarePlus className="size-4" aria-hidden="true" /> Registrar contato</Button>
                  <Button size="sm" variant="ghost" onClick={() => setPasso(true)}><Pencil className="size-4" aria-hidden="true" /> {e.proximo_passo ? 'Mudar o próximo passo' : 'Anotar o próximo passo'}</Button>
                  <Button size="sm" variant="ghost" onClick={() => setTarefa(true)}><ListPlus className="size-4" aria-hidden="true" /> Criar tarefa</Button>
                </Inline>
              )}
            </Stack>
          </CardContent>
        </Card>

        <Card data-contract="oportunidades">
          <CardHeader note="Só a plataforma vê"><CardTitle>Oportunidades anotadas</CardTitle></CardHeader>
          <CardContent><Oportunidades e={e} situacoes={p.situacoesOportunidade} podeEditar={podeEditar} /></CardContent>
        </Card>

        <Card data-contract="historico">
          <CardHeader><CardTitle>Histórico</CardTitle></CardHeader>
          <CardContent><Historico e={e} canais={canais} resultados={resultados} /></CardContent>
        </Card>
      </Stack>

      <Stack gap={4} className="col-span-3 min-w-0 lg:col-span-1">
        <Card data-contract="prioridade">
          <CardHeader note="A conta, item por item"><CardTitle>Prioridade</CardTitle></CardHeader>
          <CardContent>
            <Stack gap={2}>
              <Inline gap={2} align="baseline">
                <Text size="xl" weight="bold" numeric="tabular" className="text-[34px] leading-none">{e.prioridade.pontos}</Text>
                <Text size="sm" tone="muted">{e.posicao ? `pontos · ${e.posicao}º de ${e.candidatas}` : `pontos · ${motivos[e.prioridade.motivo ?? ''] ?? 'fora da fila'}`}</Text>
              </Inline>
              <Stack gap={0} divider>
                {e.prioridade.itens.map((i) => (
                  <Inline key={i.t} justify="between" className="py-2"><Text size="sm">{i.t}</Text><Text size="sm" weight="semibold" numeric="tabular">{i.v > 0 ? `+${i.v}` : '0'}</Text></Inline>
                ))}
              </Stack>
              {podeEditar && !e.cliente && (
                <Inline gap={2} wrap className="pt-1">
                  {e.decisao
                    ? <Button variant="ghost" size="sm" onClick={() => decidir(null)}>Voltar para a fila</Button>
                    : Object.entries(decisoes).map(([k, v]) => <Button key={k} variant="ghost" size="sm" onClick={() => decidir(k)}>{v}</Button>)}
                </Inline>
              )}
            </Stack>
          </CardContent>
        </Card>
        <Card data-contract="ativacao" className="border-primary/30">
          <CardHeader><CardTitle>Ativação</CardTitle></CardHeader>
          <CardContent>
            {e.cliente ? (
              <Stack gap={2}>
                <Badge variant="success">Cliente desde {dataBR(e.ativacao.ativada_em)}</Badge>
                <Text size="sm" tone="muted">Empresa #{e.ativacao.empresa} criada. O histórico de contatos fica na plataforma.</Text>
              </Stack>
            ) : (
              <Stack gap={3}>
                <Text size="sm" tone="muted">Ainda não é cliente. Ao ativar, o sistema cria a empresa dela já preenchida com estes dados, a diretoria e as anotações, liga o pacote da Associação e cria o acesso da presidente.</Text>
                {podeEditar && <Button asChild><Link href={`/associacoes/mapa/${e.id}/ativar`}>Ativar como cliente</Link></Button>}
              </Stack>
            )}
          </CardContent>
        </Card>
      </Stack>
      {editando && <EditarDados e={e} onClose={() => setEditando(false)} />}
      {contato && (
        <Sheet open onOpenChange={(aberto) => !aberto && setContato(false)}>
          <SheetContent className="w-full sm:max-w-lg">
            <Stack gap={4}>
              <SheetHeader><SheetTitle>Registrar contato</SheetTitle><SheetDescription>Entra no histórico e atualiza a situação do contato (e a prioridade).</SheetDescription></SheetHeader>
              <div className="mx-4"><RegistrarContato e={e} canais={canais} resultados={resultados} onClose={() => setContato(false)} /></div>
            </Stack>
          </SheetContent>
        </Sheet>
      )}
      {tarefa && <CriarTarefa e={e} onClose={() => setTarefa(false)} />}
    </Grid>
  );
}

/* ───────────── Aba Pesquisa de nível ───────────── */
function AbaPesquisa({ entidade: e, niveis, utilidadePublica, cadastroEstadual, podeEditar }: Props) {
  const form = useForm({
    itens: { ...e.pesquisa.marcados } as Record<string, boolean>,
    utilidade_publica: e.pesquisa.utilidade_publica,
    cadastro_estadual: e.pesquisa.cadastro_estadual,
    recursos: e.pesquisa.recursos ?? '',
    quem_respondeu: e.pesquisa.quem_respondeu ?? e.lider ?? '',
    data: e.pesquisa.data ?? hojeLocal(),
  });
  // Resultado ao vivo, na mesma regra do PesquisaDeNivel (servidor recalcula ao salvar).
  const avaliados = Object.entries(niveis).map(([n, def]) => {
    const itens = Object.entries(def.itens).map(([k, rotulo]) => ({ k, rotulo, ok: !!form.data.itens[k] }));
    const feitos = itens.filter((i) => i.ok).length;
    return { n: Number(n), def, itens, feitos, total: itens.length, completo: feitos === itens.length };
  });
  let nivel = 0;
  for (const a of avaliados) { if (a.completo) nivel = a.n; else break; }
  const proximo = avaliados.find((a) => a.n === nivel + 1);
  const n1 = { feitos: avaliados[0]?.feitos ?? 0, total: avaliados[0]?.total ?? 9, completo: avaliados[0]?.completo ?? false };
  const enviar = (ev: FormEvent) => { ev.preventDefault(); form.post(`/associacoes/mapa/${e.id}/pesquisa`, { preserveScroll: true }); };

  return (
    <form onSubmit={enviar}>
      <Grid cols={3} gap={4} className="items-start p-4">
        <Stack gap={3} className="col-span-3 min-w-0 lg:col-span-2">
          {avaliados.map((a) => (
            <Card key={a.n} data-contract={`nivel-${a.n}`}>
              <CardHeader>
                <Inline justify="between" gap={2}>
                  <CardTitle>{a.def.titulo}</CardTitle>
                  <Badge variant={a.completo ? 'success' : a.feitos > 0 ? 'warning' : 'neutral'}>{a.feitos} de {a.total}</Badge>
                </Inline>
              </CardHeader>
              <CardContent>
                <Stack gap={3}>
                  <Text size="xs" tone="muted">{a.def.permite}</Text>
                  <Grid cols={2} gap={2}>
                    {a.itens.map((i) => (
                      <Inline key={i.k} gap={2}>
                        <Checkbox id={`pq-${i.k}`} checked={i.ok} disabled={!podeEditar}
                          onCheckedChange={(v) => form.setData('itens', { ...form.data.itens, [i.k]: v === true })} />
                        <Label htmlFor={`pq-${i.k}`} className="font-normal">{i.rotulo}</Label>
                      </Inline>
                    ))}
                  </Grid>
                </Stack>
              </CardContent>
            </Card>
          ))}
        </Stack>
        <Stack gap={4} className="col-span-3 min-w-0 lg:col-span-1">
          <Card data-contract="resultado">
            <CardHeader note="Calculado pelas respostas"><CardTitle>Resultado</CardTitle></CardHeader>
            <CardContent>
              <Stack gap={3}>
                <Inline gap={2} align="baseline" wrap>
                  <Text size="xl" weight="bold" numeric="tabular" className="text-[30px] leading-none">Nível {nivel}</Text>
                  <Text size="sm" tone="muted">{proximo ? `faltam ${proximo.total - proximo.feitos} ${proximo.total - proximo.feitos === 1 ? 'item' : 'itens'} para o ${proximo.n}` : 'nível máximo'}</Text>
                </Inline>
                <Stack gap={1}>
                  <Inline justify="between"><Text size="xs" tone="muted">Itens do nível 1</Text><Text size="xs" weight="semibold" numeric="tabular">{n1.feitos} de {n1.total}</Text></Inline>
                  <div className="h-2 w-full overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuemin={0} aria-valuemax={n1.total} aria-valuenow={n1.feitos} aria-label="Itens do nível 1">
                    <div className={`h-full rounded-full ${n1.completo ? 'bg-success' : 'bg-warning'}`} style={{ width: `${(n1.feitos / n1.total) * 100}%` }} />
                  </div>
                </Stack>
                <Text size="sm"><strong>Alcance pelo MROSC:</strong> {e.mrosc.resumo}</Text>
                {e.mrosc.aproximada && <Text size="xs" tone="muted">Abertura conhecida só pelo mês: a data conta do último dia do mês, para não adiantar o pedido.</Text>}
                {e.pesquisa.data && <Text size="xs" tone="muted">Pesquisa salva em {dataBR(e.pesquisa.data)}.</Text>}
              </Stack>
            </CardContent>
          </Card>
          <Card data-contract="mais-da-pesquisa">
            <CardHeader><CardTitle>Mais da pesquisa</CardTitle></CardHeader>
            <CardContent>
              <Stack gap={3}>
                <Stack gap={1}>
                  <Label>Utilidade pública</Label>
                  <Select value={form.data.utilidade_publica} onValueChange={(v) => form.setData('utilidade_publica', v)} disabled={!podeEditar}>
                    <SelectTrigger aria-label="Utilidade pública"><SelectValue /></SelectTrigger>
                    <SelectContent>{Object.entries(utilidadePublica).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1}>
                  <Label>Cadastro estadual (SIGEF ou equivalente)</Label>
                  <Select value={form.data.cadastro_estadual} onValueChange={(v) => form.setData('cadastro_estadual', v)} disabled={!podeEditar}>
                    <SelectTrigger aria-label="Cadastro estadual"><SelectValue /></SelectTrigger>
                    <SelectContent>{Object.entries(cadastroEstadual).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="pq-rec">Recursos em andamento</Label>
                  <Textarea id="pq-rec" rows={2} placeholder="Emendas, editais, convênios" value={form.data.recursos} disabled={!podeEditar} onChange={(ev) => form.setData('recursos', ev.target.value)} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="pq-quem">Quem respondeu</Label>
                  <Input id="pq-quem" value={form.data.quem_respondeu} disabled={!podeEditar} onChange={(ev) => form.setData('quem_respondeu', ev.target.value)} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="pq-data">Data da pesquisa</Label>
                  <Input id="pq-data" type="date" max={hojeLocal()} value={form.data.data} disabled={!podeEditar} onChange={(ev) => form.setData('data', ev.target.value)} />
                  <Erro msg={form.errors.data} />
                </Stack>
              </Stack>
            </CardContent>
          </Card>
          {podeEditar && <Button type="submit" disabled={form.processing}><Check className="size-4" aria-hidden="true" /> Salvar pesquisa</Button>}
        </Stack>
      </Grid>
    </form>
  );
}

/* ───────────── Aba Documentos ───────────── */
function AbaDocumentos({ entidade: e, podeEditar }: Props) {
  const form = useForm({ nome: '', url: '', tipo: '', validade: '' });
  const enviar = (ev: FormEvent) => { ev.preventDefault(); form.post(`/associacoes/mapa/${e.id}/documentos`, { preserveScroll: true, onSuccess: () => form.reset() }); };
  const [pedirConfirmacao, dialogoConfirmacao] = useConfirmar();
  const tirar = (doc: string) => pedirConfirmacao({
    titulo: 'Tirar este documento da lista?',
    descricao: 'O arquivo no link não é apagado; só deixa de aparecer aqui.',
    rotulo: 'Tirar da lista',
    destrutiva: true,
    aoConfirmar: () => router.delete(`/associacoes/mapa/${e.id}/documentos/${doc}`, { preserveScroll: true }),
  });
  return (
    <Grid cols={3} gap={4} className="items-start p-4">
      {dialogoConfirmacao}
      <Card className="col-span-3 p-0 lg:col-span-2" data-contract="documentos">
        {e.documentos.length === 0 ? (
          <EmptyState icon="folder-open" title="Nenhum documento anexado" description="Estatuto, ata, cartão CNPJ e certidões: cole o link (Drive, site da associação, Receita)." />
        ) : (
          <div className="overflow-x-auto"><table className="w-full text-sm">
            <caption className="sr-only">Documentos da entidade</caption>
            <thead className="border-b border-border text-left text-xs text-muted-foreground">
              <tr><th scope="col" className="p-3">Documento</th><th scope="col" className="p-3">Anexado</th><th scope="col" className="p-3">Validade</th><th scope="col" className="p-3 text-right">Ações</th></tr>
            </thead>
            <tbody>
              {e.documentos.map((d, i) => (
                <tr key={d.id ?? i} className="border-b border-border">
                  <td className="p-3"><Stack gap={0}><Text size="sm" weight="medium">{d.nome}</Text>{d.tipo && <Text size="xs" tone="muted">{d.tipo}</Text>}</Stack></td>
                  <td className="p-3 tabular-nums">{dataBR(d.em)}{d.por ? ` · ${d.por}` : ''}</td>
                  <td className="p-3 tabular-nums">{d.validade ? dataBR(d.validade) : 'sem validade'}</td>
                  <td className="p-3">
                    <Inline gap={1} justify="end">
                      {d.url && <Button variant="ghost" size="sm" asChild><a href={d.url} target="_blank" rel="noreferrer noopener"><ExternalLink className="size-4" aria-hidden="true" /> Abrir</a></Button>}
                      {podeEditar && d.id && <Button variant="ghost" size="sm" aria-label={`Tirar ${d.nome}`} onClick={() => tirar(d.id as string)}><Trash2 className="size-4" aria-hidden="true" /></Button>}
                    </Inline>
                  </td>
                </tr>
              ))}
            </tbody>
          </table></div>
        )}
      </Card>
      {podeEditar && (
        <Card className="col-span-3 lg:col-span-1" data-contract="anexar">
          <CardHeader note="O arquivo fica onde está; aqui guardamos o link"><CardTitle>Anexar documento</CardTitle></CardHeader>
          <CardContent>
            <form onSubmit={enviar}>
              <Stack gap={3}>
                <Stack gap={1}>
                  <Label htmlFor="dc-titulo">Nome</Label>
                  <Input id="dc-titulo" value={form.data.nome} placeholder="Estatuto registrado" onChange={(ev) => form.setData('nome', ev.target.value)} />
                  <Erro msg={form.errors.nome} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="dc-url">Link</Label>
                  <Input id="dc-url" type="url" value={form.data.url} placeholder="https://" onChange={(ev) => form.setData('url', ev.target.value)} />
                  <Erro msg={form.errors.url} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="dc-tipo">Tipo (opcional)</Label>
                  <Input id="dc-tipo" value={form.data.tipo} placeholder="estatuto, ata, CNPJ, certidão" onChange={(ev) => form.setData('tipo', ev.target.value)} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="dc-val">Validade (opcional)</Label>
                  <Input id="dc-val" type="date" value={form.data.validade} onChange={(ev) => form.setData('validade', ev.target.value)} />
                </Stack>
                <Button type="submit" disabled={form.processing || !form.data.nome.trim() || !form.data.url.trim()}><Plus className="size-4" aria-hidden="true" /> Anexar</Button>
              </Stack>
            </form>
          </CardContent>
        </Card>
      )}
    </Grid>
  );
}

/* ───────────── Aba Contatos ───────────── */
function AbaContatos({ entidade: e, canais, resultados, podeEditar }: Props) {
  return (
    <Grid cols={3} gap={4} className="items-start p-4">
      <Card className="col-span-3 lg:col-span-2" data-contract="historico">
        <CardHeader note={e.contato ? `Situação: ${rotuloContato(e.contato)}` : undefined}><CardTitle>Histórico de contatos</CardTitle></CardHeader>
        <CardContent><Historico e={e} canais={canais} resultados={resultados} /></CardContent>
      </Card>
      {podeEditar && (
        <Card className="col-span-3 lg:col-span-1" data-contract="registrar">
          <CardHeader><CardTitle>Registrar contato</CardTitle></CardHeader>
          <CardContent><RegistrarContato e={e} canais={canais} resultados={resultados} /></CardContent>
        </Card>
      )}
    </Grid>
  );
}

/* ───────────── Aba Ativação ───────────── */
function AbaAtivar({ entidade: e, oQueVai, temPacote, podeEditar }: Props) {
  const form = useForm({ nome: e.lider ?? '', email: e.email ?? '', plano: 'associacao', compartilhar_diagnostico: true, confirmado: false });
  const [confirmar, setConfirmar] = useState(false);
  const errosForm = form.errors as Record<string, string | undefined>;
  if (e.cliente) {
    return (
      <Stack gap={4} className="p-4">
        <Alert data-contract="ja-cliente">
          <AlertTitle>{nomeCurto(e)} já é cliente</AlertTitle>
          <AlertDescription>Ativada em {dataBR(e.ativacao.ativada_em)} · empresa #{e.ativacao.empresa}. Ativar de novo não cria nada.</AlertDescription>
        </Alert>
      </Stack>
    );
  }
  const criar = () => {
    form.transform((d) => ({ ...d, confirmado: true }));
    form.post(`/associacoes/mapa/${e.id}/ativar`, { onFinish: () => setConfirmar(false) });
  };
  return (
    <Grid cols={3} gap={4} className="items-start p-4">
      <Stack gap={4} className="col-span-3 min-w-0 lg:col-span-2">
        <Card className="p-0" data-contract="o-que-vai">
          <CardHeader className="px-4 pt-4"><CardTitle>O que vai para a empresa nova</CardTitle></CardHeader>
          <Stack gap={0} divider className="border-t border-border">
            {oQueVai.map((l) => (
              <Grid key={l.t} cols={12} gap={3} className="items-center px-4 py-2.5">
                <Check className="col-span-1 size-4 text-success" aria-hidden="true" />
                <Text size="sm" className="col-span-7">{l.t}</Text>
                <Text size="xs" tone="muted" className="col-span-4">{l.d}</Text>
              </Grid>
            ))}
          </Stack>
        </Card>
        <Card data-contract="quem-administra">
          <CardHeader note="Recebe o acesso; cria a senha pelo &quot;Esqueci minha senha&quot;"><CardTitle>Quem vai administrar</CardTitle></CardHeader>
          <CardContent>
            <Grid cols={2} gap={3}>
              <Stack gap={1}>
                <Label htmlFor="at-nome">Nome</Label>
                <Input id="at-nome" value={form.data.nome} onChange={(ev) => form.setData('nome', ev.target.value)} />
                <Erro msg={form.errors.nome} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="at-email">E-mail para o acesso</Label>
                <Input id="at-email" type="email" placeholder="nome@exemplo.com" value={form.data.email} onChange={(ev) => form.setData('email', ev.target.value)} />
                <Erro msg={form.errors.email} />
              </Stack>
            </Grid>
          </CardContent>
        </Card>
        <Card data-contract="plano">
          <CardHeader><CardTitle>Plano</CardTitle></CardHeader>
          <CardContent>
            <RadioGroup value={form.data.plano} onValueChange={(v) => form.setData('plano', v)} className="flex-row gap-6">
              <Inline gap={2}><RadioGroupItem id="pl-assoc" value="associacao" /><Label htmlFor="pl-assoc">Associação</Label></Inline>
              <Inline gap={2}><RadioGroupItem id="pl-prem" value="premium" /><Label htmlFor="pl-prem">Premium</Label></Inline>
            </RadioGroup>
          </CardContent>
        </Card>
      </Stack>
      <Stack gap={4} className="col-span-3 min-w-0 lg:col-span-1">
        <Alert>
          <AlertTitle>A pesquisa é sua</AlertTitle>
          <AlertDescription>O diagnóstico fica na plataforma. Marque abaixo se quer que a associação veja o resultado nas notas da ficha dela.</AlertDescription>
        </Alert>
        <Inline gap={3} align="start">
          <Switch id="at-comp" checked={form.data.compartilhar_diagnostico} onCheckedChange={(v) => form.setData('compartilhar_diagnostico', v === true)} />
          <Stack gap={0}>
            <Label htmlFor="at-comp">Compartilhar o diagnóstico com a associação</Label>
            <Text size="xs" tone="muted">Ela vê o nível e o que falta, só para leitura</Text>
          </Stack>
        </Inline>
        {temPacote === false && <Alert variant="destructive"><AlertTitle>Falta o pacote</AlertTitle><AlertDescription>Nenhum pacote ativo com o módulo Associações. Crie um no Superadmin antes.</AlertDescription></Alert>}
        {(errosForm.ativar || errosForm.confirmado) && <Erro msg={errosForm.ativar ?? errosForm.confirmado} />}
        {podeEditar && <Button disabled={form.processing || !form.data.nome.trim() || !form.data.email.trim() || temPacote === false} onClick={() => setConfirmar(true)}>Criar a empresa e dar acesso</Button>}
        <Button variant="ghost" asChild><Link href={`/associacoes/mapa/${e.id}`}>Cancelar</Link></Button>
      </Stack>
      <AlertDialog open={confirmar} onOpenChange={setConfirmar}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Criar a empresa de {nomeCurto(e)}?</AlertDialogTitle>
            <AlertDialogDescription>
              Cria a empresa da associação com o plano {form.data.plano === 'premium' ? 'Premium' : 'Associação'}, o acesso de {form.data.nome || '—'} ({form.data.email || '—'}) e marca a entidade como cliente. Não se desfaz por aqui.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Voltar</AlertDialogCancel>
            <AlertDialogAction onClick={(ev) => { ev.preventDefault(); criar(); }} disabled={form.processing}>Criar a empresa</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </Grid>
  );
}

export default function Entidade(props: Props) {
  const { entidade: e, aba } = props;
  const base = `/associacoes/mapa/${e.id}`;
  const ghosts = [
    { key: 'dados', label: 'Dados', href: base },
    { key: 'pesquisa', label: 'Pesquisa de nível', href: `${base}/pesquisa` },
    ...(props.dossieUrl ? [{ key: 'dossie', label: 'Dossiê', href: props.dossieUrl }] : []),
    { key: 'documentos', label: 'Documentos', href: `${base}/documentos`, badge: e.documentos.length || undefined },
    { key: 'contatos', label: 'Contatos', href: `${base}/contatos`, badge: e.historico.length || undefined },
    { key: 'ativar', label: 'Ativação', href: `${base}/ativar` },
  ];
  const resultado = e.pesquisa.resultado;
  const subtitulo = aba === 'pesquisa'
    ? `Entidade · pesquisa de nível · nível ${resultado.nivel} · ${resultado.feitos_nivel1} de ${resultado.total_nivel1} itens do nível 1`
    : `Entidade · ${ondeFica(e)} · ${e.cliente ? 'cliente' : 'não é cliente'} · ${e.prioridade.pontos} pontos${e.posicao ? ` · ${ordinal(e.posicao)} da lista` : ''}${e.contato ? ` · ${rotuloContato(e.contato)}${e.ultimo_contato ? ` em ${dataBR(e.ultimo_contato).slice(0, 5)}` : ''}` : ''}`;

  return (
    <div data-screen-label="Plataforma · Entidade">
      <div data-contract="cabecalho">
        <PageHeader
          title={aba === 'ativar' && !e.cliente ? `Ativar ${nomeCurto(e)} como cliente` : nomeCurto(e)}
          subtitle={<Inline gap={2} wrap><span>{subtitulo}</span>{e.contato && <Badge variant={varianteContato(e.contato)}>{rotuloContato(e.contato)}</Badge>}{e.decisao && <Badge variant="neutral">{props.decisoes[e.decisao] ?? e.decisao}</Badge>}</Inline>}
          actions={props.dossieUrl ? <Button variant="ghost" asChild><a href={props.dossieUrl}><FileDown className="size-4" aria-hidden="true" /> Dossiê</a></Button> : undefined}
          below={<div className="px-6 pt-3"><PageHeaderTabs ghosts={ghosts} activeGhostKey={aba} density="compact" /></div>}
        />
      </div>
      {aba === 'dados' && <AbaDados {...props} />}
      {aba === 'pesquisa' && <AbaPesquisa {...props} />}
      {aba === 'documentos' && <AbaDocumentos {...props} />}
      {aba === 'contatos' && <AbaContatos {...props} />}
      {aba === 'ativar' && <AbaAtivar {...props} />}
    </div>
  );
}

Entidade.layout = (page: ReactNode & { props?: { entidade?: EntidadeFicha } }) => {
  const e = (page as { props?: { entidade?: EntidadeFicha } }).props?.entidade;
  return (
    <AppShellV2 breadcrumbItems={[
      { label: 'Plataforma', href: '/associacoes/plataforma' },
      { label: 'Entidades', href: '/associacoes/mapa' },
      { label: e ? nomeCurto(e) : 'Entidade' },
    ]}>{page}</AppShellV2>
  );
};
