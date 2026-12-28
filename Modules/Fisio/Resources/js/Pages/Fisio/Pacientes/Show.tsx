// @memcofre
//   tela: /fisio/pacientes/{id}
//   module: Fisio
//   stories: US-FISIO-080 (UC-FPS-49..50) · US-FISIO-081 (UC-FPS-51..52) · US-FISIO-082 (UC-FPS-53..54) · US-FISIO-005 (UC-FPS-02..05, UC-FPS-07, UC-FPS-19..20) · US-FISIO-006 (UC-FPS-06, 08..10) · US-FISIO-011 (UC-FPS-13..16) · US-FISIO-007a (UC-FPS-33..35) · US-FISIO-060 (UC-FBP-15) · US-FISIO-061 (UC-FSO-01..05) · US-FISIO-063 (UC-FER-01..16) · US-FISIO-073 (UC-FPS-46..48)
//   permissao: fisio.access · editar, assinar e bloquear exigem fisio.editar
//
// Ficha do paciente: perfil clínico e prontuário (Res. COFFITO 414/2012). O prontuário só
// cresce: registro assinado não se edita; corrigir é acrescentar um adendo ao original.
// Questionários de uso livre (US-FISIO-011): respostas transcritas, pontuação do servidor.
// Programa de exercícios (US-FISIO-006): editor em ../_components/EditorPrograma.tsx.
// Forma premium (US-FISIO-073): abas Evolução e Programa como `Evolucao.dc.html` e `Prescricao.dc.html` —
// conteúdo ao centro e a coluna do paciente à direita (ColunaPaciente, prop deferida `coluna`).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FisioPacienteHeader, { type AbaPaciente } from '../_components/FisioPacienteHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import { Segmented } from '@/Components/ui/segmented';
import { FieldError } from '@/Components/ui/field-state';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { relogioDaEmpresa } from '@/Lib/datetime-br';
import PerfilClinicoCampos, { type PerfilClinico } from '../_components/PerfilClinicoCampos';
import { SINAIS } from '../Public/_components/portal';
import { limparObjetivos, rotuloCondicao } from '../_components/condicoes';
import Questionarios, { HistoricoQuestionarios, PedidosAoPaciente, ResumoQuestionarios, type Instrumento, type RespostaQuestionario } from '../_components/Questionarios';
import ResponsavelPaciente, { type Profissional, type Transferencia } from '../_components/ResponsavelPaciente';
import EvolucaoPaciente, { type Evolucao, type PontoDor } from '../_components/EvolucaoPaciente';
import { AvaliacaoColuna, DiarioColuna, FinanceiroColuna, HistoricoColuna, SecaoColuna, type ColunaFicha } from '../_components/ColunaPaciente';
import EnviarPrograma from '../_components/EnviarPrograma';
import EditorPrograma, { type ExercicioBiblioteca, type Programa, type ProtocoloModelo } from '../_components/EditorPrograma';
import ExportarProntuarioPdf from '../_components/ExportarProntuarioPdf';
import QuemAssina from '../_components/QuemAssina';
import AvaliacaoEstruturada from '../_components/AvaliacaoEstruturada';
import KitFibromialgia, { type InstrumentoKit } from '../_components/KitFibromialgia';
import ProgressaoSugerida, { type Progressao } from '../_components/ProgressaoSugerida';
import { cifLegivel, type CategoriaCif, type FichaDoPaciente } from '../_components/avaliacao';
import LinkPortal from '../_components/LinkPortal';
import LaudoBiopsicossocial, { type Dominio, type LaudoBps } from '../_components/LaudoBiopsicossocial';
import ExamesReceitas, { type DocumentoFicha } from '../_components/ExamesReceitas';
import LaudoEvolucaoCard from '../_components/LaudoEvolucaoCard';
import DocumentosDaClinica, { type DocumentoClinica, type ModeloDocumento, type OpcoesDocumentoClinica, type SessaoRealizada, type SugestoesDocumento } from '../_components/DocumentosDaClinica';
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
  /** CREFITO do cadastro de quem está logado; null = ainda não preenchido. */
  crefito_perfil?: string | null;
  /** Dossiê do paciente (LinhaCuidado · ADR 0466 lote N3) liberado para este usuário. */
  dossie?: boolean;
  prontuario?: Registro[];
  /** Hora da sessão de hoje que se conclui ao assinar a evolução ou a avaliação (UC-FAG-06). */
  sessao_aberta?: string | null;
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
  /** Documentos que a clínica emite (US-FISIO-085..090). */
  documento_clinica_opcoes?: OpcoesDocumentoClinica;
  documentos_clinica?: DocumentoClinica[];
  modelos_documento?: ModeloDocumento[];
  sessoes_realizadas?: SessaoRealizada[];
  sugestoes_documento?: SugestoesDocumento;
  opcoes_sociais?: OpcoesSociais;
  dados_sociais?: DadosSociaisValores;
  /** Coluna do paciente nas abas Evolução e Programa (US-FISIO-073). */
  coluna?: ColunaFicha | null;
  /** Kit de fibromialgia T0/T4/T12 na aba Avaliação (US-FISIO-080). */
  kit_fibromialgia?: InstrumentoKit[];
  /** Progressão pela regra de dor na aba Programa (US-FISIO-082). */
  progressao?: Progressao;
  /** Brief ICF Core Set de dor generalizada para a avaliação (US-FISIO-081). */
  cif_catalogo?: CategoriaCif[];
}

const TIPO: Record<Registro['kind'], string> = {
  avaliacao: 'Avaliação', evolucao: 'Evolução', telemonitoramento: 'Telemonitoramento', adendo: 'Adendo',
};
const CAMPOS_AVALIACAO: [string, string][] = [
  ['queixa_principal', 'Queixa principal'], ['historia_doenca', 'História da doença'], ['exame_fisico', 'Exame físico'],
  ['diagnostico_cinesiologico', 'Diagnóstico cinesiológico-funcional'], ['prognostico_cinesiologico', 'Prognóstico cinesiológico-funcional'],
  ['cif', 'Qualificadores CIF (dor generalizada)'], ['objetivos', 'Objetivos'], ['plano_tratamento', 'Plano de tratamento'],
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
  iso ? relogioDaEmpresa(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—';
// Só os campos do relato traduzem valor (autor, esforço, sinais); texto clínico sai como foi assinado.
const TRADUZ = new Set(['autor', 'effort', 'red_flags']);
const texto = (v: unknown, campo = ''): string => {
  if (campo === 'cif' && Array.isArray(v)) return cifLegivel(v);
  if (Array.isArray(v)) return v.length ? v.map((x) => texto(x, campo)).join('; ') : '—';
  if (typeof v === 'boolean') return v ? 'Sim' : 'Não';
  if (v === null || v === undefined || v === '') return '—';
  return (TRADUZ.has(campo) && VALOR_LEGIVEL[String(v)]) || String(v);
};

const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const CARTAO = 'flex flex-col gap-3 rounded-lg border border-border bg-card p-4';

/**
 * Perfil clínico (UC-FPS-02, UC-FPS-07, UC-FPS-18). Lido por todos; quem pode editar abre o
 * formulário no botão "Editar". `caso` é a forma da aba Programa (caso clínico + objetivos e
 * contexto, à esquerda, como em `Prescricao.dc.html`); `compacto` vai na coluna das outras abas.
 */
export function Perfil({ paciente, condicoes, podeEditar, variante }: { paciente: Paciente; condicoes: string[]; podeEditar: boolean; variante: 'caso' | 'compacto' }) {
  const daFicha = (): PerfilClinico => ({
    main_complaint: paciente.main_complaint ?? '',
    goals: paciente.goals,
    sessions_per_week: paciente.sessions_per_week,
    condition_flags: paciente.condition_flags,
  });
  const form = useForm<PerfilClinico>(daFicha());
  // O que estava na ficha ao abrir o formulário: só vai o que a pessoa mudou (UC-FPS-56).
  const [aberto, setAberto] = useState<PerfilClinico>(daFicha);
  const [editando, setEditando] = useState(false);
  // A ficha pode ter mudado com a tela aberta (assinar a avaliação completa queixa e objetivos).
  const abrir = () => {
    const agora = daFicha();
    form.clearErrors();
    form.setData(agora);
    setAberto(agora);
    setEditando(true);
  };
  // Bloquear pede confirmação no AlertDialog do DS (antes era um par de botões inline).
  const { pedir, dialogo } = useConfirmarAcao();
  const bloquear = () =>
    pedir({
      titulo: 'Bloquear este paciente?',
      descricao: 'Bloquear tira o paciente da lista de ativos. O prontuário fica guardado por 20 anos e continua legível.',
      rotuloConfirmar: 'Confirmar bloqueio',
      perigo: true,
      onConfirmar: () => router.delete(`/fisio/pacientes/${paciente.id}`),
    });
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => {
      const novo: PerfilClinico = { ...d, goals: limparObjetivos(d.goals) };
      const mudou = (k: keyof PerfilClinico) => JSON.stringify(novo[k]) !== JSON.stringify(aberto[k]);
      // A meta semanal é obrigatória na rota; o resto que não mudou fica de fora e o servidor não mexe.
      return Object.fromEntries(Object.entries(novo).filter(([k]) => k === 'sessions_per_week' || mudou(k as keyof PerfilClinico)));
    });
    form.put(`/fisio/pacientes/${paciente.id}`, { preserveScroll: true, onSuccess: () => setEditando(false) });
  };

  if (editando) {
    return (
      <form onSubmit={salvar} className={variante === 'caso' ? CARTAO : 'flex flex-col gap-4'} data-contract="fisio-perfil-form">
        <PerfilClinicoCampos
          dados={form.data}
          condicoes={condicoes}
          erros={form.errors as Record<string, string>}
          onChange={(campo, valor) => form.setData(campo, valor as never)}
        />
        <div className="flex flex-wrap gap-2">
          <Button type="submit" disabled={form.processing}>Salvar perfil</Button>
          <Button type="button" variant="ghost" onClick={() => setEditando(false)}>Cancelar</Button>
          {!paciente.bloqueado && (
            <Button type="button" variant="outline" className="sm:ml-auto" onClick={bloquear}>Bloquear paciente</Button>
          )}
        </div>
        {dialogo}
      </form>
    );
  }

  const editar = podeEditar && (
    <Button size="sm" variant="ghost" onClick={abrir}>Editar</Button>
  );
  const marcadores = paciente.condition_flags.length === 0 ? (
    <p className="rounded-lg border border-success/30 bg-success-soft p-3 text-sm text-success-fg">
      <span className="font-semibold">Sem marcador de contraindicação.</span> O editor avisa se um exercício cruzar um marcador.
    </p>
  ) : (
    <div className="flex flex-col gap-2 rounded-lg border border-warning/40 bg-warning-soft p-3 text-sm text-warning-fg" data-contract="fisio-perfil-marcadores">
      <p className="font-semibold">Marcadores de contraindicação</p>
      <div className="flex flex-wrap gap-1">{paciente.condition_flags.map((c) => <Badge key={c} variant="warning">{rotuloCondicao(c)}</Badge>)}</div>
      <p className="text-xs">Exercício que cruzar um destes avisa antes de entrar no programa. A decisão é sua.</p>
    </div>
  );

  if (variante === 'caso') {
    return (
      <div className="flex flex-col gap-4" data-contract="fisio-perfil-caso">
        <section className={CARTAO}>
          <div className="flex items-center justify-between gap-2">
            <h3 className={ROTULO}>Caso clínico</h3>
            {editar}
          </div>
          <div className="flex flex-col gap-1">
            <p className="text-sm font-medium">Queixa principal</p>
            <p className="whitespace-pre-line rounded-lg border border-border bg-muted/40 p-3 text-sm leading-relaxed">{paciente.main_complaint || 'Não registrada. Use "Editar" ou importe da avaliação.'}</p>
          </div>
        </section>
        <section className={CARTAO}>
          <h3 className={ROTULO}>Objetivos e contexto</h3>
          {paciente.goals.length > 0 ? (
            <ul className="flex flex-wrap gap-1.5">
              {paciente.goals.map((g) => <li key={g} className="rounded-md bg-info-soft px-2 py-1 text-xs text-info-fg">{g}</li>)}
            </ul>
          ) : (
            <p className="text-sm text-muted-foreground">Nenhum objetivo escrito.</p>
          )}
          <dl className="grid grid-cols-2 gap-3 text-sm">
            <div><dt className="text-xs text-muted-foreground">Frequência</dt><dd className="font-mono tabular-nums">{paciente.sessions_per_week}× semana</dd></div>
            <div><dt className="text-xs text-muted-foreground">Programa em casa</dt><dd>pelo portal</dd></div>
          </dl>
        </section>
        {marcadores}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-2 text-sm" data-contract="fisio-perfil-compacto">
      <dl className="flex flex-col gap-2">
        <div><dt className="text-xs text-muted-foreground">Queixa principal</dt><dd>{paciente.main_complaint || '—'}</dd></div>
        <div><dt className="text-xs text-muted-foreground">Objetivos</dt><dd>{paciente.goals.join('; ') || '—'}</dd></div>
        <div><dt className="text-xs text-muted-foreground">Frequência</dt><dd className="font-mono tabular-nums">{paciente.sessions_per_week}× semana</dd></div>
      </dl>
      {paciente.condition_flags.length > 0 && <div className="flex flex-wrap gap-1">{paciente.condition_flags.map((c) => <Badge key={c} variant="warning">{rotuloCondicao(c)}</Badge>)}</div>}
      {editar && <div>{editar}</div>}
    </div>
  );
}

export function NovoRegistro({ pacienteId, ficha, crefito, corrigindo, onPronto, cif, sessaoAberta }: { pacienteId: number; ficha?: FichaDoPaciente; crefito: string | null; corrigindo: Registro | null; onPronto: () => void; cif: CategoriaCif[]; sessaoAberta?: string | null }) {
  const [tipo, setTipo] = useState<'avaliacao' | 'evolucao'>('evolucao');
  const kind = corrigindo ? 'adendo' : tipo;
  const campos = corrigindo ? [['texto', 'Correção'] as [string, string]] : tipo === 'avaliacao' ? CAMPOS_AVALIACAO : CAMPOS_EVOLUCAO;
  const form = useForm<{ body: Record<string, string> }>({ body: {} });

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
  if (!corrigindo && tipo === 'avaliacao') return <AvaliacaoEstruturada pacienteId={pacienteId} ficha={ficha} crefito={crefito} cif={cif} sessaoAberta={sessaoAberta} onPronto={onPronto} onEvolucao={() => setTipo('evolucao')} />;

  return (
    <form onSubmit={assinar} className="flex flex-col gap-3 rounded-lg border border-border p-4">
      {corrigindo ? (
        <p className="text-sm">Adendo ao registro de {dataHora(corrigindo.signed_at)}. O original não muda.</p>
      ) : (
        <Segmented aria-label="Tipo de registro" className="self-start" value={tipo}
          onValueChange={(v) => setTipo(v === 'avaliacao' ? 'avaliacao' : 'evolucao')}
          options={(['evolucao', 'avaliacao'] as const).map((t) => ({ value: t, label: TIPO[t] }))} />
      )}
      {campos.map(([chave, rotulo]) => (
        <div key={chave} className="flex flex-col gap-1.5">
          <Label htmlFor={`reg-${chave}`}>{rotulo}</Label>
          <Textarea id={`reg-${chave}`} rows={2} value={form.data.body[chave] ?? ''} onChange={(e) => form.setData('body', { ...form.data.body, [chave]: e.target.value })} />
          <FieldError>{erros[`body.${chave}`]}</FieldError>
        </div>
      ))}
      <QuemAssina crefito={crefito} erro={erros.crefito ?? erros.amends_id} />
      <p className="text-xs text-muted-foreground">Ao assinar, data, hora e seu usuário são gravados pelo sistema. Registro assinado não se edita.{!corrigindo && sessaoAberta ? ` A sessão das ${sessaoAberta} é concluída junto.` : ''}</p>
      <div className="flex gap-2">
        <Button type="submit" disabled={form.processing}>Assinar registro</Button>
        <Button type="button" variant="ghost" onClick={onPronto}>Cancelar</Button>
      </div>
    </form>
  );
}

export function LinhaDoTempo({ registros, podeEditar, onCorrigir }: { registros: Registro[]; podeEditar: boolean; onCorrigir: (r: Registro) => void }) {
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
              <div key={k}><dt className="inline text-muted-foreground">{ROTULO_CAMPO[k] ?? k}: </dt><dd className="inline whitespace-pre-line">{texto(v, k)}</dd></div>
            ))}
          </dl>
        </li>
      ))}
    </ol>
  );
}

const iniciais = (nome: string | null) =>
  (nome ?? 'P').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]?.toUpperCase()).join('');

export default function PacienteShow({ aba, paciente, condicoes, pode_editar, crefito_perfil, prontuario, sessao_aberta, instrumentos, questionarios, profissionais, transferencias, evolucao, serie_dor, programa, exercicios, protocolos, laudos_bps, laudo_bps_dominios, opcoes_sociais, dados_sociais, documento_tipos, documentos, medicamentos, transcricao_ia, coluna, kit_fibromialgia, progressao, cif_catalogo, documento_clinica_opcoes, documentos_clinica, modelos_documento, sessoes_realizadas, sugestoes_documento, dossie }: Props) {
  const [corrigindo, setCorrigindo] = useState<Registro | null>(null);
  // O formulário do prontuário abre no botão (como "Ditar evolução" no protótipo) ou ao corrigir.
  const [registrando, setRegistrando] = useState(false);
  // A aba vem da rota (/fisio/pacientes/{id}/programa…). "Pacote e cobrança" é outra página
  // (Pacientes/Pacote.tsx), com o mesmo header.
  const ativa: AbaPaciente = aba ?? 'evolucao';
  const editavel = pode_editar && !paciente.bloqueado;
  const comColuna = ativa === 'evolucao' || ativa === 'programa';

  return (
    <div data-screen-label="Fisio · Ficha do paciente">
      <FisioPacienteHeader
        paciente={paciente}
        ativa={ativa}
        subtitle={paciente.bloqueado ? 'Bloqueado — prontuário guardado' : paciente.main_complaint ? <span className="line-clamp-1" title={paciente.main_complaint}>{paciente.main_complaint}</span> : undefined}
        actions={
          <div className="flex max-w-full flex-wrap justify-end gap-1.5">
            {editavel && <Button variant="outline" asChild><Link href={`/fisio/agenda?paciente=${paciente.id}`}>Agendar</Link></Button>}
            {dossie && <Button variant="outline" asChild data-contract="fisio-ficha-dossie"><Link href={`/linha-cuidado/pacientes/${paciente.id}`}>Dossiê</Link></Button>}
            <ExportarProntuarioPdf pacienteId={paciente.id} />
            {/* Ação primária de cada aba, como no protótipo: Evolução → ajustar o programa; Programa → enviar ao paciente. */}
            {ativa === 'evolucao' && editavel && (
              <Button asChild data-contract="fisio-ficha-ajustar-programa"><Link href={`/fisio/pacientes/${paciente.id}/programa`}>Ajustar programa</Link></Button>
            )}
            {ativa === 'programa' && editavel && (
              <Deferred data={['programa', 'exercicios', 'protocolos']} fallback={<Skeleton className="h-9 w-40" />}>
                {programa ? <EnviarPrograma programaId={programa.id} layout="cabecalho" /> : <span />}
              </Deferred>
            )}
          </div>
        }
      />
      <div className="grid gap-4 p-4 lg:p-6 xl:grid-cols-[minmax(0,1fr)_320px]">
        <div className="flex min-w-0 flex-col gap-4" data-contract={`fisio-ficha-aba-${ativa}`}>
          {ativa === 'evolucao' && (
            <>
              <Deferred data={['evolucao', 'serie_dor']} fallback={<Skeleton className="h-64 w-full rounded-lg" />}>
                {evolucao ? <EvolucaoPaciente evolucao={evolucao} serieDor={serie_dor ?? []} coluna={coluna ?? null} /> : <span />}
              </Deferred>
              <section className={CARTAO}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <h2 className={ROTULO}>Prontuário</h2>
                  {editavel && !registrando && !corrigindo && (
                    <Button size="sm" variant="outline" onClick={() => setRegistrando(true)} data-contract="fisio-prontuario-novo">Registrar evolução</Button>
                  )}
                </div>
                {editavel && (registrando || corrigindo) && (
                  <NovoRegistro key={corrigindo?.id ?? 'novo'} pacienteId={paciente.id} ficha={{ queixa: paciente.main_complaint, objetivos: paciente.goals }} crefito={crefito_perfil ?? null} corrigindo={corrigindo} cif={cif_catalogo ?? []} sessaoAberta={sessao_aberta} onPronto={() => { setCorrigindo(null); setRegistrando(false); }} />
                )}
                <Deferred data="prontuario" fallback={<Skeleton className="h-40 w-full" />}>
                  <LinhaDoTempo registros={prontuario ?? []} podeEditar={editavel} onCorrigir={setCorrigindo} />
                </Deferred>
              </section>
            </>
          )}

          {ativa === 'programa' && (
            <>
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className={ROTULO}>Prescrição</h2>
                <p className="text-sm text-muted-foreground">Comece pelo protocolo-modelo e ajuste a dose. A conduta é sua.</p>
              </div>
              <Deferred data="progressao" fallback={<Skeleton className="h-24 w-full rounded-lg" />}>
                {progressao ? <ProgressaoSugerida pacienteId={paciente.id} progressao={progressao} podeDecidir={editavel} /> : <span />}
              </Deferred>
              <div className="grid gap-4 lg:grid-cols-[minmax(0,300px)_minmax(0,1fr)]">
                <Perfil paciente={paciente} condicoes={condicoes} podeEditar={pode_editar} variante="caso" />
                <Deferred data={['programa', 'exercicios', 'protocolos']} fallback={<Skeleton className="h-96 w-full rounded-lg" />}>
                  <EditorPrograma
                    pacienteId={paciente.id}
                    podeEditar={editavel}
                    programa={programa ?? null}
                    exercicios={exercicios ?? []}
                    protocolos={protocolos ?? []}
                  />
                </Deferred>
              </div>
            </>
          )}

          {ativa === 'avaliacao' && (
            <>
              <Card>
                <CardContent className="flex flex-col gap-4 p-4">
                  <Deferred data="kit_fibromialgia" fallback={<Skeleton className="h-32 w-full" />}>
                    <KitFibromialgia kit={kit_fibromialgia ?? []} />
                  </Deferred>
                </CardContent>
              </Card>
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
              {documento_clinica_opcoes && (
                <Card>
                  <CardContent className="flex flex-col gap-4 p-4">
                    <h2 className="text-base font-semibold">Documentos da clínica</h2>
                    <Deferred data={['documentos_clinica', 'modelos_documento', 'sessoes_realizadas', 'sugestoes_documento']} fallback={<Skeleton className="h-24 w-full" />}>
                      <DocumentosDaClinica pacienteId={paciente.id} crefitoDoPerfil={crefito_perfil ?? ''} opcoes={documento_clinica_opcoes} documentos={documentos_clinica ?? []}
                        sessoes={sessoes_realizadas ?? []} modelos={modelos_documento ?? []} sugestoes={sugestoes_documento} podeEditar={editavel} />
                    </Deferred>
                  </CardContent>
                </Card>
              )}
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

        {/* Coluna do paciente: quem é, quem cuida dele e como ele entra no app — em todas as abas (US-FISIO-070).
            Nas abas Evolução e Programa, também avaliação, diário, pacote e histórico (US-FISIO-073). */}
        <aside className="flex flex-col self-start overflow-hidden rounded-lg border border-border bg-card" data-contract="fisio-ficha-coluna">
          <SecaoColuna titulo="Paciente" contrato="fisio-coluna-paciente">
            <div className="flex items-center gap-3">
              <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary" aria-hidden>{iniciais(paciente.nome)}</span>
              <div className="min-w-0">
                <p className="truncate text-sm font-medium">{paciente.nome ?? 'Paciente'}</p>
                {paciente.telefone && <p className="font-mono text-xs tabular-nums text-muted-foreground">{paciente.telefone}</p>}
              </div>
            </div>
            {paciente.bloqueado && <Badge variant="outline">Bloqueado — prontuário guardado</Badge>}
            {paciente.telefone && (
              <div className="flex gap-2">
                <Button size="sm" variant="outline" asChild><a href={`tel:${paciente.telefone.replace(/[^\d+]/g, '')}`}>Ligar</a></Button>
              </div>
            )}
          </SecaoColuna>
          {comColuna && (
            <Deferred data="coluna" fallback={<div className="flex flex-col gap-2 p-4"><Skeleton className="h-4 w-24" /><Skeleton className="h-16 w-full" /></div>}>
              {coluna ? (
                <>
                  {ativa === 'evolucao' ? <DiarioColuna diario={coluna.diario} /> : <AvaliacaoColuna coluna={coluna} />}
                  <FinanceiroColuna pacote={coluna.pacote} pacienteId={paciente.id} />
                  <HistoricoColuna historico={coluna.historico} />
                </>
              ) : <span />}
            </Deferred>
          )}
          {/* Perfil clínico depois do diário, pacote e histórico: na Evolução o protótipo abre a coluna pelo diário. */}
          {ativa !== 'programa' && (
            <SecaoColuna titulo="Perfil clínico">
              <Perfil paciente={paciente} condicoes={condicoes} podeEditar={pode_editar} variante="compacto" />
            </SecaoColuna>
          )}
          <SecaoColuna titulo="Responsável e acesso">
            <ResponsavelPaciente pacienteId={paciente.id} responsavel={paciente.responsavel} podeTransferir={editavel} profissionais={profissionais} transferencias={transferencias} />
            <LinkPortal pacienteId={paciente.id} podeGerar={editavel} />
          </SecaoColuna>
        </aside>
      </div>
    </div>
  );
}

PacienteShow.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
