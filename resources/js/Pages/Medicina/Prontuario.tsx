// @memcofre
//   tela: /medicina/planos/{id}
//   module: Medicina
//   stories: US-MED-001, US-MED-003, US-MED-005 (UC-MEDP-01..08)
//   permissao: medicina.access + ler (médico com CRM ou medicina.ler) · escrever: médico da equipe do plano · psiquiatria: só médico
//
// Prontuário médico do paciente de um plano de cuidado (PT-03 · ADR 0461 D4/D8). Registro SOAP com
// CID-10 (M79.7 abre os favoritos), adendo no lugar de edição, alergias, medicamentos em uso e
// escores calculados (PHQ-9, GAD-7, ISI). WPI e SSS vêm só da avaliação assinada no módulo de apoio
// ao ACR 2016 (ADR 0458 D7). O servidor já entrega só o que o usuário pode ler.
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, ClipboardList, Lock, Pill, Plus, TriangleAlert } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import EmptyState from '@/Components/shared/EmptyState';
import { DossieCartao, DossieFaixa, DossieQuemVe, DossieTrilha, type EtapaDossie } from '@/Components/shared/Dossie';
import Chart from '@/Components/shared/Chart';
import PublicarNaEquipe from './_components/PublicarNaEquipe';
import DocumentosMedicos, { type DocumentoMedico, type OpcoesDocumento } from './_components/DocumentosMedicos';
import { Grid, Inline, Stack } from '@/Components/layout';
import { fmtDataBr, fmtDataHoraBr } from '@/Lib/datetime-br';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Textarea } from '@/Components/ui/textarea';
import {
  ACOES_ACESSO_MEDICO,
  GRAVIDADES,
  VARIANTE_GRAVIDADE,
  type AlergiaPaciente,
  type AvaliacaoAcr,
  type EscoreAplicado,
  type EventoLog,
  type MedicamentoEmUso,
  type Questionario,
  type RegistroSoap,
} from './_components/tipos';

interface Props {
  plano: { id: number; titulo: string; paciente: string; situacao: string; inicio: string };
  permissoes: { escrever: boolean; ler_psiquiatria: boolean };
  eu: { nome: string; crm: string } | null;
  registros: RegistroSoap[];
  alergias: AlergiaPaciente[];
  medicamentos: MedicamentoEmUso[];
  escores: EscoreAplicado[];
  questionarios: Record<string, Questionario>;
  acr?: AvaliacaoAcr | null;
  cid_favoritos: { codigo: string; rotulo: string }[];
  memed: { disponivel: boolean };
  publicar: { pode: boolean; consentido: boolean };
  documentos: DocumentoMedico[];
  tipos_documento: Record<string, string>;
  opcoes_documento: OpcoesDocumento;
  historico: EventoLog[];
}

// Cartão do canvas premium do Fisio (EvolucaoPaciente): rótulo 12px/600 caixa-alta, borda e raio do DS.
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };
const SOAP: { campo: 'subjetivo' | 'objetivo' | 'avaliacao' | 'conduta'; rotulo: string }[] = [
  { campo: 'subjetivo', rotulo: 'S · Subjetivo' },
  { campo: 'objetivo', rotulo: 'O · Objetivo' },
  { campo: 'avaliacao', rotulo: 'A · Avaliação' },
  { campo: 'conduta', rotulo: 'P · Plano e conduta' },
];

type Gaveta = { tipo: 'consulta' } | { tipo: 'adendo'; registro: RegistroSoap } | { tipo: 'alergia' } | { tipo: 'medicamento' } | { tipo: 'questionario'; codigo: string } | null;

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

function Lateral({ titulo, descricao, onClose, children }: { titulo: string; descricao: string; onClose: () => void; children: ReactNode }) {
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>{descricao}</SheetDescription>
        </SheetHeader>
        {children}
      </SheetContent>
    </Sheet>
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

function NovaConsulta({ planoId, favoritos, onClose }: { planoId: number; favoritos: Props['cid_favoritos']; onClose: () => void }) {
  const form = useForm({ subjetivo: '', objetivo: '', avaliacao: '', conduta: '', cid_principal: 'M79.7', secundarios: '', psiquiatria: false });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, cids_secundarios: d.secundarios.split(/[,;\s]+/).filter(Boolean) }));
    form.post(`/medicina/planos/${planoId}/registros`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Lateral titulo="Nova consulta" descricao="Registro em SOAP. Depois de salvo não se altera nem se apaga: para corrigir, faça um adendo (CFM 1.821/2007)." onClose={onClose}>
      <Stack gap={4} className="px-4 pb-4" asChild>
        <form onSubmit={enviar}>
          {SOAP.map(({ campo, rotulo }) => (
            <Campo key={campo} id={`med-${campo}`} rotulo={rotulo} erro={form.errors[campo]}>
              <Textarea id={`med-${campo}`} rows={3} value={form.data[campo]} onChange={(e) => form.setData(campo, e.target.value)} />
            </Campo>
          ))}
          <Grid gap={3} className="sm:grid-cols-2">
            <Campo id="med-cid" rotulo="CID-10 principal" erro={form.errors.cid_principal}>
              <Input id="med-cid" list="med-cid-favoritos" value={form.data.cid_principal} onChange={(e) => form.setData('cid_principal', e.target.value.toUpperCase())} />
              <datalist id="med-cid-favoritos">
                {favoritos.map((c) => <option key={c.codigo} value={c.codigo}>{c.rotulo}</option>)}
              </datalist>
            </Campo>
            <Campo id="med-cids" rotulo="CID-10 secundários (separe por vírgula)" erro={(form.errors as Record<string, string | undefined>).cids_secundarios}>
              <Input id="med-cids" placeholder="G47.0, F41.1" value={form.data.secundarios} onChange={(e) => form.setData('secundarios', e.target.value.toUpperCase())} />
            </Campo>
          </Grid>
          <Inline gap={2} align="center" asChild>
            <label htmlFor="med-psi" className="text-sm">
              <Checkbox id="med-psi" checked={form.data.psiquiatria} onCheckedChange={(v) => form.setData('psiquiatria', v === true)} />
              Nota de psiquiatria — só médicos leem
            </label>
          </Inline>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing}>Registrar consulta</Button>
          </Inline>
        </form>
      </Stack>
    </Lateral>
  );
}

function NovoAdendo({ planoId, registro, onClose }: { planoId: number; registro: RegistroSoap; onClose: () => void }) {
  const form = useForm({ adendo: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/registros/${registro.id}/adendo`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Lateral titulo="Adendo" descricao={`Complementa a consulta de ${fmtDataHoraBr(registro.quando)}. O registro original não muda.`} onClose={onClose}>
      <Stack gap={4} className="px-4 pb-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="med-adendo" rotulo="Adendo" erro={form.errors.adendo}>
            <Textarea id="med-adendo" rows={5} value={form.data.adendo} onChange={(e) => form.setData('adendo', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing}>Incluir adendo</Button>
          </Inline>
        </form>
      </Stack>
    </Lateral>
  );
}

function NovaAlergia({ planoId, onClose }: { planoId: number; onClose: () => void }) {
  const form = useForm({ substancia: '', reacao: '', gravidade: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/alergias`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Lateral titulo="Registrar alergia" descricao="A alergia não se apaga: quando deixar de valer, marque como inativa." onClose={onClose}>
      <Stack gap={4} className="px-4 pb-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="med-substancia" rotulo="Substância" erro={form.errors.substancia}>
            <Input id="med-substancia" value={form.data.substancia} onChange={(e) => form.setData('substancia', e.target.value)} />
          </Campo>
          <Campo id="med-reacao" rotulo="Reação (opcional)" erro={form.errors.reacao}>
            <Input id="med-reacao" value={form.data.reacao} onChange={(e) => form.setData('reacao', e.target.value)} />
          </Campo>
          <Campo id="med-gravidade" rotulo="Gravidade" erro={form.errors.gravidade}>
            <Select value={form.data.gravidade} onValueChange={(v) => form.setData('gravidade', v)}>
              <SelectTrigger id="med-gravidade"><SelectValue placeholder="Escolha a gravidade" /></SelectTrigger>
              <SelectContent>
                {Object.entries(GRAVIDADES).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing}>Registrar</Button>
          </Inline>
        </form>
      </Stack>
    </Lateral>
  );
}

function NovoMedicamento({ planoId, onClose }: { planoId: number; onClose: () => void }) {
  const form = useForm({ nome: '', posologia: '', inicio: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/medicamentos`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Lateral titulo="Medicamento em uso" descricao="Registro do que o paciente usa. A receita sai pela Memed; o sistema não prescreve nem calcula dose." onClose={onClose}>
      <Stack gap={4} className="px-4 pb-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="med-nome" rotulo="Medicamento" erro={form.errors.nome}>
            <Input id="med-nome" value={form.data.nome} onChange={(e) => form.setData('nome', e.target.value)} />
          </Campo>
          <Campo id="med-posologia" rotulo="Como usa (opcional)" erro={form.errors.posologia}>
            <Input id="med-posologia" value={form.data.posologia} onChange={(e) => form.setData('posologia', e.target.value)} />
          </Campo>
          <Campo id="med-inicio" rotulo="Desde (opcional)" erro={form.errors.inicio}>
            <Input id="med-inicio" type="date" value={form.data.inicio} onChange={(e) => form.setData('inicio', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing}>Registrar</Button>
          </Inline>
        </form>
      </Stack>
    </Lateral>
  );
}

function AplicarQuestionario({ planoId, codigo, q, onClose }: { planoId: number; codigo: string; q: Questionario; onClose: () => void }) {
  const form = useForm({ instrumento: codigo, respostas: q.itens.map(() => -1), aplicado_em: new Date().toISOString().slice(0, 10) });
  const completo = form.data.respostas.every((r) => r >= 0);
  const previa = form.data.respostas.reduce((s, r) => s + Math.max(r, 0), 0);
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/escores`, { ...OPCOES, onSuccess: onClose });
  };
  const marcar = (i: number, v: number) => form.setData('respostas', form.data.respostas.map((r, j) => (j === i ? v : r)));

  return (
    <Lateral titulo={`Aplicar ${q.nome}`} descricao={`${q.periodo}. O sistema soma as respostas: é um escore calculado, a leitura clínica é do médico.`} onClose={onClose}>
      <Stack gap={4} className="px-4 pb-4" asChild>
        <form onSubmit={enviar}>
          {q.itens.map((item, i) => (
            <Stack key={item} gap={2} asChild>
              <fieldset>
                <legend className="text-sm font-medium">{i + 1}. {item}</legend>
                <RadioGroup aria-label={item} value={(form.data.respostas[i] ?? -1) < 0 ? '' : String(form.data.respostas[i])} onValueChange={(v) => marcar(i, Number(v))}>
                  <Inline gap={3} wrap>
                    {q.opcoes.map((op, v) => (
                      <Inline key={op} gap={1} align="center" className="text-xs" asChild>
                        <label htmlFor={`med-q-${i}-${v}`}>
                          <RadioGroupItem id={`med-q-${i}-${v}`} value={String(v)} />
                          {op}
                        </label>
                      </Inline>
                    ))}
                  </Inline>
                </RadioGroup>
              </fieldset>
            </Stack>
          ))}
          <Campo id="med-aplicado" rotulo="Aplicado em" erro={form.errors.aplicado_em}>
            <Input id="med-aplicado" type="date" value={form.data.aplicado_em} onChange={(e) => form.setData('aplicado_em', e.target.value)} />
          </Campo>
          <Erro msg={form.errors.respostas} />
          <Inline gap={2} align="center" justify="between">
            <span className="text-sm text-muted-foreground">Escore calculado (prévia): <span className="font-mono tabular-nums">{previa} de {q.maximo}</span></span>
            <Button type="submit" disabled={form.processing || !completo}>Salvar escore</Button>
          </Inline>
        </form>
      </Stack>
    </Lateral>
  );
}

function Consulta({ r, escrever, onAdendo }: { r: RegistroSoap; escrever: boolean; onAdendo: () => void }) {
  return (
    <Stack gap={2} className="py-3" asChild>
      <li>
        <Inline gap={2} align="center" justify="between" wrap>
          <Inline gap={2} align="center" wrap>
            <span className="font-mono text-xs tabular-nums text-muted-foreground">{fmtDataHoraBr(r.quando)}</span>
            {r.cid_principal && <Badge variant="info">{r.cid_principal}{r.cid_rotulo ? ` · ${r.cid_rotulo}` : ''}</Badge>}
            {r.cids_secundarios.map((c) => <Badge key={c} variant="neutral">{c}</Badge>)}
            {r.psiquiatria && <Badge variant="warning"><Lock className="size-3" aria-hidden="true" /> psiquiatria · só médicos</Badge>}
          </Inline>
          {escrever && <Button size="sm" variant="ghost" onClick={onAdendo}><Plus className="size-4" aria-hidden="true" /> Adendo</Button>}
        </Inline>
        <Grid gap={2} className="text-sm sm:grid-cols-2">
          {SOAP.filter(({ campo }) => r[campo]).map(({ campo, rotulo }) => (
            <Stack key={campo} gap={0}>
              <span className={ROTULO}>{rotulo}</span>
              <p className="whitespace-pre-line">{r[campo]}</p>
            </Stack>
          ))}
        </Grid>
        <span className="text-xs text-muted-foreground">{r.medico} · <span className="font-mono tabular-nums">{r.crm}</span> · guarda até {fmtDataBr(r.guardar_ate)}</span>
        {r.adendos.length > 0 && (
          <Stack gap={2} className="rounded-md border border-border bg-muted p-3" asChild>
            <ol aria-label="Adendos">
              {r.adendos.map((a) => (
                <Stack key={a.id} gap={0} className="text-sm" asChild>
                  <li>
                    <span className="whitespace-pre-line">{a.texto}</span>
                    <span className="text-xs text-muted-foreground">Adendo · {a.medico} · <span className="font-mono tabular-nums">{fmtDataHoraBr(a.quando)}</span></span>
                  </li>
                </Stack>
              ))}
            </ol>
          </Stack>
        )}
      </li>
    </Stack>
  );
}

export default function Prontuario({ plano, permissoes, eu, registros, alergias, medicamentos, escores, questionarios, acr, cid_favoritos, memed, publicar, documentos, opcoes_documento, historico }: Props) {
  const [gaveta, setGaveta] = useState<Gaveta>(null);
  const fechar = () => setGaveta(null);
  const qAberto: Questionario | undefined = gaveta?.tipo === 'questionario' ? questionarios[gaveta.codigo] : undefined;
  const ativas = alergias.filter((a) => a.situacao === 'ativa');
  const emUso = medicamentos.filter((m) => m.situacao === 'em_uso');
  // Etapas do acompanhamento médico (perfil `medicina` do protótipo saude/Dossie.dc.html), derivadas só do
  // que o prontuário já tem; a parte médica do laudo conjunto mora no Serviço social e ainda não é lida aqui.
  const passos = [
    { titulo: 'Anamnese', feito: registros.length > 0 },
    { titulo: 'CID e ACR 2016', feito: Boolean(acr) },
    { titulo: 'Prescrição', feito: medicamentos.length > 0 },
    { titulo: 'Parte médica do laudo', feito: false },
    { titulo: 'Reavaliação', feito: false },
  ];
  const proxima = passos.findIndex((p) => !p.feito);
  const etapas = passos.map((p, i): EtapaDossie => ({ titulo: p.titulo, estado: p.feito ? 'feito' : i === proxima ? 'agora' : 'depois' }));
  const porInstrumento = useMemo(() => {
    const g: Record<string, EscoreAplicado[]> = {};
    escores.forEach((e) => { (g[e.instrumento] ??= []).push(e); });
    return g;
  }, [escores]);

  return (
    <div data-screen-label="Prontuário médico">
      <PageHeader
        title={plano.paciente}
        subtitle={`Prontuário médico · ${plano.titulo} · basal em ${fmtDataBr(plano.inicio)}`}
        actions={
          <Inline gap={2} align="center">
            <DossieQuemVe texto="Prontuário médico · médicos e leitura autorizada" />
            <Button variant="outline" asChild><Link href="/medicina"><ArrowLeft className="size-4" aria-hidden="true" /> Pacientes</Link></Button>
            {permissoes.escrever && <Button onClick={() => setGaveta({ tipo: 'consulta' })}><Plus className="size-4" aria-hidden="true" /> Nova consulta</Button>}
          </Inline>
        }
      />
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_340px]">
        <Stack gap={4} data-contract="detalhe">
          {!permissoes.escrever && (
            <p className="rounded-lg border border-border bg-muted p-3 text-sm text-muted-foreground">
              Leitura. Só o médico da equipe deste plano, com CRM cadastrado, escreve no prontuário.
            </p>
          )}
          {eu && <p className="text-xs text-muted-foreground">Você escreve como {eu.nome} · <span className="font-mono tabular-nums">{eu.crm}</span></p>}
          <KpiGrid cols={4}>
            <KpiCard label="Consultas" value={registros.length} icon="clipboard-list" />
            <KpiCard label="Alergias ativas" value={ativas.length} icon="triangle-alert" />
            <KpiCard label="Medicamentos em uso" value={emUso.length} icon="pill" />
            <KpiCard label="Questionários" value={escores.length} icon="list-checks" />
          </KpiGrid>

          <DossieFaixa titulo="Antes da consulta:">
            o que ele toma, a que é alérgico, como os escores evoluíram e o que a equipe registrou desde a última vez. O texto da consulta só os médicos leem.
          </DossieFaixa>

          <DossieTrilha
            titulo="Acompanhamento médico"
            meta={proxima === -1 ? 'todas as etapas feitas' : `etapa ${proxima + 1} de ${etapas.length} · próximo passo: ${etapas[proxima]?.titulo.toLowerCase() ?? ''}`}
            etapas={etapas}
          />

          <Stack gap={3} className={CARTAO} data-contract="med-registros" aria-labelledby="med-registros-titulo" asChild>
            <section>
              <Cabecalho titulo="Consultas" id="med-registros-titulo" />
              {registros.length === 0 ? (
                <EmptyState icon="clipboard-list" title="Nenhuma consulta registrada" description="O médico da equipe registra a consulta em SOAP, com o CID-10." />
              ) : (
                <Stack gap={0} divider asChild>
                  <ul>
                    {registros.map((r) => <Consulta key={r.id} r={r} escrever={permissoes.escrever} onAdendo={() => setGaveta({ tipo: 'adendo', registro: r })} />)}
                  </ul>
                </Stack>
              )}
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="med-escores" aria-labelledby="med-escores-titulo" asChild>
            <section>
              <Cabecalho titulo="Escores calculados" id="med-escores-titulo" />
              <p className="text-xs text-muted-foreground">Escore calculado é soma das respostas, não conclusão clínica. A leitura é do médico.</p>
              <Grid gap={3} className="md:grid-cols-3">
                {Object.entries(questionarios).map(([codigo, q]) => {
                  const lista = porInstrumento[codigo] ?? [];
                  const ultimo = lista[lista.length - 1];
                  return (
                    <Stack key={codigo} gap={2} className="rounded-md border border-border p-3">
                      <Inline gap={2} align="center" justify="between">
                        <span className="text-sm font-medium">{q.nome}</span>
                        {permissoes.escrever && <Button size="sm" variant="ghost" onClick={() => setGaveta({ tipo: 'questionario', codigo })}>Aplicar</Button>}
                      </Inline>
                      {ultimo ? (
                        <>
                          <span className="text-sm">Escore calculado: <span className="font-mono font-semibold tabular-nums">{ultimo.escore} de {ultimo.maximo}</span></span>
                          <span className="font-mono text-xs tabular-nums text-muted-foreground">em {fmtDataBr(ultimo.aplicado_em)}</span>
                          {ultimo.atencao && (
                            <Inline gap={1} align="center" className="text-xs text-warning-fg">
                              <TriangleAlert className="size-3" aria-hidden="true" /> Item 9 pontuado: revise com o paciente.
                            </Inline>
                          )}
                          {lista.length > 1 && (
                            <Chart type="line" height={56} data={lista.map((e) => ({ label: fmtDataBr(e.aplicado_em), value: e.escore }))} formatValue={(v) => `${v} de ${q.maximo}`} />
                          )}
                        </>
                      ) : (
                        <span className="text-xs text-muted-foreground">Ainda não aplicado.</span>
                      )}
                    </Stack>
                  );
                })}
              </Grid>
              <Stack gap={1} className="rounded-md border border-border p-3" data-contract="med-acr">
                <span className="text-sm font-medium">WPI e SSS (ACR 2016)</span>
                <Deferred data="acr" fallback={<Skeleton className="h-5 w-48" />}>
                  {acr ? (
                    <span className="text-sm">
                      WPI <span className="font-mono font-semibold tabular-nums">{acr.wpi}</span> · SSS <span className="font-mono font-semibold tabular-nums">{acr.sss}</span>
                      <span className="block text-xs text-muted-foreground">Da avaliação assinada por {acr.medico} em {fmtDataBr(acr.assinado_em)}.</span>
                    </span>
                  ) : (
                    <span className="text-xs text-muted-foreground">Sem avaliação ACR 2016 assinada para este paciente.</span>
                  )}
                </Deferred>
              </Stack>
            </section>
          </Stack>
        </Stack>

        <Stack gap={4}>
          <Stack gap={3} className={CARTAO} data-contract="med-alergias" aria-labelledby="med-alergias-titulo" asChild>
            <section>
              <Cabecalho titulo="Alergias" id="med-alergias-titulo">
                {permissoes.escrever && <Button size="sm" variant="outline" onClick={() => setGaveta({ tipo: 'alergia' })}><Plus className="size-4" aria-hidden="true" /> Incluir</Button>}
              </Cabecalho>
              {alergias.length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhuma alergia registrada.</p>
              ) : (
                <Stack gap={0} divider asChild>
                  <ul>
                    {alergias.map((a) => (
                      <Inline key={a.id} gap={2} align="center" justify="between" className="py-2" asChild>
                        <li>
                          <Stack gap={0}>
                            <span className={a.situacao === 'ativa' ? 'text-sm font-medium' : 'text-sm text-muted-foreground line-through'}>{a.substancia}</span>
                            {a.reacao && <span className="text-xs text-muted-foreground">{a.reacao}</span>}
                          </Stack>
                          <Inline gap={1} align="center">
                            <Badge variant={VARIANTE_GRAVIDADE[a.gravidade] ?? 'neutral'}>{GRAVIDADES[a.gravidade] ?? a.gravidade}</Badge>
                            {permissoes.escrever && (
                              <Button size="sm" variant="ghost" onClick={() => router.put(`/medicina/planos/${plano.id}/alergias/${a.id}`, { situacao: a.situacao === 'ativa' ? 'inativa' : 'ativa' }, OPCOES)}>
                                {a.situacao === 'ativa' ? 'Inativar' : 'Reativar'}
                              </Button>
                            )}
                          </Inline>
                        </li>
                      </Inline>
                    ))}
                  </ul>
                </Stack>
              )}
            </section>
          </Stack>

          <Stack gap={3} className={CARTAO} data-contract="med-medicamentos" aria-labelledby="med-medicamentos-titulo" asChild>
            <section>
              <Cabecalho titulo="Medicamentos em uso" id="med-medicamentos-titulo">
                {permissoes.escrever && <Button size="sm" variant="outline" onClick={() => setGaveta({ tipo: 'medicamento' })}><Plus className="size-4" aria-hidden="true" /> Incluir</Button>}
              </Cabecalho>
              {medicamentos.length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhum medicamento registrado.</p>
              ) : (
                <Stack gap={0} divider asChild>
                  <ul>
                    {medicamentos.map((m) => (
                      <Inline key={m.id} gap={2} align="center" justify="between" className="py-2" asChild>
                        <li>
                          <Stack gap={0}>
                            <Inline gap={1} align="center" className={m.situacao === 'em_uso' ? 'text-sm font-medium' : 'text-sm text-muted-foreground line-through'}>
                              <Pill className="size-3" aria-hidden="true" /> {m.nome}
                            </Inline>
                            <span className="text-xs text-muted-foreground">{m.posologia ?? 'sem posologia informada'}{m.inicio ? ` · desde ${fmtDataBr(m.inicio)}` : ''}</span>
                          </Stack>
                          {permissoes.escrever && (
                            <Button size="sm" variant="ghost" onClick={() => router.put(`/medicina/planos/${plano.id}/medicamentos/${m.id}`, { situacao: m.situacao === 'em_uso' ? 'suspenso' : 'em_uso' }, OPCOES)}>
                              {m.situacao === 'em_uso' ? 'Suspender' : 'Retomar'}
                            </Button>
                          )}
                        </li>
                      </Inline>
                    ))}
                  </ul>
                </Stack>
              )}
              <p className="text-xs text-muted-foreground">
                <ClipboardList className="mr-1 inline size-3" aria-hidden="true" />
                {memed.disponivel ? 'Receita pela Memed disponível.' : 'Receita pela Memed: em breve. Até lá, registre aqui o que o paciente usa.'}
              </p>
            </section>
          </Stack>

          <DossieCartao
            id="med-regras"
            titulo="O que este dossiê guarda"
            meta="regras"
            linhas={[
              { titulo: 'Consultas e adendos', sub: 'Corrigir cria um adendo; o original nunca some', selo: 'CFM 1.821/2007', variante: 'neutral' },
              { titulo: 'Guarda', sub: 'O prontuário médico é guardado por no mínimo 20 anos', selo: '20 anos', variante: 'neutral' },
              { titulo: 'Assinatura', sub: 'Cada registro leva o CRM de quem escreveu', selo: 'CRM', variante: 'success' },
            ]}
          />

          <DocumentosMedicos planoId={plano.id} podeEmitir={permissoes.escrever} documentos={documentos} opcoes={opcoes_documento} />

          {publicar.pode && <PublicarNaEquipe planoId={plano.id} consentido={publicar.consentido} escores={escores} />}

          <Stack gap={3} className={CARTAO} data-contract="acoes-fsm" aria-labelledby="med-historico-titulo" asChild>
            <aside>
              <h2 id="med-historico-titulo" className={ROTULO}>Histórico de acesso</h2>
              <p className="text-xs text-muted-foreground">Todo acesso a este prontuário fica registrado.</p>
              <Stack gap={2} asChild>
                <ol>
                  {historico.map((h) => (
                    <Stack key={h.id} gap={0} className="text-sm" asChild>
                      <li>
                        <span>{h.quem} {ACOES_ACESSO_MEDICO[h.acao] ?? h.acao}</span>
                        <span className="font-mono text-xs tabular-nums text-muted-foreground">{fmtDataHoraBr(h.quando)}</span>
                      </li>
                    </Stack>
                  ))}
                </ol>
              </Stack>
            </aside>
          </Stack>
        </Stack>
      </Grid>

      {gaveta?.tipo === 'consulta' && <NovaConsulta planoId={plano.id} favoritos={cid_favoritos} onClose={fechar} />}
      {gaveta?.tipo === 'adendo' && <NovoAdendo planoId={plano.id} registro={gaveta.registro} onClose={fechar} />}
      {gaveta?.tipo === 'alergia' && <NovaAlergia planoId={plano.id} onClose={fechar} />}
      {gaveta?.tipo === 'medicamento' && <NovoMedicamento planoId={plano.id} onClose={fechar} />}
      {gaveta?.tipo === 'questionario' && qAberto && (
        <AplicarQuestionario planoId={plano.id} codigo={gaveta.codigo} q={qAberto} onClose={fechar} />
      )}
    </div>
  );
}

Prontuario.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
