// @memcofre
//   tela: /educacao-fisica/planos/{id}
//   module: EducacaoFisica
//   stories: US-EF-001, US-EF-002, US-EF-003, US-EF-004, US-EF-005 (UC-EFA-01..08)
//   permissao: educacaofisica.access + profissional ativo na equipe do plano · gravar exige CREF (ou CREFITO no pilates)
//
// Acompanhamento do educador físico (PT-03 · ADR 0461 · Res. CONFEF 542/2024): passagem da fisio com o
// encaminhamento anexado, plano individual assinado com o termo de consentimento e ajuste de dose por
// regra explícita (dor de 24 h e Borg; sem IA). A sugestão é do servidor; quem decide é o profissional.
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253), cartões do canvas premium do Fisio.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, FileText, Plus, ShieldCheck } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import Chart from '@/Components/shared/Chart';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { DossieCartao, DossieFaixa, DossieQuemVe, DossieTrilha, type EtapaDossie } from '@/Components/shared/Dossie';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import {
  CANAIS_TERMO,
  REGRAS,
  VARIANTE_REGRA,
  dataBR,
  quandoBR,
  rotuloModalidade,
  type AjusteDose,
  type Dose,
  type Modalidade,
  type PassagemFisio,
  type PerfilConselho,
  type PlanoCuidado,
  type PlanoIndividual,
  type Sugestao,
} from './_components/tipos';
import { BateriaTestes, type BateriaAplicada, type Reavaliacao } from './_components/Bateria';
import { TurmasPaciente, type MatriculaPaciente, type TurmaGrade } from './_components/Turmas';

interface Props {
  plano: PlanoCuidado;
  perfil: PerfilConselho;
  modalidades: Modalidade[];
  termo: { versao: string; texto: string };
  distancia_dias: number;
  resumo_fisio: { texto: string; assinado_em: string | null } | null;
  dor_app: { data: string; dor: number } | null;
  passagens: PassagemFisio[];
  planos: PlanoIndividual[];
  dose: Dose | null;
  ajustes: AjusteDose[];
  sugestao: Sugestao | null;
  baterias: BateriaAplicada[];
  reavaliacao: Reavaliacao;
  turmas: TurmaGrade[];
  matriculas: MatriculaPaciente[];
}

// Cartão do canvas premium do Fisio (EvolucaoPaciente): rótulo 12px/600 caixa-alta, borda e raio do DS.
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };
const ESCALA_0_10 = Array.from({ length: 11 }, (_, i) => String(i));

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      <Erro msg={erro} />
    </Stack>
  );
}

function Escala({ id, valor, onChange }: { id: string; valor: string; onChange: (v: string) => void }) {
  return (
    <Select value={valor} onValueChange={onChange}>
      <SelectTrigger id={id}><SelectValue placeholder="0 a 10" /></SelectTrigger>
      <SelectContent>
        {ESCALA_0_10.map((n) => <SelectItem key={n} value={n}>{n}</SelectItem>)}
      </SelectContent>
    </Select>
  );
}

function Gaveta({ titulo, descricao, onClose, children }: { titulo: string; descricao: string; onClose: () => void; children: ReactNode }) {
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>{descricao}</SheetDescription>
        </SheetHeader>
        {children}
      </SheetContent>
    </Sheet>
  );
}

function NovaPassagem({ plano, resumo, onClose }: { plano: PlanoCuidado; resumo: Props['resumo_fisio']; onClose: () => void }) {
  const form = useForm<{ resumo_alta: string; restricoes_texto: string; encaminhamento: File | null }>({
    resumo_alta: resumo?.texto ?? '',
    restricoes_texto: '',
    encaminhamento: null,
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      resumo_alta: d.resumo_alta,
      restricoes: d.restricoes_texto.split('\n').map((r) => r.trim()).filter((r) => r !== ''),
      encaminhamento: d.encaminhamento,
    }));
    form.post(`/educacao-fisica/planos/${plano.id}/passagens`, { ...OPCOES, forceFormData: true, onSuccess: onClose });
  };
  const erroRestricoes = Object.entries(form.errors).find(([k]) => k.startsWith('restricoes'))?.[1];

  return (
    <Gaveta
      titulo="Passagem da fisio"
      descricao={resumo ? `Resumo trazido da última avaliação assinada da fisio${resumo.assinado_em ? ` (${quandoBR(resumo.assinado_em)})` : ''}. Revise antes de gravar.` : 'Sem avaliação assinada da fisio no sistema: escreva o resumo de alta.'}
      onClose={onClose}
    >
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="ef-resumo" rotulo="Resumo de alta" erro={form.errors.resumo_alta}>
            <Textarea id="ef-resumo" rows={8} value={form.data.resumo_alta} onChange={(e) => form.setData('resumo_alta', e.target.value)} />
          </Campo>
          <Campo id="ef-restricoes" rotulo="Restrições (uma por linha)" erro={erroRestricoes}>
            <Textarea id="ef-restricoes" rows={4} placeholder="Sem impacto" value={form.data.restricoes_texto} onChange={(e) => form.setData('restricoes_texto', e.target.value)} />
          </Campo>
          <Campo id="ef-enc" rotulo="Encaminhamento (PDF ou foto)" erro={form.errors.encaminhamento}>
            <Input id="ef-enc" type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => form.setData('encaminhamento', e.target.files?.[0] ?? null)} />
          </Campo>
          <p className="text-xs text-muted-foreground">Sem o encaminhamento guardado não há prescrição.</p>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.encaminhamento === null}>Registrar passagem</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function NovoPlano({ props, base, onClose }: { props: Props; base: PlanoIndividual | null; onClose: () => void }) {
  const { plano, perfil, modalidades, termo, distancia_dias } = props;
  const form = useForm({
    modalidade: base && perfil.modalidades.includes(base.modalidade) ? base.modalidade : (perfil.modalidades[0] ?? ''),
    objetivo: base?.objetivo ?? '',
    frequencia_semanal: String(base?.frequencia_semanal ?? 3),
    volume_min: String(props.dose?.volume_min ?? base?.volume_min ?? 20),
    nivel: String(props.dose?.nivel ?? base?.nivel ?? 1),
    borg_alvo_min: String(base?.borg_alvo_min ?? 3),
    borg_alvo_max: String(base?.borg_alvo_max ?? 5),
    dor_base: String(base?.dor_base ?? ''),
    a_distancia: base?.a_distancia ?? false,
    termo_canal: 'presencial',
    termo_aceito: false,
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/educacao-fisica/planos/${plano.id}/prescricoes`, { ...OPCOES, onSuccess: onClose });
  };
  const numero = (k: 'frequencia_semanal' | 'volume_min' | 'nivel') => (e: ChangeEvent<HTMLInputElement>) => form.setData(k, e.target.value.replace(/\D/g, ''));

  return (
    <Gaveta
      titulo={base ? 'Assinar plano novo' : 'Plano individual'}
      descricao={`Assinado com ${perfil.conselho} ${perfil.registro}/${perfil.uf}. ${base ? 'O plano atual continua no histórico.' : 'Plano assinado não se altera: mudar é assinar um novo.'}`}
      onClose={onClose}
    >
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="ef-mod" rotulo="Modalidade" erro={form.errors.modalidade}>
            <Select value={form.data.modalidade} onValueChange={(v) => form.setData('modalidade', v)}>
              <SelectTrigger id="ef-mod"><SelectValue placeholder="Escolha a modalidade" /></SelectTrigger>
              <SelectContent>
                {perfil.modalidades.map((m) => <SelectItem key={m} value={m}>{rotuloModalidade(modalidades, m)}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="ef-obj" rotulo="Objetivo" erro={form.errors.objetivo}>
            <Textarea id="ef-obj" rows={3} value={form.data.objetivo} onChange={(e) => form.setData('objetivo', e.target.value)} />
          </Campo>
          <Grid gap={3} className="grid-cols-3">
            <Campo id="ef-freq" rotulo="Vezes por semana" erro={form.errors.frequencia_semanal}>
              <Input id="ef-freq" inputMode="numeric" value={form.data.frequencia_semanal} onChange={numero('frequencia_semanal')} />
            </Campo>
            <Campo id="ef-vol" rotulo="Minutos por sessão" erro={form.errors.volume_min}>
              <Input id="ef-vol" inputMode="numeric" value={form.data.volume_min} onChange={numero('volume_min')} />
            </Campo>
            <Campo id="ef-niv" rotulo="Nível" erro={form.errors.nivel}>
              <Input id="ef-niv" inputMode="numeric" value={form.data.nivel} onChange={numero('nivel')} />
            </Campo>
          </Grid>
          <Grid gap={3} className="grid-cols-3">
            <Campo id="ef-bmin" rotulo="Borg alvo de" erro={form.errors.borg_alvo_min}>
              <Escala id="ef-bmin" valor={form.data.borg_alvo_min} onChange={(v) => form.setData('borg_alvo_min', v)} />
            </Campo>
            <Campo id="ef-bmax" rotulo="Borg alvo até" erro={form.errors.borg_alvo_max}>
              <Escala id="ef-bmax" valor={form.data.borg_alvo_max} onChange={(v) => form.setData('borg_alvo_max', v)} />
            </Campo>
            <Campo id="ef-dor" rotulo="Dor de base" erro={form.errors.dor_base}>
              <Escala id="ef-dor" valor={form.data.dor_base} onChange={(v) => form.setData('dor_base', v)} />
            </Campo>
          </Grid>
          <Inline gap={2} align="center">
            <Switch id="ef-dist" checked={form.data.a_distancia} onCheckedChange={(v) => form.setData('a_distancia', v)} />
            <Label htmlFor="ef-dist">Prescrição a distância (vale {distancia_dias} dias)</Label>
          </Inline>
          <Stack gap={2} className="rounded-md border border-border bg-muted p-3">
            <p className={ROTULO}>Termo de consentimento · {termo.versao}</p>
            <p className="text-sm">{termo.texto}</p>
            <Campo id="ef-canal" rotulo="Aceito" erro={form.errors.termo_canal}>
              <Select value={form.data.termo_canal} onValueChange={(v) => form.setData('termo_canal', v)}>
                <SelectTrigger id="ef-canal"><SelectValue /></SelectTrigger>
                <SelectContent>
                  {Object.entries(CANAIS_TERMO).map(([k, r]) => <SelectItem key={k} value={k}>{r}</SelectItem>)}
                </SelectContent>
              </Select>
            </Campo>
            <Inline gap={2} align="center">
              <Checkbox id="ef-termo" checked={form.data.termo_aceito} onCheckedChange={(v) => form.setData('termo_aceito', v === true)} />
              <Label htmlFor="ef-termo">O paciente leu e aceitou o termo</Label>
            </Inline>
            <Erro msg={form.errors.termo_aceito} />
          </Stack>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || !form.data.termo_aceito || form.data.modalidade === '' || form.data.dor_base === ''}>
              <ShieldCheck className="size-4" aria-hidden="true" /> Assinar plano
            </Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function AjustarDose({ props }: { props: Props }) {
  const { plano, sugestao, dor_app } = props;
  const form = useForm({ dor_24h: dor_app ? String(dor_app.dor) : '', borg: '', decisao: 'aprovada', nota: '' });
  const prever = () => {
    router.get(`/educacao-fisica/planos/${plano.id}`, { dor_24h: form.data.dor_24h, borg: form.data.borg }, { ...OPCOES, only: ['sugestao'], replace: true });
  };
  const decidir = (decisao: 'aprovada' | 'recusada') => {
    form.transform((d) => ({ ...d, decisao }));
    form.post(`/educacao-fisica/planos/${plano.id}/ajustes`, { ...OPCOES, onSuccess: () => form.reset('borg', 'nota') });
  };
  const pronto = form.data.dor_24h !== '' && form.data.borg !== '';

  return (
    <Stack gap={3}>
      <Grid gap={3} className="grid-cols-2">
        <Campo id="ef-d24" rotulo="Dor 24 h depois do treino" erro={form.errors.dor_24h}>
          <Escala id="ef-d24" valor={form.data.dor_24h} onChange={(v) => form.setData('dor_24h', v)} />
        </Campo>
        <Campo id="ef-borg" rotulo="Borg do treino (0 a 10)" erro={form.errors.borg}>
          <Escala id="ef-borg" valor={form.data.borg} onChange={(v) => form.setData('borg', v)} />
        </Campo>
      </Grid>
      {dor_app && <p className="text-xs text-muted-foreground">Dor {dor_app.dor} informada no app em {dataBR(dor_app.data)}. Confirme com o paciente.</p>}
      <Inline justify="end">
        <Button variant="outline" onClick={prever} disabled={!pronto}>Ver sugestão</Button>
      </Inline>
      {sugestao && (
        <Stack gap={2} className="rounded-md border border-border bg-muted p-3" data-contract="ef-sugestao">
          <Inline gap={2} align="center">
            <Badge variant={VARIANTE_REGRA[sugestao.regra] ?? 'neutral'}>{REGRAS[sugestao.regra] ?? sugestao.regra}</Badge>
            <span className="font-mono text-sm tabular-nums">{sugestao.volume_de} → {sugestao.volume_para} min · nível {sugestao.nivel_de} → {sugestao.nivel_para}</span>
          </Inline>
          <p className="text-sm">{sugestao.texto}</p>
          <Campo id="ef-nota" rotulo="Nota (opcional)" erro={form.errors.nota}>
            <Input id="ef-nota" value={form.data.nota} onChange={(e) => form.setData('nota', e.target.value)} />
          </Campo>
          <Inline gap={2} justify="end">
            <Button variant="outline" onClick={() => decidir('recusada')} disabled={form.processing || !pronto}>Recusar</Button>
            <Button onClick={() => decidir('aprovada')} disabled={form.processing || !pronto}>Aprovar ajuste</Button>
          </Inline>
          <p className="text-xs text-muted-foreground">Sugestão da regra {sugestao.versao}, sem IA. A decisão fica registrada com o seu conselho.</p>
        </Stack>
      )}
    </Stack>
  );
}

function Cabecalho({ titulo, id, children }: { titulo: string; id: string; children?: ReactNode }) {
  return (
    <Inline gap={2} align="center" justify="between">
      <h2 id={id} className={ROTULO}>{titulo}</h2>
      {children}
    </Inline>
  );
}

export default function Acompanhamento(props: Props) {
  const { plano, perfil, modalidades, passagens, planos, dose, ajustes } = props;
  const [aberto, setAberto] = useState<'passagem' | 'plano' | null>(null);
  const passagem = passagens[0] ?? null;
  const vigente = planos[0] ?? null;
  const aprovados = [...ajustes].filter((a) => a.decisao === 'aprovada').reverse();
  // Etapas do plano individual (perfil `ef` do protótipo saude/Dossie.dc.html), derivadas só da passagem, do
  // plano assinado e dos ajustes aprovados; a reavaliação com a fisio ainda não tem registro próprio.
  const passos = [
    { titulo: 'Passagem da fisio', feito: passagem !== null },
    { titulo: 'Plano individual', feito: vigente !== null },
    { titulo: 'Progressão de carga', feito: aprovados.length > 0 },
    { titulo: 'Treino a distância', feito: Boolean(vigente?.a_distancia) },
    { titulo: 'Reavaliação com a fisio', feito: false },
  ];
  const proxima = passos.findIndex((p) => !p.feito);
  const etapas = passos.map((p, i): EtapaDossie => ({ titulo: p.titulo, estado: p.feito ? 'feito' : i === proxima ? 'agora' : 'depois' }));
  const serie = vigente ? [{ label: dataBR(vigente.assinado_em.slice(0, 10)), value: vigente.volume_min }, ...aprovados.map((a) => ({ label: dataBR(a.em.slice(0, 10)), value: a.volume_para }))] : [];

  return (
    <div data-screen-label="Acompanhamento de educação física">
      <PageHeader
        title={plano.paciente}
        subtitle={`Educação física · ${plano.linha} · plano de cuidado desde ${dataBR(plano.inicio)}`}
        actions={
          <Inline gap={2} align="center">
            <DossieQuemVe texto="Plano de treino · educação física e fisio" />
            <Button variant="outline" asChild><Link href="/educacao-fisica"><ArrowLeft className="size-4" aria-hidden="true" /> Pacientes</Link></Button>
            {perfil.pode_prescrever && (
              <>
                <Button variant="outline" onClick={() => setAberto('passagem')}><Plus className="size-4" aria-hidden="true" /> Passagem</Button>
                <Button onClick={() => setAberto('plano')} disabled={passagem === null}><Plus className="size-4" aria-hidden="true" /> {vigente ? 'Plano novo' : 'Plano individual'}</Button>
              </>
            )}
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_320px]">
        <Stack gap={4} data-contract="detalhe">
          <KpiGrid cols={4}>
            <KpiCard label="Minutos por sessão" value={dose ? dose.volume_min : '—'} icon="timer" description={vigente ? `${vigente.frequencia_semanal}× por semana` : 'sem plano'} />
            <KpiCard label="Nível" value={dose ? dose.nivel : '—'} icon="trending-up" />
            <KpiCard label="Borg alvo" value={vigente ? `${vigente.borg_alvo_min} a ${vigente.borg_alvo_max}` : '—'} icon="gauge" description={vigente ? `dor de base ${vigente.dor_base}` : undefined} />
            <KpiCard label="Validade" value={vigente?.valido_ate ? dataBR(vigente.valido_ate) : vigente ? 'Presencial' : '—'} icon="calendar" description={vigente?.vencido ? 'vencido: assine um plano novo' : undefined} />
          </KpiGrid>

          <DossieFaixa titulo="De onde vem o plano:">
            da passagem da fisio, com as restrições dela. Aqui ficam a dose, cada ajuste com o motivo e quando o plano pode seguir a distância.
          </DossieFaixa>

          <DossieTrilha
            titulo="Plano individual"
            meta={proxima === -1 ? 'todas as etapas feitas' : `etapa ${proxima + 1} de ${etapas.length} · próximo passo: ${etapas[proxima]?.titulo.toLowerCase() ?? ''}`}
            etapas={etapas}
          />

          <Stack gap={3} className={CARTAO} data-contract="ef-passagem" aria-labelledby="ef-pass-titulo" asChild>
            <section>
              <Cabecalho titulo="Passagem da fisio" id="ef-pass-titulo" />
              {passagem === null ? (
                <EmptyState icon="file-text" title="Passagem ainda não registrada" description="Sem o encaminhamento guardado não há prescrição. Registre o resumo de alta, as restrições e anexe o encaminhamento." />
              ) : (
                <Stack gap={2}>
                  <p className="whitespace-pre-wrap text-sm">{passagem.resumo_alta}</p>
                  {passagem.restricoes.length > 0 && (
                    <Inline gap={2} wrap>
                      {passagem.restricoes.map((r) => <Badge key={r} variant="warning">{r}</Badge>)}
                    </Inline>
                  )}
                  <Inline gap={2} align="center" wrap>
                    <Button size="sm" variant="ghost" asChild>
                      <a href={`/educacao-fisica/planos/${plano.id}/passagens/${passagem.id}/encaminhamento`} target="_blank" rel="noreferrer">
                        <FileText className="size-4" aria-hidden="true" /> {passagem.encaminhamento_nome}
                      </a>
                    </Button>
                    <span className="text-xs text-muted-foreground">Recebida por {passagem.recebido_por} · {quandoBR(passagem.em)}</span>
                  </Inline>
                </Stack>
              )}
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="ef-plano" aria-labelledby="ef-plano-titulo" asChild>
            <section>
              <Cabecalho titulo="Plano individual" id="ef-plano-titulo" />
              {vigente === null ? (
                <EmptyState icon="clipboard-list" title="Nenhum plano assinado" description="Depois da passagem, assine o plano com modalidade, frequência, dose de início e o termo de consentimento." />
              ) : (
                <Stack gap={0} divider asChild>
                  <ol>
                    {planos.map((p, i) => (
                      <Stack key={p.id} gap={1} className="py-3" asChild>
                        <li>
                          <Inline gap={2} align="center" wrap>
                            <Badge variant={i === 0 ? (p.vencido ? 'danger' : 'success') : 'neutral'}>{i === 0 ? (p.vencido ? 'Vencido' : 'Em vigor') : 'Substituído'}</Badge>
                            <span className="font-medium">{rotuloModalidade(modalidades, p.modalidade)}</span>
                            <span className="font-mono text-sm tabular-nums">{p.frequencia_semanal}× · {p.volume_min} min · nível {p.nivel}</span>
                            {p.a_distancia && <Badge variant="info">A distância até {dataBR(p.valido_ate)}</Badge>}
                          </Inline>
                          <p className="text-sm">{p.objetivo}</p>
                          <span className="text-xs text-muted-foreground">
                            Assinado por {p.assinado_por} · <span className="font-mono tabular-nums">{p.conselho}</span> · {quandoBR(p.assinado_em)} · termo {CANAIS_TERMO[p.termo_canal] ?? p.termo_canal}
                            {!p.assinatura_confere && ' · assinatura não confere'}
                          </span>
                        </li>
                      </Stack>
                    ))}
                  </ol>
                </Stack>
              )}
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="ef-bateria" aria-labelledby="ef-bateria-titulo" asChild>
            <section>
              <Cabecalho titulo="Bateria de testes e reavaliação" id="ef-bateria-titulo" />
              <BateriaTestes planoId={plano.id} baterias={props.baterias} reavaliacao={props.reavaliacao} podeAplicar={perfil.pode_prescrever} />
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="ef-turmas" aria-labelledby="ef-turmas-titulo" asChild>
            <section>
              <Cabecalho titulo="Turma e check-in por QR Code" id="ef-turmas-titulo" />
              <TurmasPaciente planoId={plano.id} turmas={props.turmas} matriculas={props.matriculas} modalidades={modalidades} podeGravar={perfil.pode_prescrever} />
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="ef-dose" aria-labelledby="ef-dose-titulo" asChild>
            <section>
              <Cabecalho titulo="Ajuste de dose" id="ef-dose-titulo" />
              {vigente === null ? (
                <p className="text-sm text-muted-foreground">O ajuste começa depois do plano assinado.</p>
              ) : (
                <>
                  {serie.length > 1 && (
                    <figure aria-label="Minutos por sessão a cada ajuste aprovado">
                      <Chart type="line" height={140} data={serie} formatValue={(v) => `${v} min`} />
                      <figcaption className="text-xs text-muted-foreground">Minutos por sessão: plano assinado e cada ajuste aprovado</figcaption>
                    </figure>
                  )}
                  {perfil.pode_prescrever && <AjustarDose props={props} />}
                  {ajustes.length > 0 && (
                    <div className="overflow-x-auto">
                      <table className="w-full text-sm">
                        <caption className="sr-only">Ajustes de dose decididos</caption>
                        <thead>
                          <tr className="text-left text-xs text-muted-foreground">
                            <th scope="col" className="py-1 font-medium">Quando</th>
                            <th scope="col" className="py-1 text-right font-medium">Dor 24 h</th>
                            <th scope="col" className="py-1 text-right font-medium">Borg</th>
                            <th scope="col" className="py-1 font-medium">Sugestão</th>
                            <th scope="col" className="py-1 font-medium">Decisão</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                          {ajustes.map((a) => (
                            <tr key={a.id}>
                              <td className="py-1.5 text-xs">{quandoBR(a.em)} · {a.autor}</td>
                              <td className="py-1.5 text-right font-mono tabular-nums">{a.dor_24h} <span className="text-muted-foreground">/ {a.dor_base}</span></td>
                              <td className="py-1.5 text-right font-mono tabular-nums">{a.borg}</td>
                              <td className="py-1.5">
                                <Inline gap={2} align="center">
                                  <Badge variant={VARIANTE_REGRA[a.regra] ?? 'neutral'}>{REGRAS[a.regra] ?? a.regra}</Badge>
                                  <span className="font-mono text-xs tabular-nums">{a.volume_de} → {a.volume_para} min</span>
                                </Inline>
                              </td>
                              <td className="py-1.5">
                                <Badge variant={a.decisao === 'aprovada' ? 'success' : 'neutral'}>{a.decisao === 'aprovada' ? 'Aprovada' : 'Recusada'}</Badge>
                                {a.nota && <span className="ml-2 text-xs text-muted-foreground">{a.nota}</span>}
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                </>
              )}
            </section>
          </Stack>
        </Stack>

        <Stack gap={4}>
          <Stack gap={2} className={CARTAO} data-contract="ef-perfil" aria-labelledby="ef-perfil-titulo" asChild>
            <section>
              <h2 id="ef-perfil-titulo" className={ROTULO}>Seu perfil no conselho</h2>
              {perfil.pode_prescrever ? (
                <>
                  <p className="font-mono text-sm tabular-nums">{perfil.conselho} {perfil.registro}/{perfil.uf}</p>
                  {perfil.conselho === 'CREFITO' && <p className="text-xs text-muted-foreground">Pelo CREFITO você prescreve o pilates.</p>}
                </>
              ) : (
                <p className="text-sm text-muted-foreground">
                  Seu número no conselho e a UF não estão na equipe deste plano. Você lê o acompanhamento, mas só grava depois que o coordenador
                  do caso completar seu registro na Linha de cuidado.
                </p>
              )}
            </section>
          </Stack>
          <Stack gap={2} className={CARTAO} aria-labelledby="ef-regra-titulo" asChild>
            <section>
              <h2 id="ef-regra-titulo" className={ROTULO}>Como a dose é ajustada</h2>
              <p className="text-sm text-muted-foreground">
                Dor das 24 h até 2 pontos acima da base e Borg no alvo: +10% de volume. Dor acima disso: volta um nível. O sistema sugere; você decide.
              </p>
            </section>
          </Stack>
          <DossieCartao
            id="ef-regras"
            titulo="O que este dossiê guarda"
            meta="regras"
            linhas={[
              { titulo: 'Plano individual', sub: 'Modalidade, minutos, restrições e o termo assinado', selo: 'CONFEF', variante: 'neutral' },
              { titulo: 'A distância', sub: `Até ${props.distancia_dias} dias seguidos sem treino presencial`, selo: 'Res. 542/2024', variante: 'neutral' },
              { titulo: 'Assinatura', sub: 'Cada plano leva o registro no conselho de quem assinou', selo: perfil.conselho || 'CREF', variante: 'success' },
            ]}
          />
        </Stack>
      </Grid>
      {aberto === 'passagem' && <NovaPassagem plano={plano} resumo={props.resumo_fisio} onClose={() => setAberto(null)} />}
      {aberto === 'plano' && <NovoPlano props={props} base={vigente} onClose={() => setAberto(null)} />}
    </div>
  );
}

Acompanhamento.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
