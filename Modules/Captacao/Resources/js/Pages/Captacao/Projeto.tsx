// @memcofre
//   tela: /captacao/projetos/{id}
//   module: Captacao
//   stories: US-CAPT-009 (UC-CAPTG-00..08)
//   permissao: captacao.access · etapas e exigências exigem captacao.editar
//
// Página do projeto de captação (ADR 0470 · protótipos CaptProjeto e CaptExigencias). Cabeçalho com
// situação e valores, faixa de informações, progresso (etapas concluídas + exigências atendidas) e
// abas Etapas · Exigências do edital · Prestação de contas · Documentos. As exigências se dividem em
// "Dos documentos da associação" (só leitura, com a validade de lá) e "Deste edital" (anexa aqui).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactElement } from 'react';
import { ArrowDown, ArrowUp, FileText, Paperclip, Plus } from 'lucide-react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import CaptacaoHeader from './_components/CaptacaoHeader';
import RubricaTecnologia from './_components/RubricaTecnologia';
import { trilhaCaptacao } from './_components/trilhaCaptacao';
import { ROTULO_INSTRUMENTO, ROTULO_SITUACAO, ROTULO_TIPO, dataBr, moedaBr, type ProximoPrazo } from './_components/rotulos';

interface Projeto {
  id: number;
  titulo: string;
  objetivo: string | null;
  proponente_nome: string;
  proponente_cnpj: string | null;
  lider: string | null;
  fonte: string | null;
  tipo: string;
  instrumento: string | null;
  numero_termo: string | null;
  situacao: string;
  valor_solicitado: number | null;
  valor_aprovado: number | null;
  prazo_inscricao: string | null;
  execucao_inicio: string | null;
  execucao_fim: string | null;
  prestacao_contas_ate: string | null;
  prestacao_entregue_em: string | null;
  prestacao_url: string;
  progresso: number | null;
  etapas_total: number;
  etapas_concluidas: number;
  exigencias_total: number;
  exigencias_atendidas: number;
  proximo_prazo: ProximoPrazo | null;
}
interface Etapa { id: number; titulo: string; responsavel_contact_id: number | null; responsavel: string | null; prazo: string | null; concluida_em: string | null; ordem: number }
interface Exigencia { id: number; descricao: string; obrigatoria: boolean; atendida_em: string | null; documento_url: string | null }
interface DocAssociacao { id: number; tipo: string; descricao: string | null; validade: string | null; vencido: boolean; url: string }
interface Props {
  aba: 'etapas' | 'exigencias' | 'prestacao';
  pode_editar: boolean;
  dias_urgente: number;
  projeto: Projeto;
  etapas: Etapa[];
  exigencias: Exigencia[];
  documentos_associacao: DocAssociacao[];
}
type Aba = 'etapas' | 'exigencias' | 'prestacao' | 'documentos';

const ROTULO_DOC: Record<string, string> = {
  estatuto: 'Estatuto social registrado', ata_diretoria: 'Ata de eleição da diretoria', certidao: 'Certidão',
  relacao_dirigentes: 'Relação dos dirigentes', comprovante_endereco: 'Comprovante de endereço', conta_bancaria: 'Conta bancária',
  relatorio_anual: 'Relatório anual de atividades', utilidade_publica_municipal: 'Utilidade pública municipal',
  utilidade_publica_estadual: 'Utilidade pública estadual', ata_assembleia: 'Ata de assembleia', outro: 'Outro documento',
};

/** Badge do prazo da etapa: concluída, vencida, vence em N dias ou em dia. */
function badgeEtapa(e: Etapa, diasUrgente: number) {
  if (e.concluida_em) return <Badge variant="success">Concluída</Badge>;
  if (!e.prazo) return <Badge variant="neutral">Sem prazo</Badge>;
  const dias = Math.round((new Date(`${e.prazo}T00:00:00`).getTime() - new Date(new Date().toDateString()).getTime()) / 86400000);
  if (dias < 0) return <Badge variant="danger">Vencida há {-dias} {-dias === 1 ? 'dia' : 'dias'}</Badge>;
  if (dias === 0) return <Badge variant="danger">Vence hoje</Badge>;
  if (dias <= diasUrgente) return <Badge variant="warning">Vence em {dias} {dias === 1 ? 'dia' : 'dias'}</Badge>;
  return <Badge variant="neutral">Em dia</Badge>;
}

function Info({ rotulo, children }: { rotulo: string; children: React.ReactNode }) {
  return (
    <Stack gap={1}>
      <Text size="xs" tone="muted" className="uppercase tracking-wide">{rotulo}</Text>
      <Text size="sm">{children}</Text>
    </Stack>
  );
}
interface ContatoOpcao { id: number; nome: string }

/** Busca o responsável entre os contatos da empresa (mesma rota do líder do projeto). */
function BuscaResponsavel({ valor, onEscolher }: { valor: ContatoOpcao | null; onEscolher: (c: ContatoOpcao | null) => void }) {
  const [termo, setTermo] = useState('');
  const [opcoes, setOpcoes] = useState<ContatoOpcao[]>([]);
  const buscar = (q: string) => {
    setTermo(q);
    if (q.trim().length < 2) { setOpcoes([]); return; }
    fetch(`/captacao/projetos/contatos?q=${encodeURIComponent(q.trim())}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then((r) => (r.ok ? r.json() : { contatos: [] }))
      .then((d) => setOpcoes(d.contatos ?? []))
      .catch(() => setOpcoes([]));
  };
  if (valor) {
    return (
      <Inline justify="between" className="rounded-md border border-border px-3 py-2">
        <Text size="sm">{valor.nome}</Text>
        <Button type="button" variant="ghost" size="sm" onClick={() => onEscolher(null)}>Trocar</Button>
      </Inline>
    );
  }
  return (
    <Stack gap={1}>
      <Input id="capt-etapa-resp" aria-label="Buscar responsável nos contatos" placeholder="Nome do contato" value={termo} onChange={(e) => buscar(e.target.value)} />
      {opcoes.length > 0 && (
        <Stack gap={0} className="rounded-md border border-border">
          {opcoes.map((c) => (
            <Button key={c.id} type="button" variant="ghost" className="justify-start" onClick={() => { onEscolher(c); setOpcoes([]); }}>{c.nome}</Button>
          ))}
        </Stack>
      )}
    </Stack>
  );
}

function FormEtapa({ projetoId, etapa, onClose }: { projetoId: number; etapa: Etapa | null; onClose: () => void }) {
  // Nasce com o responsável gravado: vazio aqui era enviado como "sem responsável" ao mudar só título ou prazo.
  const [resp, setResp] = useState<ContatoOpcao | null>(
    etapa?.responsavel_contact_id && etapa.responsavel ? { id: etapa.responsavel_contact_id, nome: etapa.responsavel } : null,
  );
  const form = useForm({ titulo: etapa?.titulo ?? '', prazo: etapa?.prazo ?? '', responsavel_contact_id: null as number | null });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, prazo: d.prazo || null, responsavel_contact_id: resp?.id ?? null }));
    const opts = { preserveScroll: true, onSuccess: onClose };
    if (etapa) form.put(`/captacao/projetos/${projetoId}/etapas/${etapa.id}`, opts);
    else form.post(`/captacao/projetos/${projetoId}/etapas`, opts);
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar}>
          <Stack gap={4}>
            <SheetHeader>
              <SheetTitle>{etapa ? 'Editar etapa' : 'Nova etapa'}</SheetTitle>
              <SheetDescription>O responsável é um contato da associação. Ele não precisa usar o sistema.</SheetDescription>
            </SheetHeader>
            <Stack gap={3} className="mx-4">
              <Stack gap={1}>
                <Label htmlFor="capt-etapa-titulo">O que precisa ser feito</Label>
                <Input id="capt-etapa-titulo" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
                {form.errors.titulo && <Text size="xs" tone="destructive">{form.errors.titulo}</Text>}
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="capt-etapa-prazo">Prazo</Label>
                <Input id="capt-etapa-prazo" type="date" value={form.data.prazo} onChange={(e) => form.setData('prazo', e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="capt-etapa-resp">Responsável (opcional)</Label>
                <BuscaResponsavel valor={resp} onEscolher={setResp} />
                {form.errors.responsavel_contact_id && <Text size="xs" tone="destructive">{form.errors.responsavel_contact_id}</Text>}
              </Stack>
            </Stack>
            <SheetFooter>
              <Button type="submit" disabled={form.processing || !form.data.titulo.trim()}>{etapa ? 'Salvar etapa' : 'Incluir etapa'}</Button>
            </SheetFooter>
          </Stack>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function FormExigencia({ projetoId, onClose }: { projetoId: number; onClose: () => void }) {
  const form = useForm({ descricao: '', obrigatoria: true });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/captacao/projetos/${projetoId}/exigencias`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar}>
          <Stack gap={4}>
            <SheetHeader>
              <SheetTitle>Nova exigência do edital</SheetTitle>
              <SheetDescription>Documento que só este edital pede. Estatuto, ata e certidões já vêm dos Documentos da associação.</SheetDescription>
            </SheetHeader>
            <Stack gap={3} className="mx-4">
              <Stack gap={1}>
                <Label htmlFor="capt-exig-desc">Documento pedido</Label>
                <Input id="capt-exig-desc" value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
                {form.errors.descricao && <Text size="xs" tone="destructive">{form.errors.descricao}</Text>}
              </Stack>
              <Inline gap={2}>
                <Checkbox id="capt-exig-obrig" checked={form.data.obrigatoria} onCheckedChange={(v) => form.setData('obrigatoria', v === true)} />
                <Label htmlFor="capt-exig-obrig">Obrigatória (sem ela a inscrição não vale)</Label>
              </Inline>
            </Stack>
            <SheetFooter>
              <Button type="submit" disabled={form.processing || form.data.descricao.trim().length < 3}>Incluir exigência</Button>
            </SheetFooter>
          </Stack>
        </form>
      </SheetContent>
    </Sheet>
  );
}

/** Exigência que pede a declaração do art. 39 (Lei 13.019): só nela "Gerar pelo modelo" faz sentido. */
const ehArt39 = (x: Exigencia) => /art\.?\s*39|n[ãa]o\s+impedimento/i.test(x.descricao);

/**
 * Painel "Anexar documento à exigência" (protótipo CaptAnexar · US-CAPT-011): à esquerda as exigências
 * do edital com a situação, para trocar sem fechar; à direita a escolhida, com "Gerar pelo modelo"
 * (declaração do art. 39) ou "Enviar arquivo pronto", e "Marcar como atendida" quando o documento
 * chega por fora. Anexar deixa a exigência atendida (GestaoDoProjeto::anexar).
 */
function AnexarExigencia({ projetoId, exigencias, inicial, podeMarcar, onClose }: { projetoId: number; exigencias: Exigencia[]; inicial: Exigencia; podeMarcar: boolean; onClose: () => void }) {
  const [atualId, setAtualId] = useState(inicial.id);
  const exigencia = exigencias.find((x) => x.id === atualId) ?? inicial;
  const [modo, setModo] = useState<'gerar' | 'enviar'>(ehArt39(inicial) ? 'gerar' : 'enviar');
  const form = useForm<{ arquivo: File | null }>({ arquivo: null });
  const atendidas = exigencias.filter((x) => x.atendida_em).length;
  const trocar = (x: Exigencia) => {
    setAtualId(x.id);
    setModo(ehArt39(x) ? 'gerar' : 'enviar');
    form.reset();
    form.clearErrors();
  };
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/captacao/projetos/${projetoId}/exigencias/${exigencia.id}/documento`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-3xl">
        <SheetHeader>
          <SheetTitle>Anexar documento à exigência</SheetTitle>
          <SheetDescription>{atendidas} de {exigencias.length} exigências do edital atendidas. Ao anexar, a exigência fica atendida.</SheetDescription>
        </SheetHeader>
        <Grid gap={4} className="mx-4 pb-4 sm:grid-cols-[220px_1fr]">
          <Stack gap={1} data-contract="exigencias-do-painel" role="listbox" aria-label="Exigências do edital">
            {exigencias.map((x) => (
              <button
                key={x.id}
                type="button"
                role="option"
                aria-selected={x.id === exigencia.id}
                onClick={() => trocar(x)}
                className={x.id === exigencia.id ? 'flex flex-col items-start gap-1 rounded-md bg-accent px-3 py-2 text-left' : 'flex flex-col items-start gap-1 rounded-md px-3 py-2 text-left hover:bg-muted'}
              >
                <Text size="sm">{x.descricao}</Text>
                {x.atendida_em ? <Badge variant="success">Atendida</Badge> : <Badge variant={x.obrigatoria ? 'danger' : 'neutral'}>Pendente</Badge>}
              </button>
            ))}
          </Stack>
          <Stack gap={4} data-contract="exigencia-escolhida">
            <Stack gap={1}>
              <Text size="xs" tone="muted">{exigencia.obrigatoria ? 'Exigência obrigatória' : 'Exigência desejável'}</Text>
              <Text weight="semibold">{exigencia.descricao}</Text>
              {exigencia.documento_url && <a href={exigencia.documento_url} target="_blank" rel="noreferrer" className="text-sm text-primary underline-offset-4 hover:underline">Ver o anexo atual</a>}
            </Stack>
            {ehArt39(exigencia) && (
              <Segmented value={modo} onValueChange={(v) => setModo(v as 'gerar' | 'enviar')} options={[{ value: 'gerar', label: 'Gerar pelo modelo' }, { value: 'enviar', label: 'Enviar arquivo pronto' }]} />
            )}
            {modo === 'gerar' && ehArt39(exigencia) ? (
              <Stack gap={2} className="rounded-md border border-border p-3">
                <Text size="sm">Art. 39 da Lei 13.019: a associação declara que não tem contas rejeitadas, dirigente com cargo público nem parente até 2º grau de quem decide.</Text>
                <Text size="xs" tone="muted">Nome, CNPJ e presidente vêm do cadastro e da ata atual. Gere, imprima, peça a assinatura e envie de volta.</Text>
                <Inline gap={2} wrap>
                  <Button type="button" variant="ghost" size="sm" asChild><a href={`/captacao/projetos/${projetoId}/declaracao-art39.pdf`} target="_blank" rel="noreferrer">Baixar para assinar</a></Button>
                  <Button type="button" size="sm" onClick={() => router.post(`/captacao/projetos/${projetoId}/exigencias/${exigencia.id}/art39`, {}, { preserveScroll: true })}>Gerar e anexar</Button>
                </Inline>
              </Stack>
            ) : (
              <form onSubmit={enviar}>
                <Stack gap={2}>
                  <Label htmlFor="capt-exig-arquivo">PDF ou foto (até 10 MB)</Label>
                  <Input key={exigencia.id} id="capt-exig-arquivo" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
                  {form.errors.arquivo && <Text size="xs" tone="destructive">{form.errors.arquivo}</Text>}
                  <Button type="submit" className="self-start" disabled={form.processing || !form.data.arquivo}><Paperclip className="size-4" aria-hidden="true" /> Anexar</Button>
                </Stack>
              </form>
            )}
          </Stack>
        </Grid>
        <SheetFooter>
          {podeMarcar && (
            <Button type="button" variant="outline" onClick={() => router.post(`/captacao/projetos/${projetoId}/exigencias/${exigencia.id}/atender`, { atendida: !exigencia.atendida_em }, { preserveScroll: true })}>
              {exigencia.atendida_em ? 'Reabrir' : 'Marcar como atendida'}
            </Button>
          )}
          <Button type="button" variant="ghost" onClick={onClose}>Fechar</Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

export default function ProjetoPage({ aba, pode_editar, dias_urgente, projeto: p, etapas, exigencias, documentos_associacao }: Props) {
  const [ativa, setAtiva] = useState<Aba>(aba);
  const [editandoEtapa, setEditandoEtapa] = useState<Etapa | 'nova' | null>(null);
  const [novaExig, setNovaExig] = useState(false);
  const [anexando, setAnexando] = useState<Exigencia | null>(null);
  const base = `/captacao/projetos/${p.id}`;
  const post = (url: string, dados: Record<string, string | number | boolean | number[]>) => router.post(url, dados, { preserveScroll: true });
  const mover = (i: number, delta: number) => {
    const ids = etapas.map((e) => e.id);
    const [x] = ids.splice(i, 1);
    if (x === undefined) return;
    ids.splice(i + delta, 0, x);
    post(`${base}/etapas/ordem`, { ids });
  };
  const docsVencidos = documentos_associacao.filter((d) => d.vencido).length;
  const edital = exigencias;
  const atendidasEdital = edital.filter((x) => x.atendida_em).length;
  const anexados = edital.filter((x) => x.documento_url);

  return (
    <div data-screen-label="Captação · Projeto">

      <div data-contract="cabecalho">
        <CaptacaoHeader
          active="projetos"
          title={p.titulo}
          subtitle={`${ROTULO_TIPO[p.tipo] ?? p.tipo} · ${ROTULO_SITUACAO[p.situacao] ?? p.situacao}${p.proximo_prazo ? ` · ${p.proximo_prazo.rotulo} até ${dataBr(p.proximo_prazo.data)}` : ''}`}
          actions={pode_editar && ['ideia', 'elaboracao'].includes(p.situacao) ? (
            <Button onClick={() => post(`${base}/situacao`, { situacao: 'inscrito' })}>Marcar como inscrito</Button>
          ) : undefined}
        />
      </div>
      <Stack gap={4} className="p-4">
        <Card data-contract="faixa" className="p-4">
          <Grid fit="sm" gap={4}>
            <Info rotulo="Fonte">{p.fonte ?? 'Ainda sem fonte'}</Info>
            <Info rotulo="Instrumento">{p.instrumento ? ROTULO_INSTRUMENTO[p.instrumento] ?? p.instrumento : '—'}</Info>
            <Info rotulo="Nº do termo">{p.numero_termo ?? 'Após aprovação'}</Info>
            <Info rotulo="Proponente">{p.proponente_nome}</Info>
            <Info rotulo="Líder">{p.lider ?? '—'}</Info>
            <Info rotulo="Pedido / aprovado">{moedaBr(p.valor_solicitado)} / {moedaBr(p.valor_aprovado)}</Info>
            <Info rotulo="Inscrição até">{dataBr(p.prazo_inscricao)}</Info>
            <Info rotulo="Execução">{p.execucao_inicio || p.execucao_fim ? `${dataBr(p.execucao_inicio)} a ${dataBr(p.execucao_fim)}` : '—'}</Info>
          </Grid>
        </Card>
        <Stack gap={1} data-contract="progresso">
          <Inline justify="between">
            <Text size="sm" tone="muted">{p.etapas_concluidas} de {p.etapas_total} etapas · {p.exigencias_atendidas} de {p.exigencias_total} exigências</Text>
            <Text size="sm" weight="semibold" numeric="tabular">{p.progresso === null ? '—' : `${p.progresso}%`}</Text>
          </Inline>
          <div role="progressbar" aria-label="Progresso do projeto" aria-valuemin={0} aria-valuemax={100} aria-valuenow={p.progresso ?? 0} className="h-2 w-full overflow-hidden rounded-full bg-muted">
            <div className="h-full rounded-full bg-primary" style={{ width: `${p.progresso ?? 0}%` }} />
          </div>
        </Stack>
        <Segmented
          value={ativa}
          onValueChange={(v) => setAtiva(v as Aba)}
          options={[
            { value: 'etapas', label: `Etapas (${etapas.length})` },
            { value: 'exigencias', label: `Exigências do edital (${exigencias.length + documentos_associacao.length})` },
            { value: 'prestacao', label: 'Prestação de contas' },
            { value: 'documentos', label: `Documentos (${anexados.length})` },
          ]}
        />

        {ativa === 'etapas' && (
          <Card data-contract="etapas" className="p-0">
            <Inline justify="between" className="border-b border-border p-4">
              <Stack gap={0}>
                <Text weight="semibold">Etapas e cronograma</Text>
                <Text size="sm" tone="muted">Cada etapa tem um responsável e um prazo.</Text>
              </Stack>
              {pode_editar && <Button variant="ghost" size="sm" onClick={() => setEditandoEtapa('nova')}><Plus className="size-4" aria-hidden="true" /> Nova etapa</Button>}
            </Inline>
            {etapas.length === 0 ? (
              <EmptyState icon="list-checks" title="Nenhuma etapa ainda" description="Comece pelo edital: ler, montar o plano de trabalho, orçar, aprovar na diretoria e inscrever." />
            ) : (
              <Stack gap={0} divider>
                {etapas.map((e, i) => (
                  <Inline key={e.id} gap={3} wrap className="px-4 py-3">
                    <Inline gap={2} className="min-w-0 flex-1">
                      <Checkbox
                        id={`capt-etapa-${e.id}`}
                        checked={Boolean(e.concluida_em)}
                        disabled={!pode_editar}
                        onCheckedChange={(v) => post(`${base}/etapas/${e.id}/concluir`, { concluida: v === true })}
                      />
                      <Label htmlFor={`capt-etapa-${e.id}`} className={e.concluida_em ? 'text-muted-foreground line-through' : ''}>{e.titulo}</Label>
                    </Inline>
                    <Text size="sm" tone="muted" className="w-44">{e.responsavel ?? 'Sem responsável'}</Text>
                    <Text size="sm" numeric="tabular" className="w-24">{dataBr(e.prazo)}</Text>
                    <span className="w-36">{badgeEtapa(e, dias_urgente)}</span>
                    {pode_editar && (
                      <Inline gap={1}>
                        <Button variant="ghost" size="sm" aria-label={`Subir ${e.titulo}`} disabled={i === 0} onClick={() => mover(i, -1)}><ArrowUp className="size-4" aria-hidden="true" /></Button>
                        <Button variant="ghost" size="sm" aria-label={`Descer ${e.titulo}`} disabled={i === etapas.length - 1} onClick={() => mover(i, 1)}><ArrowDown className="size-4" aria-hidden="true" /></Button>
                        <Button variant="ghost" size="sm" onClick={() => setEditandoEtapa(e)}>Editar</Button>
                      </Inline>
                    )}
                  </Inline>
                ))}
              </Stack>
            )}
          </Card>
        )}
        {ativa === 'exigencias' && (
          <Stack gap={4} data-contract="exigencias">
            <Alert>
              <AlertTitle>Documentos da associação entram sozinhos</AlertTitle>
              <AlertDescription>Estatuto, ata, CNPJ e certidões vêm dos Documentos da associação, com a validade de lá. Atualizou lá, atualiza aqui. Nada é anexado duas vezes.</AlertDescription>
            </Alert>
            <Card className="p-0">
              <Inline justify="between" className="border-b border-border p-4">
                <Stack gap={0}>
                  <Text weight="semibold">Dos documentos da associação</Text>
                  <Text size="sm" tone="muted">Somente leitura aqui · trocar em Associação › Documentos e diretoria</Text>
                </Stack>
                <Badge variant={docsVencidos > 0 ? 'warning' : 'success'}>{documentos_associacao.length - docsVencidos} de {documentos_associacao.length} em dia</Badge>
              </Inline>
              {documentos_associacao.length === 0 ? (
                <EmptyState icon="folder-open" title="Nenhum documento da associação" description="Envie estatuto, ata e certidões em Associação › Documentos e diretoria." />
              ) : (
                <Stack gap={0} divider>
                  {documentos_associacao.map((d) => (
                    <Inline key={d.id} gap={3} wrap className="px-4 py-3">
                      <Text size="sm" className="min-w-0 flex-1">{d.descricao || ROTULO_DOC[d.tipo] || d.tipo}</Text>
                      <Text size="xs" tone="muted" numeric="tabular" className="w-36">{d.validade ? `vale até ${dataBr(d.validade)}` : 'sem validade'}</Text>
                      <a href={d.url} target="_blank" rel="noreferrer" className="w-24 text-sm text-primary underline-offset-4 hover:underline">Abrir</a>
                      <span className="w-36">{d.vencido ? <Badge variant="danger">Vencido</Badge> : <Badge variant="success">Em Documentos</Badge>}</span>
                    </Inline>
                  ))}
                </Stack>
              )}
            </Card>
            <Card className="p-0">
              <Inline justify="between" className="border-b border-border p-4">
                <Stack gap={0}>
                  <Text weight="semibold">Deste edital</Text>
                  <Text size="sm" tone="muted">Pedidos só deste projeto · anexe aqui</Text>
                </Stack>
                <Inline gap={2}>
                  <Badge variant={atendidasEdital === edital.length ? 'success' : 'warning'}>{atendidasEdital} de {edital.length}</Badge>
                  {pode_editar && <Button variant="ghost" size="sm" onClick={() => setNovaExig(true)}><Plus className="size-4" aria-hidden="true" /> Nova exigência</Button>}
                </Inline>
              </Inline>
              {edital.length === 0 ? (
                <EmptyState icon="clipboard-list" title="Nenhuma exigência deste edital" description="Inclua o que o edital pede além dos documentos da associação: plano de trabalho, declarações, cartas de apoio." />
              ) : (
                <Stack gap={0} divider>
                  {edital.map((x) => (
                    <Inline key={x.id} gap={3} wrap className="px-4 py-3">
                      <Text size="sm" className="min-w-0 flex-1">{x.descricao}</Text>
                      <Text size="xs" tone="muted" className="w-24">{x.obrigatoria ? 'Obrigatória' : 'Desejável'}</Text>
                      <span className="w-24">{x.documento_url ? <a href={x.documento_url} target="_blank" rel="noreferrer" className="text-sm text-primary underline-offset-4 hover:underline">Ver anexo</a> : <Text size="sm" tone="muted">—</Text>}</span>
                      <span className="w-32">{x.atendida_em ? <Badge variant="success">Atendida</Badge> : <Badge variant={x.obrigatoria ? 'danger' : 'neutral'}>Pendente</Badge>}</span>
                      {pode_editar && (
                        <Inline gap={1}>
                          <Button variant="ghost" size="sm" onClick={() => setAnexando(x)}><Paperclip className="size-4" aria-hidden="true" /> Anexar</Button>
                          <Button variant="ghost" size="sm" onClick={() => post(`${base}/exigencias/${x.id}/atender`, { atendida: !x.atendida_em })}>{x.atendida_em ? 'Reabrir' : 'Marcar atendida'}</Button>
                        </Inline>
                      )}
                    </Inline>
                  ))}
                </Stack>
              )}
            </Card>
          </Stack>
        )}

        {/* E1-08 (ADR 0478): tecnologia paga pelo edital, como rubrica do plano de trabalho. */}
        {ativa === 'prestacao' && <RubricaTecnologia projetoId={p.id} podeEditar={pode_editar} />}

        {ativa === 'prestacao' && (
          <Card data-contract="prestacao" className="p-4">
            {['aprovado', 'captando', 'execucao', 'prestacao_contas', 'encerrado'].includes(p.situacao) ? (
              <Stack gap={2}>
                <Text weight="semibold">Prestação de contas</Text>
                <Text size="sm" tone="muted">Plano de trabalho, despesas com comprovante e relatórios ficam na tela de Prestação de contas, já filtrada por este projeto.{p.prestacao_contas_ate ? ` Prazo: ${dataBr(p.prestacao_contas_ate)}.` : ''}{p.prestacao_entregue_em ? ` Entregue em ${dataBr(p.prestacao_entregue_em)}.` : ''}</Text>
                <Inline><Button asChild><Link href={p.prestacao_url}><FileText className="size-4" aria-hidden="true" /> Abrir a prestação de contas</Link></Button></Inline>
              </Stack>
            ) : (
              <EmptyState icon="file-check" title="A prestação de contas começa na aprovação" description="Quando o projeto for aprovado, o plano de trabalho e as despesas com comprovante ficam na Prestação de contas, e os relatórios do objeto e financeiro saem em PDF." action={<Button variant="ghost" asChild><Link href={p.prestacao_url}>Ver a prestação</Link></Button>} />
            )}
          </Card>
        )}

        {ativa === 'documentos' && (
          <Card data-contract="documentos" className="p-0">
            {anexados.length === 0 ? (
              <EmptyState icon="paperclip" title="Nenhum documento anexado ao projeto" description="Os anexos das exigências deste edital aparecem aqui." />
            ) : (
              <Stack gap={0} divider>
                {anexados.map((x) => (
                  <Inline key={x.id} gap={3} className="px-4 py-3">
                    <Text size="sm" className="min-w-0 flex-1">{x.descricao}</Text>
                    <a href={x.documento_url ?? '#'} target="_blank" rel="noreferrer" className="text-sm text-primary underline-offset-4 hover:underline">Abrir</a>
                  </Inline>
                ))}
              </Stack>
            )}
          </Card>
        )}
      </Stack>
      {editandoEtapa && <FormEtapa projetoId={p.id} etapa={editandoEtapa === 'nova' ? null : editandoEtapa} onClose={() => setEditandoEtapa(null)} />}
      {novaExig && <FormExigencia projetoId={p.id} onClose={() => setNovaExig(false)} />}
      {anexando && <AnexarExigencia projetoId={p.id} exigencias={edital} inicial={anexando} podeMarcar={pode_editar} onClose={() => setAnexando(null)} />}
    </div>
  );
}

ProjetoPage.layout = (page: ReactElement<Props>) => (
  <AppShellV2 breadcrumbItems={trilhaCaptacao('Projetos', '/captacao/projetos', page?.props?.projeto?.titulo ?? 'Projeto')}>{page}</AppShellV2>
);