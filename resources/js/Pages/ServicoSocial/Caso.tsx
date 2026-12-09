// @memcofre
//   tela: /servico-social/casos/{plano}
//   module: ServicoSocial
//   stories: US-SS-001, US-SS-002, US-SS-004, US-SS-005 (UC-SSC-01..08)
//   permissao: servicosocial.access + perfil CRESS ativo (assistente social do caso ou custodiante) — nem o gestor abre
//
// Caso do assistente social (PT-03 · Res. CFESS 556/2009 · ADR 0461): o compartimento sigiloso,
// visível só a assistentes sociais, e o estudo social e o parecer social no modelo CFESS, assinados
// com ICP-Brasil. Toda abertura fica na auditoria. Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Lock, PenLine, Plus, ShieldCheck } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import { DossieCartao, DossieFaixa, DossieQuemVe, DossieTrilha, type EtapaDossie } from '@/Components/shared/Dossie';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import AssinarIcp from './_components/AssinarIcp';
import Encaminhamentos, { type ChecklistDireitos, type EncaminhamentoTela } from './_components/Encaminhamentos';
import FichaSocioeconomica, { type FichaTela, type OpcoesCadunico } from './_components/FichaSocioeconomica';

interface Modelo { tipo: string; rotulo: string; campos: { campo: string; rotulo: string }[] }
interface DocumentoTela { id: number; tipo: string; rotulo: string; campos: Record<string, string>; assinado_em: string | null; hash: string | null; documento: string | null }
interface SigilosoTela { id: number; tipo: string; texto: string; autor: string; custodiante: string; em: string | null }

interface Props {
  plano: { id: number; titulo: string; paciente: string };
  perfil: { cress: string } | null;
  pode_escrever: boolean;
  tipos: Record<string, string>;
  sigilosos: SigilosoTela[];
  modelos: Modelo[];
  documentos: DocumentoTela[];
  /** US-SS-004: regras do checklist (do Direitos) e encaminhamentos; só para o assistente social do caso. */
  checklist: ChecklistDireitos | null;
  /** US-SS-005: ficha vigente compatível com o CadÚnico e as listas fechadas; só para o assistente social do caso. */
  ficha: FichaTela | null;
  cadunico: OpcoesCadunico | null;
  encaminhamentos: EncaminhamentoTela[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true };

function NovoSigiloso({ planoId, tipos }: { planoId: number; tipos: Record<string, string> }) {
  const form = useForm({ tipo: 'anotacao', texto: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/servico-social/casos/${planoId}/sigiloso`, { ...OPCOES, onSuccess: () => form.reset('texto') });
  };

  return (
    <Stack gap={2} asChild>
      <form onSubmit={enviar}>
        <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
          <SelectTrigger aria-label="Tipo de registro" className="w-56"><SelectValue /></SelectTrigger>
          <SelectContent>{Object.entries(tipos).map(([k, r]) => <SelectItem key={k} value={k}>{r}</SelectItem>)}</SelectContent>
        </Select>
        <Label htmlFor="ss-sig-texto" className="sr-only">Registro sigiloso</Label>
        <Textarea id="ss-sig-texto" rows={4} placeholder="Registro técnico sigiloso" value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} />
        {form.errors.texto && <p className="text-xs text-destructive">{form.errors.texto}</p>}
        <Inline justify="end">
          <Button type="submit" size="sm" disabled={form.processing || form.data.texto.trim() === ''}><Lock className="size-4" aria-hidden="true" /> Gravar no sigiloso</Button>
        </Inline>
      </form>
    </Stack>
  );
}

function FormDocumento({ planoId, modelo, doc, onAssinar }: { planoId: number; modelo: Modelo; doc?: DocumentoTela; onAssinar?: () => void }) {
  const form = useForm({ tipo: modelo.tipo, campos: Object.fromEntries(modelo.campos.map((c) => [c.campo, doc?.campos[c.campo] ?? ''])) as Record<string, string> });
  const assinado = !!doc?.assinado_em;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    if (doc) form.put(`/servico-social/documentos/${doc.id}`, OPCOES);
    else form.post(`/servico-social/casos/${planoId}/documentos`, OPCOES);
  };

  return (
    <Stack gap={3} asChild>
      <form onSubmit={enviar}>
        {modelo.campos.map((c) => (
          <Stack key={c.campo} gap={1}>
            <Label htmlFor={`ss-doc-${doc?.id ?? 'novo'}-${c.campo}`}>{c.rotulo}</Label>
            {assinado ? (
              <p className="whitespace-pre-wrap text-sm">{form.data.campos[c.campo] || '—'}</p>
            ) : (
              <Textarea id={`ss-doc-${doc?.id ?? 'novo'}-${c.campo}`} rows={3} value={form.data.campos[c.campo]}
                onChange={(e) => form.setData('campos', { ...form.data.campos, [c.campo]: e.target.value })} />
            )}
          </Stack>
        ))}
        {(form.errors as Record<string, string | undefined>).campos && <p className="text-xs text-destructive">{(form.errors as Record<string, string | undefined>).campos}</p>}
        {!assinado && (
          <Inline gap={2} justify="end">
            <Button type="submit" variant="outline" disabled={form.processing}>Salvar</Button>
            {doc?.documento && onAssinar && <Button type="button" onClick={onAssinar}><PenLine className="size-4" aria-hidden="true" /> Assinar com ICP-Brasil</Button>}
          </Inline>
        )}
      </form>
    </Stack>
  );
}

export default function Caso({ plano, perfil, pode_escrever, tipos, sigilosos, modelos, documentos, checklist, encaminhamentos, ficha, cadunico }: Props) {
  const [novoTipo, setNovoTipo] = useState<string | null>(null);
  const [assinando, setAssinando] = useState<DocumentoTela | null>(null);
  const modelo = (tipo: string) => modelos.find((m) => m.tipo === tipo);
  const assinados = documentos.filter((d) => d.assinado_em !== null).length;
  // Etapas do caso (perfil `ss` do protótipo saude/Dossie.dc.html), derivadas só do compartimento e dos
  // documentos que a tela já recebe; o pedido em Direitos ainda não é lido aqui.
  const tem = (tipo: string) => documentos.some((d) => d.tipo === tipo);
  const passos = [
    { titulo: 'Entrevista social', feito: sigilosos.length > 0 },
    { titulo: 'Estudo social', feito: tem('estudo_social') },
    { titulo: 'Parecer social', feito: tem('parecer_social') },
    { titulo: 'Assinatura ICP-Brasil', feito: documentos.length > 0 && assinados === documentos.length },
    { titulo: 'Pedido em Direitos', feito: false },
  ];
  const proxima = passos.findIndex((p) => !p.feito);
  const etapas = passos.map((p, i): EtapaDossie => ({ titulo: p.titulo, estado: p.feito ? 'feito' : i === proxima ? 'agora' : 'depois' }));

  return (
    <div data-screen-label="Caso do serviço social">
      <PageHeader
        title={plano.paciente}
        subtitle={`Serviço social · ${plano.titulo}${perfil ? ` · ${perfil.cress}` : ''}`}
        actions={
          <Inline gap={2} align="center">
            <DossieQuemVe texto="Caso social · sigiloso, assistentes sociais do caso" />
            <Button variant="outline" asChild><Link href="/servico-social"><ArrowLeft className="size-4" aria-hidden="true" /> Serviço social</Link></Button>
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_1fr]">
        <Stack gap={4} data-contract="detalhe">
          <KpiGrid cols={3}>
            <KpiCard label="Registros sigilosos" value={sigilosos.length} icon="lock" />
            <KpiCard label="Documentos" value={documentos.length} icon="file-text" />
            <KpiCard label="Assinados" value={assinados} icon="shield-check" />
          </KpiGrid>
          <DossieFaixa titulo="Como funciona:">
            o assistente social guarda aqui o que é sigiloso do caso e escreve o estudo e o parecer social; assinados, eles alimentam o laudo biopsicossocial e os pedidos em Direitos.
          </DossieFaixa>
          <DossieTrilha
            titulo="Caso social e direitos"
            meta={proxima === -1 ? 'todas as etapas feitas' : `etapa ${proxima + 1} de ${etapas.length} · próximo passo: ${etapas[proxima]?.titulo.toLowerCase() ?? ''}`}
            etapas={etapas}
          />
          <Stack gap={3} className={CARTAO} data-contract="ss-sigiloso" aria-labelledby="ss-sig-titulo" asChild>
            <section>
              <Inline gap={2} align="center" wrap>
                <h2 id="ss-sig-titulo" className={ROTULO}>Compartimento sigiloso</h2>
                <Badge variant="warning"><Lock className="size-3" aria-hidden="true" /> só assistentes sociais</Badge>
              </Inline>
              <p className="text-xs text-muted-foreground">Res. CFESS 556/2009. Nada aqui se apaga; toda abertura fica registrada. No desligamento, o gestor transfere sem ler.</p>
              {pode_escrever && <NovoSigiloso planoId={plano.id} tipos={tipos} />}
              {sigilosos.length === 0 ? (
                <EmptyState icon="lock" title="Nenhum registro sigiloso" description="Os registros técnicos sigilosos do caso aparecem aqui." />
              ) : (
                <Stack gap={0} divider asChild>
                  <ol>
                    {sigilosos.map((s) => (
                      <Stack key={s.id} gap={1} className="py-2" asChild>
                        <li>
                          <Inline gap={2} align="center" wrap className="text-xs text-muted-foreground">
                            <Badge variant="neutral">{tipos[s.tipo] ?? s.tipo}</Badge>
                            <span>{s.autor}</span>
                            <span className="font-mono tabular-nums">{fmtDataHoraBr(s.em)}</span>
                            <span>custódia: {s.custodiante}</span>
                          </Inline>
                          <p className="whitespace-pre-wrap text-sm">{s.texto}</p>
                        </li>
                      </Stack>
                    ))}
                  </ol>
                </Stack>
              )}
            </section>
          </Stack>
        </Stack>

        <Stack gap={4}>
          <Stack gap={3} className={CARTAO} data-contract="ss-documentos" aria-labelledby="ss-docs-titulo" asChild>
            <section>
              <Inline gap={2} align="center" justify="between" wrap>
                <h2 id="ss-docs-titulo" className={ROTULO}>Estudo social e parecer social</h2>
                {pode_escrever && (
                  <Select value={novoTipo ?? ''} onValueChange={(v) => setNovoTipo(v)}>
                    <SelectTrigger aria-label="Novo documento" className="w-48"><Plus className="size-4" aria-hidden="true" /><SelectValue placeholder="Novo documento" /></SelectTrigger>
                    <SelectContent>{modelos.map((m) => <SelectItem key={m.tipo} value={m.tipo}>{m.rotulo}</SelectItem>)}</SelectContent>
                  </Select>
                )}
              </Inline>
              {!pode_escrever && <p className="text-sm text-muted-foreground">Estudo e parecer são do assistente social do caso.</p>}
              {novoTipo && modelo(novoTipo) && (
                <Stack gap={2} className="rounded-md border border-border p-3">
                  <span className="text-sm font-medium">{modelo(novoTipo)?.rotulo} (novo)</span>
                  <FormDocumento key={novoTipo} planoId={plano.id} modelo={modelo(novoTipo) as Modelo} />
                </Stack>
              )}
              {documentos.map((d) => (
                <Stack key={d.id} gap={2} className="rounded-md border border-border p-3">
                  <Inline gap={2} align="center" wrap>
                    <span className="text-sm font-medium">{d.rotulo}</span>
                    {d.assinado_em ? (
                      <Badge variant="success"><ShieldCheck className="size-3" aria-hidden="true" /> assinado em {fmtDataHoraBr(d.assinado_em)}</Badge>
                    ) : (
                      <Badge variant="neutral">rascunho</Badge>
                    )}
                  </Inline>
                  {modelo(d.tipo) && <FormDocumento planoId={plano.id} modelo={modelo(d.tipo) as Modelo} doc={d} onAssinar={() => setAssinando(d)} />}
                </Stack>
              ))}
            </section>
          </Stack>
          {checklist && (
            <Stack gap={3} className={CARTAO} data-contract="ss-encaminhamentos" aria-labelledby="ss-enc-titulo" asChild>
              <section>
                <h2 id="ss-enc-titulo" className={ROTULO}>Direitos e encaminhamentos</h2>
                <Encaminhamentos planoId={plano.id} checklist={checklist} encaminhamentos={encaminhamentos} podeEscrever={pode_escrever} />
              </section>
            </Stack>
          )}
          {cadunico && (
            <Stack gap={3} className={CARTAO} data-contract="ss-ficha" aria-labelledby="ss-ficha-titulo" asChild>
              <section>
                <h2 id="ss-ficha-titulo" className={ROTULO}>Ficha socioeconômica (CadÚnico)</h2>
                <FichaSocioeconomica planoId={plano.id} ficha={ficha} opcoes={cadunico} podeEscrever={pode_escrever} />
              </section>
            </Stack>
          )}
          <DossieCartao
            id="ss-regras"
            titulo="O que este dossiê guarda"
            meta="regras"
            linhas={[
              { titulo: 'Compartimento sigiloso', sub: 'Só assistentes sociais; toda abertura fica registrada', selo: 'CFESS 556/2009', variante: 'neutral' },
              { titulo: 'Estudo e parecer', sub: 'No modelo CFESS; assinatura digital', selo: 'ICP-Brasil', variante: 'success' },
              { titulo: 'Responsável', sub: 'Muda só por transferência registrada, sem leitura do gestor', selo: 'transferência', variante: 'neutral' },
            ]}
          />
        </Stack>
      </Grid>
      {assinando?.documento && (
        <AssinarIcp titulo={`Assinar: ${assinando.rotulo}`} documento={assinando.documento} url={`/servico-social/documentos/${assinando.id}/assinatura`}
          nomeArquivo={`${assinando.tipo}-${assinando.id}.json`} onClose={() => setAssinando(null)} />
      )}
    </div>
  );
}

Caso.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
