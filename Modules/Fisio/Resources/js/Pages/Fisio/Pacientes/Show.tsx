// @memcofre
//   tela: /fisio/pacientes/{id}
//   module: Fisio
//   stories: US-FISIO-005 (UC-FPS-02..05, UC-FPS-07, UC-FPS-19..20) · US-FISIO-006 (UC-FPS-06, 08..10) · US-FISIO-011 (UC-FPS-13..16) · US-FISIO-007a (UC-FPS-33..35) · US-FISIO-060 (UC-FBP-15) · US-FISIO-061 (UC-FSO-01..05) · US-FISIO-063 (UC-FER-01..16)
//   permissao: fisio.access · editar, assinar e bloquear exigem fisio.editar
//
// Ficha do paciente: perfil clínico e prontuário (Res. COFFITO 414/2012). O prontuário só
// cresce: registro assinado não se edita; corrigir é acrescentar um adendo ao original.
// Questionários de uso livre (US-FISIO-011): respostas transcritas, pontuação do servidor.
// Programa de exercícios (US-FISIO-006): editor em ../_components/EditorPrograma.tsx.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FisioPacienteHeader, { type AbaPaciente } from '../_components/FisioPacienteHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import PerfilClinicoCampos, { type PerfilClinico } from '../_components/PerfilClinicoCampos';
import { SINAIS } from '../Public/_components/portal';
import { limparObjetivos, rotuloCondicao } from '../_components/condicoes';
import Questionarios, { HistoricoQuestionarios, PedidosAoPaciente, ResumoQuestionarios, type Instrumento, type RespostaQuestionario } from '../_components/Questionarios';
import ResponsavelPaciente, { type Profissional, type Transferencia } from '../_components/ResponsavelPaciente';
import EvolucaoPaciente, { type Evolucao, type PontoDor } from '../_components/EvolucaoPaciente';
import EditorPrograma, { type ExercicioBiblioteca, type Programa, type ProtocoloModelo } from '../_components/EditorPrograma';
import ExportarProntuarioPdf from '../_components/ExportarProntuarioPdf';
import AvaliacaoEstruturada from '../_components/AvaliacaoEstruturada';
import LinkPortal from '../_components/LinkPortal';
import LaudoBiopsicossocial, { type Dominio, type LaudoBps } from '../_components/LaudoBiopsicossocial';
import ExamesReceitas, { type DocumentoFicha } from '../_components/ExamesReceitas';
import LaudoEvolucaoCard from '../_components/LaudoEvolucaoCard';
import type { Medicamento } from '../_components/MedicamentosEmUso';
import DadosSociais, { type DadosSociaisValores, type OpcoesSociais } from '../_components/DadosSociais';

interface Paciente {
  id: number;
  nome: string | null;
  telefone: string | null;
  main_complaint: string | null;
  goals: string[];
  sessions_per_week: number;
  condition_flags: string[];
  bloqueado: boolean;
  responsavel: Profissional | null;
}
interface Registro {
  id: number;
  kind: 'avaliacao' | 'evolucao' | 'telemonitoramento' | 'adendo';
  body: Record<string, unknown>;
  signed_at: string | null;
  signed_crefito: string | null;
  assinado_por: string;
  amends_id: number | null;
}
interface Props {
  /** Aba da ficha, pela rota (US-FISIO-070). */
  aba?: AbaPaciente;
  paciente: Paciente;
  condicoes: string[];
  pode_editar: boolean;
  prontuario?: Registro[];
  instrumentos?: Instrumento[];
  questionarios?: RespostaQuestionario[];
  programa?: Programa | null;
  exercicios?: ExercicioBiblioteca[];
  protocolos?: ProtocoloModelo[];
  profissionais?: Profissional[];
  transferencias?: Transferencia[];
  evolucao?: Evolucao;
  serie_dor?: PontoDor[];
  laudos_bps?: LaudoBps[];
  laudo_bps_dominios?: Record<string, Dominio>;
  documento_tipos?: Record<string, string>;
  transcricao_ia?: boolean;
  documentos?: DocumentoFicha[];
  medicamentos?: Medicamento[];
  opcoes_sociais?: OpcoesSociais;
  dados_sociais?: DadosSociaisValores;
}

const TIPO: Record<Registro['kind'], string> = {
  avaliacao: 'Avaliação', evolucao: 'Evolução', telemonitoramento: 'Telemonitoramento', adendo: 'Adendo',
};
const CAMPOS_AVALIACAO: [string, string][] = [
  ['queixa_principal', 'Queixa principal'], ['historia_doenca', 'História da doença'], ['exame_fisico', 'Exame físico'],
  ['diagnostico_cinesiologico', 'Diagnóstico cinesiológico-funcional'], ['objetivos', 'Objetivos'], ['plano_tratamento', 'Plano de tratamento'],
];
const CAMPOS_EVOLUCAO: [string, string][] = [['conduta', 'Conduta'], ['resposta_paciente', 'Resposta do paciente']];
// Relato do portal (CheckinDoPortal::corpoDoRelato) chega com chave técnica; a ficha mostra o nome.
const CAMPOS_RELATO: [string, string][] = [
  ['autor', 'Autor'], ['itens_feitos', 'Exercícios feitos'], ['vezes', 'Vezes'], ['pain', 'Dor (0 a 10)'],
  ['effort', 'Esforço'], ['note', 'Nota do paciente'], ['red_flags', 'Sinais de alerta'], ['crisis', 'Crise'],
];
const ROTULO_CAMPO: Record<string, string> = Object.fromEntries([...CAMPOS_AVALIACAO, ...CAMPOS_EVOLUCAO, ...CAMPOS_RELATO, ['texto', 'Correção']]);
const VALOR_LEGIVEL: Record<string, string> = {
  ...SINAIS,
  paciente_portal: 'Paciente, pelo portal', facil: 'Fácil', adequado: 'Adequado', dificil: 'Difícil',
};

const dataHora = (iso: string | null) =>
  iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—';
// Só os campos do relato traduzem valor (autor, esforço, sinais); texto clínico sai como foi assinado.
const TRADUZ = new Set(['autor', 'effort', 'red_flags']);
const texto = (v: unknown, campo = ''): string => {
  if (Array.isArray(v)) return v.length ? v.map((x) => texto(x, campo)).join('; ') : '—';
  if (typeof v === 'boolean') return v ? 'Sim' : 'Não';
  if (v === null || v === undefined || v === '') return '—';
  return (TRADUZ.has(campo) && VALOR_LEGIVEL[String(v)]) || String(v);
};

function Perfil({ paciente, condicoes, podeEditar }: { paciente: Paciente; condicoes: string[]; podeEditar: boolean }) {
  const form = useForm<PerfilClinico>({
    main_complaint: paciente.main_complaint ?? '',
    goals: paciente.goals,
    sessions_per_week: paciente.sessions_per_week,
    condition_flags: paciente.condition_flags,
  });
  const [confirmando, setConfirmando] = useState(false);
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, goals: limparObjetivos(d.goals) }));
    form.put(`/fisio/pacientes/${paciente.id}`, { preserveScroll: true });
  };

  if (!podeEditar) {
    return (
      <dl className="flex flex-col gap-3 text-sm">
        <div><dt className="text-muted-foreground">Queixa principal</dt><dd>{paciente.main_complaint || '—'}</dd></div>
        <div><dt className="text-muted-foreground">Objetivos</dt><dd>{paciente.goals.join('; ') || '—'}</dd></div>
        <div><dt className="text-muted-foreground">Dias por semana</dt><dd>{paciente.sessions_per_week}</dd></div>
        <div className="flex flex-wrap gap-1">{paciente.condition_flags.map((c) => <Badge key={c} variant="outline">{rotuloCondicao(c)}</Badge>)}</div>
      </dl>
    );
  }

  return (
    <form onSubmit={salvar} className="flex flex-col gap-4">
      <PerfilClinicoCampos
        dados={form.data}
        condicoes={condicoes}
        erros={form.errors as Record<string, string>}
        onChange={(campo, valor) => form.setData(campo, valor as never)}
      />
      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={form.processing}>Salvar perfil</Button>
        {!paciente.bloqueado && (confirmando ? (
          <>
            <Button type="button" variant="destructive" onClick={() => router.delete(`/fisio/pacientes/${paciente.id}`)}>Confirmar bloqueio</Button>
            <Button type="button" variant="ghost" onClick={() => setConfirmando(false)}>Cancelar</Button>
          </>
        ) : (
          <Button type="button" variant="outline" onClick={() => setConfirmando(true)}>Bloquear paciente</Button>
        ))}
      </div>
      {confirmando && (
        <p className="text-xs text-muted-foreground">Bloquear tira o paciente da lista de ativos. O prontuário fica guardado por 20 anos e continua legível.</p>
      )}
    </form>
  );
}

function NovoRegistro({ pacienteId, corrigindo, onPronto }: { pacienteId: number; corrigindo: Registro | null; onPronto: () => void }) {
  const [tipo, setTipo] = useState<'avaliacao' | 'evolucao'>('evolucao');
  const kind = corrigindo ? 'adendo' : tipo;
  const campos = corrigindo ? [['texto', 'Correção'] as [string, string]] : tipo === 'avaliacao' ? CAMPOS_AVALIACAO : CAMPOS_EVOLUCAO;
  const form = useForm<{ crefito: string; body: Record<string, string> }>({ crefito: '', body: {} });

  const assinar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, kind, ...(corrigindo ? { amends_id: corrigindo.id } : {}) }));
    form.post(`/fisio/pacientes/${pacienteId}/registros`, {
      preserveScroll: true,
      onSuccess: () => { form.reset('body'); onPronto(); },
    });
  };
  const erros = form.errors as Record<string, string>;
  // Avaliação usa o formulário em seções do protótipo (Lote 2); evolução e adendo seguem aqui.
  if (!corrigindo && tipo === 'avaliacao') return <AvaliacaoEstruturada pacienteId={pacienteId} onPronto={onPronto} onEvolucao={() => setTipo('evolucao')} />;

  return (
    <form onSubmit={assinar} className="flex flex-col gap-3 rounded-lg border border-border p-4">
      {corrigindo ? (
        <p className="text-sm">Adendo ao registro de {dataHora(corrigindo.signed_at)}. O original não muda.</p>
      ) : (
        <div className="flex gap-2" role="group" aria-label="Tipo de registro">
          {(['evolucao', 'avaliacao'] as const).map((t) => (
            <Button key={t} type="button" size="sm" variant={tipo === t ? 'default' : 'outline'} onClick={() => setTipo(t)}>{TIPO[t]}</Button>
          ))}
        </div>
      )}
      {campos.map(([chave, rotulo]) => (
        <div key={chave} className="flex flex-col gap-1.5">
          <Label htmlFor={`reg-${chave}`}>{rotulo}</Label>
          <Textarea id={`reg-${chave}`} rows={2} value={form.data.body[chave] ?? ''} onChange={(e) => form.setData('body', { ...form.data.body, [chave]: e.target.value })} />
          {erros[`body.${chave}`] && <p className="text-xs text-destructive">{erros[`body.${chave}`]}</p>}
        </div>
      ))}
      <div className="flex flex-col gap-1.5">
        <Label htmlFor="reg-crefito">CREFITO de quem assina</Label>
        <Input id="reg-crefito" className="max-w-xs" placeholder="CREFITO-10/000000-F" value={form.data.crefito} onChange={(e) => form.setData('crefito', e.target.value)} />
        {erros.crefito && <p className="text-xs text-destructive">{erros.crefito}</p>}
        {erros.amends_id && <p className="text-xs text-destructive">{erros.amends_id}</p>}
      </div>
      <p className="text-xs text-muted-foreground">Ao assinar, data, hora e seu usuário são gravados pelo sistema. Registro assinado não se edita.</p>
      <div className="flex gap-2">
        <Button type="submit" disabled={form.processing}>Assinar registro</Button>
        {corrigindo && <Button type="button" variant="ghost" onClick={onPronto}>Cancelar</Button>}
      </div>
    </form>
  );
}

function LinhaDoTempo({ registros, podeEditar, onCorrigir }: { registros: Registro[]; podeEditar: boolean; onCorrigir: (r: Registro) => void }) {
  if (registros.length === 0) return <p className="text-sm text-muted-foreground">Nenhum registro no prontuário.</p>;
  return (
    <ol className="flex flex-col gap-3" data-contract="fisio-prontuario">
      {registros.map((r) => (
        <li key={r.id} className="rounded-lg border border-border p-3">
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <Badge variant={r.kind === 'adendo' ? 'outline' : 'secondary'}>{TIPO[r.kind]}</Badge>
            <span className="text-muted-foreground">{dataHora(r.signed_at)} · {r.assinado_por || 'Usuário'} · {r.signed_crefito}</span>
            {r.amends_id && <span className="text-xs text-muted-foreground">corrige o registro nº {r.amends_id}</span>}
            {podeEditar && r.kind !== 'adendo' && (
              <Button size="sm" variant="ghost" className="ml-auto" onClick={() => onCorrigir(r)}>Corrigir com adendo</Button>
            )}
          </div>
          <dl className="mt-2 flex flex-col gap-1 text-sm">
            {Object.entries(r.body).map(([k, v]) => (
              <div key={k}><dt className="inline text-muted-foreground">{ROTULO_CAMPO[k] ?? k}: </dt><dd className="inline">{texto(v, k)}</dd></div>
            ))}
          </dl>
        </li>
      ))}
    </ol>
  );
}

export default function PacienteShow({ aba, paciente, condicoes, pode_editar, prontuario, instrumentos, questionarios, profissionais, transferencias, evolucao, serie_dor, programa, exercicios, protocolos, laudos_bps, laudo_bps_dominios, opcoes_sociais, dados_sociais, documento_tipos, documentos, medicamentos, transcricao_ia }: Props) {
  const [corrigindo, setCorrigindo] = useState<Registro | null>(null);
  // A aba vem da rota (/fisio/pacientes/{id}/programa…). "Pacote e cobrança" é outra página
  // (Pacientes/Pacote.tsx), com o mesmo header.
  const ativa: AbaPaciente = aba ?? 'evolucao';
  const editavel = pode_editar && !paciente.bloqueado;

  return (
    <div data-screen-label="Fisio · Ficha do paciente">
      <FisioPacienteHeader
        paciente={paciente}
        ativa={ativa}
        subtitle={paciente.bloqueado ? 'Bloqueado — prontuário guardado' : paciente.main_complaint || undefined}
        actions={
          <>
            {editavel && <Button variant="outline" asChild><Link href={`/fisio/agenda?paciente=${paciente.id}`}>Agendar</Link></Button>}
            <ExportarProntuarioPdf pacienteId={paciente.id} />
          </>
        }
      />
      <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
        {/* Coluna fixa: quem é o paciente, quem cuida dele e como ele entra no app. Fica em todas as abas. */}
        <Card className="self-start">
          <CardContent className="flex flex-col gap-3 p-4">
            <h2 className="text-base font-semibold">Perfil clínico</h2>
            {paciente.bloqueado && <Badge variant="outline">Bloqueado — prontuário guardado</Badge>}
            {paciente.telefone && <p className="text-sm text-muted-foreground">{paciente.telefone}</p>}
            <Perfil paciente={paciente} condicoes={condicoes} podeEditar={pode_editar} />
            <ResponsavelPaciente pacienteId={paciente.id} responsavel={paciente.responsavel} podeTransferir={editavel} profissionais={profissionais} transferencias={transferencias} />
            <LinkPortal pacienteId={paciente.id} podeGerar={editavel} />
          </CardContent>
        </Card>

        <div className="flex min-w-0 flex-col gap-4" data-contract={`fisio-ficha-aba-${ativa}`}>
          {ativa === 'evolucao' && (
            <>
              <Card>
                <CardContent className="flex flex-col gap-4 p-4">
                  <h2 className="text-base font-semibold">Prontuário</h2>
                  {editavel && (
                    <NovoRegistro key={corrigindo?.id ?? 'novo'} pacienteId={paciente.id} corrigindo={corrigindo} onPronto={() => setCorrigindo(null)} />
                  )}
                  <Deferred data="prontuario" fallback={<Skeleton className="h-40 w-full" />}>
                    <LinhaDoTempo registros={prontuario ?? []} podeEditar={editavel} onCorrigir={setCorrigindo} />
                  </Deferred>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="flex flex-col gap-4 p-4">
                  <h2 className="text-base font-semibold">Evolução</h2>
                  <Deferred data={['evolucao', 'serie_dor']} fallback={<Skeleton className="h-40 w-full" />}>
                    {evolucao ? <EvolucaoPaciente evolucao={evolucao} serieDor={serie_dor ?? []} /> : <span />}
                  </Deferred>
                </CardContent>
              </Card>
            </>
          )}

          {ativa === 'programa' && (
            <Card>
              <CardContent className="flex flex-col gap-4 p-4">
                <h2 className="text-base font-semibold">Programa</h2>
                <Deferred data={['programa', 'exercicios', 'protocolos']} fallback={<Skeleton className="h-40 w-full" />}>
                  <EditorPrograma
                    pacienteId={paciente.id}
                    podeEditar={editavel}
                    programa={programa ?? null}
                    exercicios={exercicios ?? []}
                    protocolos={protocolos ?? []}
                  />
                </Deferred>
              </CardContent>
            </Card>
          )}

          {ativa === 'avaliacao' && (
            <>
              <Card>
                <CardContent className="flex flex-col gap-4 p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-base font-semibold">Questionários</h2>
                    <Link href="/fisio/questionarios" className="text-sm text-primary underline-offset-4 hover:underline" data-contract="fisio-questionarios-catalogo-link">Ver o catálogo</Link>
                  </div>
                  <Deferred data={['questionarios', 'pedidos_questionario']} fallback={<Skeleton className="h-16 w-full" />}>
                    <ResumoQuestionarios respostas={questionarios ?? []} instrumentos={instrumentos ?? []} />
                  </Deferred>
                  <Questionarios pacienteId={paciente.id} instrumentos={instrumentos ?? []} podeRegistrar={editavel} />
                  <Deferred data={['questionarios', 'pedidos_questionario']} fallback={<Skeleton className="h-24 w-full" />}>
                    <>
                      <PedidosAoPaciente pacienteId={paciente.id} instrumentos={instrumentos ?? []} podeEditar={editavel} />
                      <HistoricoQuestionarios respostas={questionarios ?? []} instrumentos={instrumentos ?? []} />
                    </>
                  </Deferred>
                </CardContent>
              </Card>
              {opcoes_sociais && (
                <Card>
                  <CardContent className="flex flex-col gap-4 p-4">
                    <DadosSociais pacienteId={paciente.id} dados={dados_sociais} opcoes={opcoes_sociais} podeEditar={editavel} />
                  </CardContent>
                </Card>
              )}
            </>
          )}

          {ativa === 'documentos' && (
            <>
              <Card>
                <CardContent className="flex flex-col gap-4 p-4">
                  <h2 className="text-base font-semibold">Laudo de evolução</h2>
                  <LaudoEvolucaoCard pacienteId={paciente.id} />
                </CardContent>
              </Card>
              <Card>
                <CardContent className="flex flex-col gap-4 p-4">
                  <h2 className="text-base font-semibold">Laudo biopsicossocial</h2>
                  <Deferred data="laudos_bps" fallback={<Skeleton className="h-24 w-full" />}>
                    <LaudoBiopsicossocial pacienteId={paciente.id} laudos={laudos_bps ?? []} dominios={laudo_bps_dominios ?? {}} podeEditar={editavel} />
                  </Deferred>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="flex flex-col gap-4 p-4">
                  <h2 className="text-base font-semibold">Exames e receitas</h2>
                  <Deferred data={['documentos', 'medicamentos']} fallback={<Skeleton className="h-24 w-full" />}>
                    <ExamesReceitas pacienteId={paciente.id} tipos={documento_tipos ?? {}} documentos={documentos ?? []} medicamentos={medicamentos ?? []} transcricaoIa={transcricao_ia ?? false} podeEditar={editavel} />
                  </Deferred>
                </CardContent>
              </Card>
            </>
          )}
        </div>
      </div>
    </div>
  );
}

PacienteShow.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
