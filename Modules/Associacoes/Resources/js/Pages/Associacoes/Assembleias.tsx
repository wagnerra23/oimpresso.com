// @memcofre
//   tela: /associacoes/assembleias
//   module: Associacoes
//   stories: US-ASSOC-025 (UC-ASSOCG-00..10) · US-ASSOC-032 (UC-ASSOCG-11..13, WhatsApp sem envio, portal e vazios)
//   permissao: associacoes.access · convocar, presença, deliberações e ata exigem associacoes.editar
//
// Assembleias (ADR 0470 · canvas AssocAssembleias e AssocConvocar). À esquerda a lista; à direita a
// assembleia aberta: dados e pauta, deliberações com os votos de cada item, lista de presença com
// quórum ao vivo e "depois da assembleia" (registrar realizada e gerar a ata em PDF, que vai para
// Documentos). Convocar abre o formulário com a prévia do edital ao lado.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { Copy, ExternalLink, FileText, Plus, Printer, Search } from 'lucide-react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { AvisoSemQuorum, VazioPrimeiraVez } from './_components/VaziosDaGestao';
import { cn } from '@/Lib/utils';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { primeiroErro, useConfirmar } from './_components/ConfirmarAcao';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { hojeLocal } from '@/Lib/datetime-br';

interface Linha {
  id: number; tipo: string; data: string; local: string; pauta: string; edital_publicado_em: string | null;
  situacao: 'convocada' | 'realizada' | 'cancelada'; ata_url: string | null; presentes?: number; associacao?: string | null;
  avisar_whatsapp: boolean; mostrar_no_portal: boolean;
}
interface Presenca { contact_id: number; associada_id: number; nome: string; nome_visivel: boolean; presente: boolean }
interface Deliberacao { item: string; favor: number | null; contra: number | null; abstencao: number | null; resultado: string }
interface Aberta extends Linha {
  quorum: { presentes: number; ativas: number; percentual: number | null };
  associadas: Presenca[];
  confirmacoes: number;
  deliberacoes: Deliberacao[];
  aviso_whatsapp: { mensagem: string; link: string } | null;
}
interface Props {
  associacao: { id: number; nome: string; sigla: string | null } | null;
  associacoes: { id: number; nome: string }[];
  pode_editar: boolean;
  tipos: string[];
  resultados: string[];
  ativas: number;
  /** Ativas que autorizaram WhatsApp: o aviso da convocação é só para elas. */
  com_whatsapp: number;
  assembleias: Linha[];
  aberta: Aberta | null;
  resumo: { convocadas: number; realizadas_no_ano: number; sem_ata: number };
}

const ROTULO_TIPO: Record<string, string> = { ordinaria: 'Ordinária', extraordinaria: 'Extraordinária' };
const SIGLA_TIPO: Record<string, string> = { ordinaria: 'AGO', extraordinaria: 'AGE' };
const ROTULO_RESULTADO: Record<string, string> = { pendente: '—', aprovado: 'Aprovado', rejeitado: 'Rejeitado', adiado: 'Adiado' };
const quando = (iso: string) => {
  const d = new Date(iso);
  return `${d.toLocaleDateString('pt-BR')} · ${d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`;
};
const dataBr = (d: string | null) => (d ? d.slice(0, 10).split('-').reverse().join('/') : '—');

function BadgeSituacao({ a }: { a: Linha }) {
  if (a.situacao === 'cancelada') return <Badge variant="neutral">Cancelada</Badge>;
  if (a.situacao === 'convocada') return <Badge variant="info">Convocada</Badge>;
  return a.ata_url ? <Badge variant="success">Ata ok</Badge> : <Badge variant="warning">Sem ata</Badge>;
}

/** Itens da pauta, um por linha, sem a numeração digitada. */
const itensDaPauta = (pauta: string) => pauta.split(/\r?\n/).map((l) => l.replace(/^\s*\d+[.)-]\s*/, '').trim()).filter(Boolean);
/** Convocar (canvas AssocConvocar): formulário em 2 passos e a prévia do edital ao lado. */
function Convocar({ associacao, associacoes, ativas, comWhatsapp, onClose }: { associacao: Props['associacao']; associacoes: Props['associacoes']; ativas: number; comWhatsapp: number; onClose: () => void }) {
  const form = useForm({
    tipo: 'ordinaria', data: '', local: '', pauta: '', edital_publicado_em: hojeLocal(), associacao_id: associacao?.id ?? (null as number | null),
    // US-ASSOC-032 (canvas AssocConvocar): "3 · Edital e aviso".
    avisar_whatsapp: true, mostrar_no_portal: true,
  });
  const quorum = Math.floor(ativas / 2) + 1;
  const itens = itensDaPauta(form.data.pauta);
  const nome = associacao?.nome ?? associacoes.find((a) => a.id === form.data.associacao_id)?.nome ?? 'a associação';
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/associacoes/assembleias', { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-4xl">
        <SheetHeader>
          <SheetTitle>Convocar assembleia</SheetTitle>
          <SheetDescription>O edital sai dos campos. A lista de presença e o quórum ficam na assembleia; a ata em PDF vai para Documentos.</SheetDescription>
        </SheetHeader>
        <Grid cols={2} gap={6} className="mx-4 pb-6">
          <form onSubmit={enviar}>
            <Stack gap={4}>
              {associacoes.length > 1 && (
                <Stack gap={1}>
                  <Label>Associação</Label>
                  <Select value={form.data.associacao_id ? String(form.data.associacao_id) : ''} onValueChange={(v) => form.setData('associacao_id', Number(v))}>
                    <SelectTrigger aria-label="Associação da assembleia"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>{associacoes.map((a) => <SafeSelectItem key={a.id} value={String(a.id)}>{a.nome}</SafeSelectItem>)}</SelectContent>
                  </Select>
                  {form.errors.associacao_id && <Text size="xs" tone="destructive">{form.errors.associacao_id}</Text>}
                </Stack>
              )}
              <Stack gap={1}>
                <Label>1 · Tipo</Label>
                <Segmented value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)} options={[{ value: 'ordinaria', label: 'Ordinária (AGO)' }, { value: 'extraordinaria', label: 'Extraordinária (AGE)' }]} />
              </Stack>
              <Grid cols={2} gap={3}>
                <Stack gap={1}>
                  <Label htmlFor="conv-data">Data e hora</Label>
                  <Input id="conv-data" type="datetime-local" value={form.data.data} onChange={(e) => form.setData('data', e.target.value)} />
                  {form.errors.data && <Text size="xs" tone="destructive">{form.errors.data}</Text>}
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="conv-edital">Publicação do edital</Label>
                  <Input id="conv-edital" type="date" value={form.data.edital_publicado_em} onChange={(e) => form.setData('edital_publicado_em', e.target.value)} />
                  {form.errors.edital_publicado_em && <Text size="xs" tone="destructive">{form.errors.edital_publicado_em}</Text>}
                </Stack>
              </Grid>
              <Stack gap={1}>
                <Label htmlFor="conv-local">Local</Label>
                <Input id="conv-local" value={form.data.local} onChange={(e) => form.setData('local', e.target.value)} />
                {form.errors.local && <Text size="xs" tone="destructive">{form.errors.local}</Text>}
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="conv-pauta">2 · Pauta (um assunto por linha)</Label>
                <Textarea id="conv-pauta" rows={4} value={form.data.pauta} onChange={(e) => form.setData('pauta', e.target.value)} />
                {form.errors.pauta && <Text size="xs" tone="destructive">{form.errors.pauta}</Text>}
              </Stack>
              <Text size="xs" tone="muted">Quórum de 1ª chamada sugerido: {quorum} presentes (metade das {ativas} ativas + 1). Confira no estatuto.</Text>
              <Stack gap={3} className="rounded-lg border border-border p-3" data-contract="edital-e-aviso">
                <Label>3 · Edital e aviso</Label>
                <Inline justify="between" align="start" gap={3}>
                  <Stack gap={0}>
                    <Label htmlFor="conv-zap">Avisar os associados por WhatsApp</Label>
                    <Text size="xs" tone="muted">Só as {comWhatsapp} que autorizaram WhatsApp. O sistema ainda não envia sozinho: depois de convocar, a mensagem fica pronta para copiar ou abrir no seu WhatsApp.</Text>
                  </Stack>
                  <Switch id="conv-zap" checked={form.data.avisar_whatsapp} onCheckedChange={(v) => form.setData('avisar_whatsapp', v)} />
                </Inline>
                <Inline justify="between" align="start" gap={3}>
                  <Stack gap={0}>
                    <Label htmlFor="conv-portal">Mostrar no portal do associado</Label>
                    <Text size="xs" tone="muted">Aparece em “Próxima assembleia”, com o botão Vou participar.</Text>
                  </Stack>
                  <Switch id="conv-portal" checked={form.data.mostrar_no_portal} onCheckedChange={(v) => form.setData('mostrar_no_portal', v)} />
                </Inline>
              </Stack>
              {(form.errors as Record<string, string | undefined>).assembleia && <Text size="sm" tone="destructive">{(form.errors as Record<string, string | undefined>).assembleia}</Text>}
              <Inline justify="end" gap={2}>
                <Button type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
                <Button type="submit" disabled={form.processing || !form.data.data || form.data.local.trim().length < 3 || itens.length === 0}>Convocar</Button>
              </Inline>
            </Stack>
          </form>
          <Card className="p-5" data-contract="previa-edital">
            <Stack gap={2}>
              <Text size="sm" weight="semibold" align="center" className="tracking-wide">EDITAL DE CONVOCAÇÃO</Text>
              <Text size="xs" align="center">Assembleia Geral {ROTULO_TIPO[form.data.tipo]}</Text>
              <Text size="sm">
                A presidência da {nome} convoca as associadas para a Assembleia Geral {ROTULO_TIPO[form.data.tipo]}
                {form.data.data ? `, no dia ${quando(form.data.data)}` : ', no dia [data]'}{form.data.local ? `, em ${form.data.local}` : ', em [local]'}, em primeira chamada com {quorum} presentes e, meia hora depois, em segunda chamada com qualquer número.
              </Text>
              <Text size="sm" weight="semibold">Ordem do dia</Text>
              {itens.length === 0 ? <Text size="sm" tone="muted">[itens da pauta]</Text> : (
                <ol className="list-decimal pl-5 text-sm">{itens.map((i) => <li key={i}>{i}</li>)}</ol>
              )}
              <Text size="xs" tone="muted">{dataBr(form.data.edital_publicado_em)}.</Text>
            </Stack>
          </Card>
        </Grid>
      </SheetContent>
    </Sheet>
  );
}

/**
 * Aviso de WhatsApp da convocação (US-ASSOC-032). O envio automático NÃO existe: a tela mostra a
 * mensagem pronta para copiar e o link wa.me para abrir no WhatsApp de quem convoca (lista de
 * transmissão ou grupo dos associados que autorizaram).
 */
function AvisoWhatsApp({ aviso, comWhatsapp }: { aviso: NonNullable<Aberta['aviso_whatsapp']>; comWhatsapp: number }) {
  const [copiado, setCopiado] = useState(false);
  const copiar = async () => {
    try {
      await navigator.clipboard.writeText(aviso.mensagem);
      setCopiado(true);
      window.setTimeout(() => setCopiado(false), 2500);
    } catch {
      setCopiado(false);
    }
  };
  return (
    <Card className="p-4" data-contract="aviso-whatsapp">
      <Stack gap={3}>
        <Inline justify="between" wrap gap={2}>
          <Stack gap={0}>
            <Text weight="semibold">Aviso por WhatsApp</Text>
            <Text size="sm" tone="muted">Mensagem pronta · {comWhatsapp} {comWhatsapp === 1 ? 'associado autorizou' : 'associados autorizaram'} WhatsApp</Text>
          </Stack>
          <Badge variant="warning">Envio automático ainda não existe</Badge>
        </Inline>
        <Text size="sm" tone="muted">O sistema não manda a mensagem sozinho. Copie e envie na lista de transmissão ou no grupo dos associados que autorizaram, ou abra direto no seu WhatsApp.</Text>
        <Textarea readOnly rows={6} aria-label="Mensagem da convocação" value={aviso.mensagem} />
        <Inline gap={2} wrap>
          <Button size="sm" variant="ghost" onClick={copiar}><Copy className="size-4" aria-hidden="true" /> {copiado ? 'Copiada' : 'Copiar mensagem'}</Button>
          <Button size="sm" asChild><a href={aviso.link} target="_blank" rel="noopener noreferrer"><ExternalLink className="size-4" aria-hidden="true" /> Abrir no WhatsApp</a></Button>
        </Inline>
      </Stack>
    </Card>
  );
}

function Deliberacoes({ a, resultados, podeEditar }: { a: Aberta; resultados: string[]; podeEditar: boolean }) {
  const form = useForm({ itens: a.deliberacoes });
  const muda = (i: number, campo: keyof Deliberacao, valor: string) => {
    const itens = form.data.itens.map((d, j) => (j === i ? { ...d, [campo]: campo === 'resultado' || campo === 'item' ? valor : valor === '' ? null : Number(valor) } : d));
    form.setData('itens', itens);
  };
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/associacoes/assembleias/${a.id}/deliberacoes`, { preserveScroll: true });
  };
  return (
    <Card className="p-0" data-contract="deliberacoes">
      <form onSubmit={salvar}>
        <Inline justify="between" className="border-b border-border p-4">
          <Stack gap={0}>
            <Text weight="semibold">Deliberações</Text>
            <Text size="sm" tone="muted">Preenchidas no dia · entram na ata com os votos de cada item</Text>
          </Stack>
          {podeEditar && a.situacao !== 'cancelada' && <Button type="submit" size="sm" disabled={form.processing || !form.isDirty}>Salvar votos</Button>}
        </Inline>
        {form.data.itens.length === 0 ? (
          <EmptyState icon="list" title="Pauta sem itens" description="A pauta vira os itens das deliberações, um por linha." />
        ) : (
          <Stack gap={0} divider>
            {form.data.itens.map((d, i) => (
              <Inline key={i} gap={3} wrap align="end" className="px-4 py-3">
                <Text size="sm" className="min-w-0 flex-1 pb-2">{i + 1}. {d.item}</Text>
                {(['favor', 'contra', 'abstencao'] as const).map((campo) => (
                  <Stack key={campo} gap={1} className="w-24">
                    <Label htmlFor={`delib-${i}-${campo}`} className="text-xs">{campo === 'favor' ? 'A favor' : campo === 'contra' ? 'Contra' : 'Abstenção'}</Label>
                    <Input id={`delib-${i}-${campo}`} type="number" min={0} inputMode="numeric" disabled={!podeEditar} value={d[campo] ?? ''} onChange={(e) => muda(i, campo, e.target.value)} />
                  </Stack>
                ))}
                <Segmented value={d.resultado} onValueChange={(v) => podeEditar && muda(i, 'resultado', v)} options={resultados.map((r) => ({ value: r, label: ROTULO_RESULTADO[r] ?? r, disabled: !podeEditar }))} />
              </Inline>
            ))}
          </Stack>
        )}
      </form>
    </Card>
  );
}
function ListaDePresenca({ a, podeEditar }: { a: Aberta; podeEditar: boolean }) {
  const [marcadas, setMarcadas] = useState<number[]>(() => a.associadas.filter((x) => x.presente).map((x) => x.contact_id));
  const [busca, setBusca] = useState('');
  const visiveis = useMemo(() => a.associadas.filter((x) => !busca.trim() || x.nome.toLowerCase().includes(busca.trim().toLowerCase())), [a.associadas, busca]);
  const ativas = a.quorum.ativas;
  const presentes = marcadas.length;
  const minimo = Math.floor(ativas / 2) + 1;
  const pct = ativas > 0 ? Math.min(100, Math.round((presentes * 100) / minimo)) : 0;
  const atingido = presentes >= minimo && ativas > 0;
  const mudou = presentes !== a.quorum.presentes || a.associadas.some((x) => x.presente !== marcadas.includes(x.contact_id));
  const [pedirConfirmacao, dialogoConfirmacao] = useConfirmar();
  const [erro, setErro] = useState<string | null>(null);
  const enviar = (acao: string, dados: Parameters<typeof router.post>[1] = {}) => {
    setErro(null);
    router.post(`/associacoes/assembleias/${a.id}/${acao}`, dados, { preserveScroll: true, onError: (e) => setErro(primeiroErro(e)) });
  };
  const salvar = () => enviar('presencas', { contact_ids: marcadas });

  return (
    <Grid cols={3} gap={4} data-contract="presenca">
      {dialogoConfirmacao}
      {erro && <div className="col-span-3"><ErroDaAcao mensagem={erro} onFechar={() => setErro(null)} /></div>}
      <Card className="col-span-3 p-4 lg:col-span-2">
        <Stack gap={3}>
          <Inline justify="between" wrap gap={2}>
            <Stack gap={0}>
              <Text weight="semibold">Lista de presença</Text>
              <Text size="sm" tone="muted">Associados ativos · marque quem assinou{a.confirmacoes > 0 ? ` · ${a.confirmacoes} confirmaram pelo portal` : ''}</Text>
            </Stack>
            <Inline gap={2}>
              <Button variant="ghost" size="sm" onClick={() => window.print()}><Printer className="size-4" aria-hidden="true" /> Imprimir lista</Button>
              {podeEditar && a.situacao !== 'cancelada' && <Button size="sm" disabled={!mudou} onClick={salvar}>Salvar presença</Button>}
            </Inline>
          </Inline>
          <Inline gap={2} wrap>
            <div className="relative w-full sm:w-72">
              <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
              <Input className="cw-input-icon-left" aria-label="Buscar associado na lista" placeholder="Buscar associado" value={busca} onChange={(e) => setBusca(e.target.value)} />
            </div>
            {podeEditar && <Button variant="ghost" size="sm" onClick={() => setMarcadas(a.associadas.map((x) => x.contact_id))}>Marcar todos</Button>}
            {podeEditar && <Button variant="ghost" size="sm" onClick={() => setMarcadas([])}>Limpar</Button>}
          </Inline>
          {a.associadas.length === 0 ? (
            <Text size="sm" tone="muted">Nenhum associado ativo.</Text>
          ) : (
            <Grid min="sm" gap={2}>
              {visiveis.map((x) => (
                <Inline key={x.contact_id} gap={2}>
                  <Checkbox
                    id={`pres-${x.contact_id}`}
                    checked={marcadas.includes(x.contact_id)}
                    disabled={!podeEditar || a.situacao === 'cancelada'}
                    onCheckedChange={(v) => setMarcadas((m) => (v === true ? [...m, x.contact_id] : m.filter((c) => c !== x.contact_id)))}
                  />
                  <Label htmlFor={`pres-${x.contact_id}`} className={cn(!x.nome_visivel && 'text-muted-foreground')}>{x.nome}</Label>
                </Inline>
              ))}
            </Grid>
          )}
        </Stack>
      </Card>
      <Stack gap={4} className="col-span-3 lg:col-span-1">
        {/* canvas AssocVazios · "sem quórum": presença salva abaixo do mínimo da 1ª chamada. */}
        {a.situacao !== 'cancelada' && a.quorum.presentes > 0 && a.quorum.presentes < minimo && <AvisoSemQuorum presentes={a.quorum.presentes} minimo={minimo} />}
        <Card className="p-4" data-contract="quorum">
          <Stack gap={2}>
            <Text weight="semibold">Quórum</Text>
            <Text size="sm" tone="muted">Sugerido para a 1ª chamada: {minimo} presentes (metade das {ativas} ativas + 1)</Text>
            <div role="progressbar" aria-label="Quórum" aria-valuemin={0} aria-valuemax={minimo} aria-valuenow={presentes} className="h-2 w-full overflow-hidden rounded-full bg-muted">
              <div className={cn('h-full rounded-full', atingido ? 'bg-success' : 'bg-warning')} style={{ width: `${pct}%` }} />
            </div>
            <Text size="sm" align="center"><strong>{presentes} presentes</strong> · {atingido ? 'quórum atingido' : `faltam ${Math.max(0, minimo - presentes)}`}</Text>
          </Stack>
        </Card>
        <Card className="p-4" data-contract="depois">
          <Stack gap={2}>
            <Text weight="semibold">Depois da assembleia</Text>
            {podeEditar && a.situacao === 'convocada' && (
              <Button variant="ghost" onClick={() => enviar('realizada')}>Registrar como realizada</Button>
            )}
            {podeEditar && a.situacao === 'realizada' && (
              <Button onClick={() => enviar('ata')}><FileText className="size-4" aria-hidden="true" /> {a.ata_url ? 'Gerar a ata de novo' : 'Gerar ata (PDF)'}</Button>
            )}
            {a.ata_url && <Button variant="ghost" asChild><a href={a.ata_url} target="_blank" rel="noreferrer">Abrir a ata</a></Button>}
            {podeEditar && a.situacao === 'convocada' && (
              <Button variant="ghost" size="sm" onClick={() => pedirConfirmacao({
                titulo: 'Cancelar esta assembleia?',
                descricao: 'A assembleia fica marcada como cancelada e a lista de presença deixa de ser editável. Para fazer outra, convoque de novo.',
                rotulo: 'Cancelar assembleia',
                destrutiva: true,
                aoConfirmar: () => enviar('cancelar'),
              })}>Cancelar assembleia</Button>
            )}
            <Text size="xs" tone="muted">A ata sai com pauta, presentes, quórum e votos de cada item (arts. 53 a 61 do Código Civil) e fica salva em Documentos.</Text>
          </Stack>
        </Card>
      </Stack>
    </Grid>
  );
}

export default function Assembleias({ associacao, associacoes, pode_editar, resultados, ativas, com_whatsapp, assembleias, aberta, resumo }: Props) {
  const [convocando, setConvocando] = useState(false);
  const abrir = (id: number) => router.get('/associacoes/assembleias', { ver: id }, { preserveScroll: true, preserveState: false });

  return (
    <div data-screen-label="Associação · Assembleias">

      <div data-contract="cabecalho">
        <AssociacaoHeader
          active="assembleias"
          title="Assembleias"
          subtitle={`${resumo.convocadas} convocada${resumo.convocadas === 1 ? '' : 's'} · ${resumo.realizadas_no_ano} realizada${resumo.realizadas_no_ano === 1 ? '' : 's'} neste ano${resumo.sem_ata ? ` · ${resumo.sem_ata} sem ata` : ''}`}
          actions={pode_editar ? <Button onClick={() => setConvocando(true)}><Plus className="size-4" aria-hidden="true" /> Convocar assembleia</Button> : undefined}
        />
      </div>
      <Grid cols={3} gap={4} className="p-4">
        <Stack gap={2} className="col-span-3 lg:col-span-1" data-contract="lista">
          {assembleias.length === 0 ? (
            <VazioPrimeiraVez
              icone="calendar"
              titulo="Nenhuma assembleia ainda"
              descricao="Convoque a primeira: o edital sai dos campos e a ata, da lista de presença e dos votos."
              acao={pode_editar ? <Button onClick={() => setConvocando(true)}><Plus className="size-4" aria-hidden="true" /> Convocar assembleia</Button> : undefined}
            />
          ) : assembleias.map((x) => (
            // Cada assembleia é um item da lista (PT-01 Lista com painel de detalhe).
            <article key={x.id}>
              <button
              type="button"
              onClick={() => abrir(x.id)}
              aria-current={aberta?.id === x.id ? 'true' : undefined}
              className={cn('w-full rounded-lg border p-3 text-left', aberta?.id === x.id ? 'border-primary bg-primary/5' : 'border-border bg-card hover:border-primary/50')}
            >
              <Stack gap={1}>
                <Inline justify="between" gap={2}>
                  <Text size="sm" weight="semibold">{SIGLA_TIPO[x.tipo] ?? x.tipo} {new Date(x.data).getFullYear()}{x.associacao && associacoes.length > 1 ? ` · ${x.associacao}` : ''}</Text>
                  <BadgeSituacao a={x} />
                </Inline>
                <Text size="xs" tone="muted" numeric="tabular">{quando(x.data)} · {x.presentes ?? 0} presentes</Text>
              </Stack>
            </button>
            </article>
          ))}
        </Stack>
        <Stack gap={4} className="col-span-3 lg:col-span-2">
          {aberta === null ? (
            <Card className="p-6"><Text size="sm" tone="muted">Escolha uma assembleia na lista para ver pauta, presença, votos e ata.</Text></Card>
          ) : (
            <>
              <Card className="p-4" data-contract="dados">
                <Stack gap={3}>
                  <Inline justify="between" gap={2}>
                    <Text weight="semibold">Assembleia Geral {ROTULO_TIPO[aberta.tipo]} {new Date(aberta.data).getFullYear()}</Text>
                    <BadgeSituacao a={aberta} />
                  </Inline>
                  <Grid fit="xs" gap={3}>
                    <Stack gap={0}><Text size="xs" tone="muted">Data</Text><Text size="sm" weight="semibold" numeric="tabular">{quando(aberta.data)}</Text></Stack>
                    <Stack gap={0}><Text size="xs" tone="muted">Local</Text><Text size="sm">{aberta.local}</Text></Stack>
                    <Stack gap={0}><Text size="xs" tone="muted">Edital publicado</Text><Text size="sm" numeric="tabular">{dataBr(aberta.edital_publicado_em)}</Text></Stack>
                    <Stack gap={0}><Text size="xs" tone="muted">Tipo</Text><Text size="sm">{ROTULO_TIPO[aberta.tipo]}</Text></Stack>
                  </Grid>
                  <Inline gap={2} wrap data-contract="chaves-convocacao">
                    <Badge variant={aberta.mostrar_no_portal ? 'info' : 'neutral'}>{aberta.mostrar_no_portal ? 'No portal do associado' : 'Fora do portal'}</Badge>
                    <Badge variant={aberta.avisar_whatsapp ? 'info' : 'neutral'}>{aberta.avisar_whatsapp ? 'Aviso por WhatsApp' : 'Sem aviso por WhatsApp'}</Badge>
                  </Inline>
                  <Stack gap={1}>
                    <Text size="xs" tone="muted">Pauta</Text>
                    <ol className="list-decimal pl-5 text-sm">{itensDaPauta(aberta.pauta).map((i) => <li key={i}>{i}</li>)}</ol>
                  </Stack>
                </Stack>
              </Card>
              {aberta.aviso_whatsapp && <AvisoWhatsApp aviso={aberta.aviso_whatsapp} comWhatsapp={com_whatsapp} />}
              <Deliberacoes key={`d-${aberta.id}`} a={aberta} resultados={resultados} podeEditar={pode_editar} />
              <ListaDePresenca key={`p-${aberta.id}`} a={aberta} podeEditar={pode_editar} />
            </>
          )}
        </Stack>
      </Grid>
      {convocando && <Convocar associacao={associacao} associacoes={associacoes} ativas={ativas} comWhatsapp={com_whatsapp} onClose={() => setConvocando(false)} />}
    </div>
  );
}

Assembleias.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Assembleias')}>{page}</AppShellV2>;
