// @memcofre
//   tela: /servico-social/laudos/{id}
//   module: ServicoSocial
//   stories: US-SS-003 (UC-SSL-01..06) · US-SS-010 (UC-SSL-07..11) · E1-04, E1-05
//   permissao: servicosocial.access + plano no alcance do LinhaCuidado · cada seção só pelo profissional daquele papel
//
// Laudo biopsicossocial conjunto em seções (PT-03 · Res. CFESS 557/2009 · ADR 0461). Uma seção por
// profissão, editável e assinada com ICP-Brasil só pelo seu profissional e travada para os demais; a
// conclusão conjunta abre com todas as seções assinadas e fecha com a assinatura de todas as
// profissões. Sai como subsídio técnico, nunca como certificação da deficiência.
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Lock, PenLine, ShieldCheck } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Textarea } from '@/Components/ui/textarea';
import AssinarIcp from './_components/AssinarIcp';
import EstadoDoLaudoConjunto from './_components/EstadoDoLaudoConjunto';
import RascunhoDaJana from './_components/RascunhoDaJana';
import { ACOES_AUDITORIA, SITUACOES_LAUDO, VARIANTE_LAUDO, type EventoLog, type JanaTela, type RascunhoTela, type SecaoLaudo } from './_components/tipos';

interface Conclusao {
  perguntas: { chave: string; texto: string; resposta: boolean | null }[];
  texto: string;
  aberta: boolean;
  travada: boolean;
  pode_editar: boolean;
  pode_assinar: boolean;
  minha_profissao: string | null;
  documento: string | null;
  assinaturas: { profissao: string; rotulo: string; nome: string; conselho: string; em: string | null }[];
  faltam: string[];
}

interface Props {
  laudo: { id: number; fhir_id: string; plano_id: number; plano: string; paciente: string; situacao: string; criado_em: string | null; concluido_em: string | null; aviso: string };
  secoes: SecaoLaudo[];
  conclusao: Conclusao;
  historico: EventoLog[];
  /** E1-04/E1-05: rascunho da Jana por seção e o estado do laudo. */
  jana: JanaTela;
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };

type Assinando = { titulo: string; documento: string; url: string; arquivo: string };

function SituacaoSecao({ s }: { s: SecaoLaudo }) {
  if (s.assinatura) return <Badge variant="success">assinada</Badge>;
  if (!s.tem_profissional) return <Badge variant="warning">sem profissional na equipe</Badge>;
  if (s.aguarda_revisao_ia) return <Badge variant="info">em revisão</Badge>;
  return <Badge variant={s.texto ? 'info' : 'neutral'}>{s.texto ? 'rascunho' : 'pendente'}</Badge>;
}

function Secao({ laudoId, s, onAssinar, rascunho, janaAutorizada }: { laudoId: number; s: SecaoLaudo; onAssinar: (a: Assinando) => void; rascunho: RascunhoTela | null; janaAutorizada: boolean }) {
  const aguardaRevisao = rascunho?.situacao === 'em_revisao';
  const form = useForm({ texto: s.texto });
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.put(`/servico-social/laudos/${laudoId}/secoes/${s.id}`, OPCOES);
  };

  return (
    <Stack gap={3} className={CARTAO} data-contract={`ss-secao-${s.profissao}`} aria-labelledby={`ss-secao-${s.id}`} asChild>
      <section>
        <Inline gap={2} align="center" justify="between" wrap>
          <Inline gap={2} align="center" wrap>
            <h2 id={`ss-secao-${s.id}`} className={ROTULO}>{s.rotulo} · {s.conselho}</h2>
            <SituacaoSecao s={s} />
            <Badge variant="neutral">{s.fonte === 'modulo' ? 'dados do módulo' : 'texto livre'}</Badge>
            {s.obrigatoria && <Badge variant="neutral">obrigatória</Badge>}
          </Inline>
          {!s.pode_editar && !s.assinatura && <Inline gap={1} align="center" className="text-xs text-muted-foreground"><Lock className="size-3" aria-hidden="true" /> só o profissional desta seção escreve</Inline>}
        </Inline>
        {s.dados_modulo && (
          <Stack gap={1} className="rounded-md border border-border bg-muted p-3 text-sm">
            <span className="font-medium">{s.dados_modulo.titulo}</span>
            {s.dados_modulo.itens.map((i) => (
              <span key={i.rotulo} className="text-xs text-muted-foreground">{i.rotulo}: <span className="font-mono tabular-nums">{i.valor}</span></span>
            ))}
          </Stack>
        )}
        {s.pode_editar && <RascunhoDaJana laudoId={laudoId} secaoId={s.id} rascunho={rascunho} autorizado={janaAutorizada} />}
        {s.pode_editar ? (
          <Stack gap={2} asChild>
            <form onSubmit={salvar}>
              <Label htmlFor={`ss-texto-${s.id}`} className="sr-only">Texto da seção {s.rotulo}</Label>
              <Textarea id={`ss-texto-${s.id}`} rows={6} value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} />
              {form.errors.texto && <p className="text-xs text-destructive">{form.errors.texto}</p>}
              <Inline gap={2} justify="end">
                <Button type="submit" variant="outline" disabled={form.processing}>Salvar seção</Button>
                {s.documento && !aguardaRevisao && (
                  <Button type="button" onClick={() => onAssinar({ titulo: `Assinar: ${s.rotulo}`, documento: s.documento as string, url: `/servico-social/laudos/${laudoId}/secoes/${s.id}/assinatura`, arquivo: `laudo-${laudoId}-${s.profissao}.json` })}>
                    <PenLine className="size-4" aria-hidden="true" /> Assinar com ICP-Brasil
                  </Button>
                )}
              </Inline>
            </form>
          </Stack>
        ) : (
          s.aguarda_revisao_ia ? (
            <p className="text-sm text-muted-foreground">Texto da Jana em revisão pelo profissional da seção.</p>
          ) : (
            <p className="whitespace-pre-wrap text-sm">{s.texto || <span className="text-muted-foreground">Ainda não escrita.</span>}</p>
          )
        )}
        {s.assinatura && (
          <Inline gap={2} align="center" wrap className="text-xs text-muted-foreground">
            <ShieldCheck className="size-4 text-success" aria-hidden="true" />
            {s.assinatura.nome} · {s.assinatura.conselho} · {fmtDataHoraBr(s.assinatura.em)}
            <span>{s.assinatura.cadeia_verificada ? 'cadeia ICP-Brasil conferida' : 'cadeia ICP-Brasil a conferir'}</span>
            <span className="font-mono tabular-nums">SHA-256 {s.assinatura.hash.slice(0, 16)}…</span>
          </Inline>
        )}
      </section>
    </Stack>
  );
}

function ConclusaoConjunta({ laudoId, c, onAssinar }: { laudoId: number; c: Conclusao; onAssinar: (a: Assinando) => void }) {
  const inicial = Object.fromEntries(c.perguntas.map((p) => [p.chave, p.resposta === null ? '' : p.resposta ? '1' : '0'])) as Record<string, string>;
  const form = useForm({ respostas: inicial, texto: c.texto });
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      texto: d.texto,
      respostas: Object.fromEntries(Object.entries(d.respostas).filter(([, v]) => v !== '').map(([k, v]) => [k, v === '1'])),
    }));
    form.put(`/servico-social/laudos/${laudoId}/conclusao`, OPCOES);
  };
  const erro = (form.errors as Record<string, string | undefined>).conclusao;

  return (
    <Stack gap={3} className={CARTAO} data-contract="ss-conclusao" aria-labelledby="ss-conclusao-titulo" asChild>
      <section>
        <Inline gap={2} align="center" wrap>
          <h2 id="ss-conclusao-titulo" className={ROTULO}>Conclusão conjunta da equipe</h2>
          {c.travada && <Badge variant="info">em assinatura</Badge>}
        </Inline>
        {!c.aberta ? (
          <p className="text-sm text-muted-foreground">A conclusão abre quando todas as seções estiverem assinadas.</p>
        ) : (
          <Stack gap={3} asChild>
            <form onSubmit={salvar}>
              {c.perguntas.map((p) => (
                <Stack key={p.chave} gap={1}>
                  <span className="text-sm">{p.texto}</span>
                  {c.pode_editar ? (
                    <RadioGroup aria-label={p.texto} value={form.data.respostas[p.chave] ?? ''}
                      onValueChange={(v) => form.setData('respostas', { ...form.data.respostas, [p.chave]: v })}>
                      <Inline gap={1} align="center" className="text-sm" asChild><label htmlFor={`ss-${p.chave}-s`}><RadioGroupItem id={`ss-${p.chave}-s`} value="1" /> Sim</label></Inline>
                      <Inline gap={1} align="center" className="text-sm" asChild><label htmlFor={`ss-${p.chave}-n`}><RadioGroupItem id={`ss-${p.chave}-n`} value="0" /> Não</label></Inline>
                    </RadioGroup>
                  ) : (
                    <span className="text-sm font-medium">{p.resposta === null ? '—' : p.resposta ? 'Sim' : 'Não'}</span>
                  )}
                </Stack>
              ))}
              {c.pode_editar ? (
                <>
                  <Label htmlFor="ss-conclusao-texto">Conclusão</Label>
                  <Textarea id="ss-conclusao-texto" rows={5} value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} />
                </>
              ) : (
                <p className="whitespace-pre-wrap text-sm">{c.texto || '—'}</p>
              )}
              {erro && <p className="text-xs text-destructive">{erro}</p>}
              <Inline gap={2} justify="end">
                {c.pode_editar && <Button type="submit" variant="outline" disabled={form.processing}>Salvar conclusão</Button>}
                {c.pode_assinar && c.documento && (
                  <Button type="button" onClick={() => onAssinar({ titulo: 'Assinar a conclusão conjunta', documento: c.documento as string, url: `/servico-social/laudos/${laudoId}/conclusao/assinatura`, arquivo: `laudo-${laudoId}-conclusao.json` })}>
                    <PenLine className="size-4" aria-hidden="true" /> Assinar conclusão
                  </Button>
                )}
              </Inline>
            </form>
          </Stack>
        )}
        {c.assinaturas.length > 0 && (
          <Stack gap={1} asChild>
            <ul>
              {c.assinaturas.map((a) => (
                <Inline key={a.profissao} gap={2} align="center" className="text-xs text-muted-foreground" asChild>
                  <li><ShieldCheck className="size-4 text-success" aria-hidden="true" /> {a.rotulo}: {a.nome} · {a.conselho} · {fmtDataHoraBr(a.em)}</li>
                </Inline>
              ))}
            </ul>
          </Stack>
        )}
        {c.aberta && c.faltam.length > 0 && <p className="text-xs text-muted-foreground">Faltam assinar: {c.faltam.join(', ')}.</p>}
      </section>
    </Stack>
  );
}

export default function Laudo({ laudo, secoes, conclusao, historico, jana }: Props) {
  const [assinando, setAssinando] = useState<Assinando | null>(null);
  const assinadas = secoes.filter((s) => s.assinatura !== null).length;

  return (
    <div data-screen-label="Laudo biopsicossocial conjunto">
      <PageHeader
        title={laudo.paciente}
        subtitle={`Laudo biopsicossocial conjunto · ${laudo.plano}`}
        actions={
          <Inline gap={2} align="center">
            <Button variant="outline" asChild><Link href="/servico-social"><ArrowLeft className="size-4" aria-hidden="true" /> Laudos</Link></Button>
            <Badge variant={VARIANTE_LAUDO[laudo.situacao] ?? 'neutral'}>{SITUACOES_LAUDO[laudo.situacao] ?? laudo.situacao}</Badge>
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_320px]">
        <Stack gap={4} data-contract="detalhe">
          <KpiGrid cols={3}>
            <KpiCard label="Seções assinadas" value={`${assinadas}/${secoes.length}`} icon="pen-line" />
            <KpiCard label="Assinaturas da conclusão" value={`${conclusao.assinaturas.length}/${secoes.length}`} icon="shield-check" />
            <KpiCard label="Concluído em" value={laudo.concluido_em ? fmtDataHoraBr(laudo.concluido_em) : '—'} icon="calendar-check" />
          </KpiGrid>
          <p className="rounded-lg border border-border bg-muted p-3 text-sm text-muted-foreground">{laudo.aviso}</p>
          {jana && <EstadoDoLaudoConjunto estado={jana.estado} />}
          {secoes.map((s) => <Secao key={s.id} laudoId={laudo.id} s={s} onAssinar={setAssinando} rascunho={jana?.rascunhos[s.id] ?? null} janaAutorizada={!!jana?.autorizado} />)}
          <ConclusaoConjunta laudoId={laudo.id} c={conclusao} onAssinar={setAssinando} />
        </Stack>

        <Stack gap={3} className={CARTAO} data-contract="acoes-fsm" aria-labelledby="ss-historico-titulo" asChild>
          <aside>
            <h2 id="ss-historico-titulo" className={ROTULO}>Histórico do laudo</h2>
            <p className="text-xs text-muted-foreground">Todo acesso e toda assinatura ficam registrados.</p>
            <Stack gap={2} asChild>
              <ol>
                {historico.map((h) => (
                  <Stack key={h.id} gap={0} className="text-sm" asChild>
                    <li>
                      <span>{h.quem} {ACOES_AUDITORIA[h.acao] ?? h.acao}</span>
                      <span className="font-mono text-xs tabular-nums text-muted-foreground">{fmtDataHoraBr(h.quando)}</span>
                    </li>
                  </Stack>
                ))}
              </ol>
            </Stack>
          </aside>
        </Stack>
      </Grid>
      {assinando && <AssinarIcp titulo={assinando.titulo} documento={assinando.documento} url={assinando.url} nomeArquivo={assinando.arquivo} onClose={() => setAssinando(null)} />}
    </div>
  );
}

Laudo.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
