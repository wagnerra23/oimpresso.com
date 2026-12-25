// @memcofre
//   tela: /clinica/pacientes/{id}
//   module: Clinica
//   stories: US-CLIN-003 (UC-CLIPAC-01..08) · PR C4 (C4-03, C4-04, C4-08, C4-09, C4-10, C4-11) · PR U2 (U2-05, U2-06, U2-07)
//   permissao: clinica.clinico.ver (Recepção: 403 por URL) · escrever: clinica.clinico.escrever + conselho conferido
//
// Ficha do paciente na clínica: o prontuário da clínica e, ao lado, só o que o paciente liberou para
// ESTE profissional (etapas do laudo, documentos, o que a equipe registrou), lido na hora. Nota
// privada só aparece para quem escreveu. Registro do supervisionado fica "esperando aceite".
// PR U2 (U2-05): o atendimento é registrado em até 3 telas (Hoje → paciente → registrar, na mesma
// tela) e o que se escreve fica salvo sozinho a cada pausa — fechou no meio, volta igual. O rascunho
// é cifrado e só o autor lê.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Check, Lock } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { chamar, dataBr, mensagemDeErro } from './_components/api';
import { BOTAO } from './_components/celular';

interface Atendimento { id: number; atendido_em: string; profissao: string; autor: string; evolucao: string; nota_privada: string | null; minha: boolean; situacao: 'valido' | 'pendente' }
interface Fhir { resourceType: string; id: string; status?: string; docStatus?: string; description?: string; executionPeriod?: { start?: string } | null; period?: { start?: string }; serviceType?: { text?: string }; reasonCode?: { text?: string }[] }
interface Compartilhado {
  compartilhamento: { id: number; permissoes: Record<string, boolean>; aceito_em: string } | null;
  secoes: { etapas: Fhir[] | null; documentos: Fhir[] | null; evolucao: Fhir[] | null };
}
interface Props {
  paciente: { id: number; nome: string };
  atendimentos: Atendimento[];
  compartilhado: Compartilhado | null;
  escrita: { pode: boolean; motivo: string | null; supervisionado: boolean; nota_privada: boolean };
  pode_aceitar: boolean;
  rascunho?: Rascunho | null;
  modelos?: { id: number; titulo: string; corpo: string }[];
  ia?: boolean;
  /** Trazido de outro sistema: só leitura. */
  historico?: { id: number; data: string; profissional: string | null; conselho: string | null; texto: string }[];
  /** Consultas por vídeo com o termo aceito. */
  videos?: { id: number; inicio: string; profissional: string | null; termo_versao: string | null; termo_aceito_em: string; entrou_em: string | null }[];
}

interface Rascunho { evolucao: string; nota_privada: string; salvo_em: string; versao?: string }

/** "2027-03-08 09:45:00" → "08/03/2027 às 09:45". */
const hora = (s: string) => `${dataBr(s)} às ${s.slice(11, 16)}`;

/** Espera uma pausa na digitação antes de salvar o rascunho. */
const PAUSA_MS = 1200;

const ROTULO_SECAO = { etapas: 'Etapas do laudo', documentos: 'Documentos', evolucao: 'O que a equipe registrou' } as const;

function Secao({ titulo, itens }: { titulo: string; itens: Fhir[] | null }) {
  return (
    <div className="rounded-lg border border-border p-3">
      <h3 className="font-semibold">{titulo}</h3>
      {itens === null ? (
        <p className="mt-1 flex items-center gap-1 text-muted-foreground"><Lock className="size-4" aria-hidden="true" /> O paciente não liberou.</p>
      ) : itens.length === 0 ? (
        <p className="mt-1 text-muted-foreground">Nada registrado ainda.</p>
      ) : (
        <ul className="mt-1 flex flex-col gap-1">
          {itens.map((r) => (
            <li key={r.id}>
              {r.resourceType === 'Encounter'
                ? `${dataBr(r.period?.start)} · ${r.reasonCode?.[0]?.text ?? r.serviceType?.text ?? ''}`
                : `${r.description ?? ''} · ${r.resourceType === 'Task' ? ({ completed: 'feita', 'in-progress': 'agora', requested: 'a fazer' } as Record<string, string>)[r.status ?? ''] ?? '' : r.docStatus === 'final' ? 'entregue' : 'falta'}`}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export default function ClinicaPaciente({ paciente, atendimentos: iniciais, compartilhado, escrita, pode_aceitar, rascunho = null, modelos = [], ia = false, historico = [], videos = [] }: Props) {
  const [atendimentos, setAtendimentos] = useState(iniciais);
  const [evolucao, setEvolucao] = useState(rascunho?.evolucao ?? '');
  const [nota, setNota] = useState(rascunho?.nota_privada ?? '');
  const [msg, setMsg] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [salvo, setSalvo] = useState<string | null>(rascunho ? `Rascunho de ${rascunho.salvo_em.slice(8, 10)}/${rascunho.salvo_em.slice(5, 7)} às ${rascunho.salvo_em.slice(11, 16)} recuperado.` : null);
  const tocado = useRef(false);
  // Versão do rascunho que esta janela conhece: outra janela com o mesmo paciente não é apagada em silêncio.
  const versao = useRef(rascunho?.versao ?? '');
  const [outro, setOutro] = useState<{ texto: string } | null>(null);
  const [anotacoes, setAnotacoes] = useState<string | null>(null);
  const [pensando, setPensando] = useState(false);
  const [deIa, setDeIa] = useState(false);
  const usarModelo = (corpo: string) => { tocado.current = true; setEvolucao((e) => (e.trim() === '' ? corpo : `${e.trimEnd()}\n\n${corpo}`)); };
  // A IA só organiza o que já está no campo. As anotações ficam guardadas para voltar atrás.
  const organizar = async () => {
    setPensando(true);
    const antes = evolucao;
    const r = await chamar<{ texto: string }>('POST', `/clinica/pacientes/${paciente.id}/rascunho-ia`, { anotacoes: antes });
    setPensando(false);
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    tocado.current = true;
    setAnotacoes(antes);
    setEvolucao(r.json.texto);
    setDeIa(true);
    setMsg(null);
  };

  // Rascunho salvo sozinho: cada pausa na digitação grava (PUT). Nada de "salvar rascunho".
  useEffect(() => {
    if (!escrita.pode || !tocado.current || outro) return;
    const t = window.setTimeout(async () => {
      const r = await chamar<{ salvo_em: string; versao: string; outro?: Rascunho | null }>('PUT', `/clinica/pacientes/${paciente.id}/rascunho`, { evolucao, nota_privada: nota || null, base: versao.current });
      if (r.status === 409) {
        versao.current = r.json.outro?.versao ?? '';
        setOutro({ texto: [r.json.outro?.evolucao, r.json.outro?.nota_privada].filter(Boolean).join('\n\n') });
        setSalvo(null);
        return;
      }
      if (r.ok) versao.current = r.json.versao;
      setSalvo(r.ok ? `Rascunho salvo às ${r.json.salvo_em}. Pode fechar e voltar depois.` : 'Não deu para salvar o rascunho agora. O texto continua aqui.');
    }, PAUSA_MS);
    return () => window.clearTimeout(t);
  }, [evolucao, nota, escrita.pode, paciente.id, outro]);

  const registrar = async (e: FormEvent) => {
    e.preventDefault();
    setEnviando(true);
    const r = await chamar<{ atendimentos: Atendimento[]; situacao: string }>('POST', `/clinica/pacientes/${paciente.id}/atendimentos`, { evolucao, nota_privada: nota || null });
    setEnviando(false);
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setAtendimentos(r.json.atendimentos);
    tocado.current = false;
    versao.current = '';
    setDeIa(false);
    setAnotacoes(null);
    setEvolucao('');
    setNota('');
    setSalvo(null);
    setMsg(r.json.situacao === 'pendente' ? 'Registro salvo. Ele vale depois do aceite do seu supervisor.' : 'Atendimento registrado.');
  };
  const aceitar = async (id: number) => {
    const r = await chamar('POST', `/clinica/atendimentos/${id}/aceitar`);
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setAtendimentos((l) => l.map((a) => (a.id === id ? { ...a, situacao: 'valido' } : a)));
  };

  return (
    <div data-screen-label="Clínica · Paciente">
      <PageHeader title={paciente.nome} subtitle="Prontuário da clínica" actions={<Link href="/clinica" className="inline-flex min-h-11 items-center gap-1 text-base"><ArrowLeft className="size-4" aria-hidden="true" /> Hoje</Link>} />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4 text-base" data-u2-corpo="">
        {msg && <p role="status" className="rounded-lg border border-border bg-muted p-3">{msg}</p>}

        {compartilhado && (
          <section aria-labelledby="h-lib" data-contract="liberado">
            <h2 id="h-lib" className="text-lg font-semibold">O que {paciente.nome.split(' ')[0]} liberou para você</h2>
            {compartilhado.compartilhamento === null ? (
              <p className="mt-1 text-muted-foreground">Nada: este paciente não autorizou você, ou revogou a autorização.</p>
            ) : (
              <div className="mt-2 grid gap-2">
                {(Object.keys(ROTULO_SECAO) as (keyof typeof ROTULO_SECAO)[]).map((s) => <Secao key={s} titulo={ROTULO_SECAO[s]} itens={compartilhado.secoes[s]} />)}
              </div>
            )}
          </section>
        )}

        <section aria-labelledby="h-novo" data-contract="novo-atendimento" className="rounded-lg border border-border p-4">
          <h2 id="h-novo" className="text-lg font-semibold">Novo atendimento</h2>
          {!escrita.pode ? (
            <p className="mt-1 text-muted-foreground">{escrita.motivo}</p>
          ) : (
            <form onSubmit={registrar} className="mt-2 flex flex-col gap-3">
              {escrita.supervisionado && <p className="text-muted-foreground">Você está supervisionado: o registro vale depois do aceite do supervisor.</p>}
              <div>
                <Label variant="shadcn" htmlFor="evolucao" className="text-base">Como foi o atendimento</Label>
                <Textarea id="evolucao" rows={5} className="text-base md:text-base" value={evolucao} aria-describedby="rascunho-estado"
                  onChange={(e) => { tocado.current = true; setEvolucao(e.target.value); }} />
              </div>
              {modelos.length > 0 && (
                <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Modelos de texto">
                  {modelos.map((m) => <Button key={m.id} type="button" variant="outline" size="sm" className="min-h-11" onClick={() => usarModelo(m.corpo)}>{m.titulo}</Button>)}
                </div>
              )}
              {ia && (
                <div className="flex flex-wrap items-center gap-2">
                  <Button type="button" variant="outline" className="min-h-11" disabled={pensando || evolucao.trim().length < 15} onClick={organizar}>{pensando ? 'Organizando…' : 'Organizar as anotações'}</Button>
                  {anotacoes !== null && <Button type="button" variant="ghost" className="min-h-11" onClick={() => { setEvolucao(anotacoes); setAnotacoes(null); setDeIa(false); }}>Voltar às minhas anotações</Button>}
                </div>
              )}
              {deIa && (
                <div role="status" className="rounded-md border border-border bg-muted p-3">
                  <p>Rascunho de IA. Leia, corrija e só então confirme.</p>
                  <Button type="button" size="sm" className="mt-2 min-h-11" onClick={() => setDeIa(false)}><Check className="size-4" aria-hidden="true" /> Revisei o texto</Button>
                </div>
              )}
              {escrita.nota_privada && (
                <div>
                  <Label variant="shadcn" htmlFor="nota" className="text-base">Nota privada (só você lê)</Label>
                  <Textarea id="nota" rows={3} className="text-base md:text-base" value={nota} onChange={(e) => { tocado.current = true; setNota(e.target.value); }} />
                </div>
              )}
              {outro && (
                <div role="alert" className="rounded-lg border border-border bg-muted p-3" data-contract="rascunho-outra-janela">
                  <p className="font-medium">Este paciente está aberto em outra janela. Nada foi apagado.</p>
                  {outro.texto ? <p className="mt-1 whitespace-pre-wrap">Lá está escrito: {outro.texto}</p> : <p className="mt-1">Lá o texto já foi registrado ou apagado.</p>}
                  <div className="mt-2 flex flex-wrap gap-2">
                    {outro.texto && <Button type="button" variant="outline" className={BOTAO} onClick={() => { setEvolucao((e) => `${outro.texto}\n\n${e}`.trim()); setOutro(null); }}>Juntar os dois</Button>}
                    <Button type="button" variant="outline" className={BOTAO} onClick={() => setOutro(null)}>Ficar com o texto daqui</Button>
                  </div>
                </div>
              )}
              <p id="rascunho-estado" role="status" className="min-h-6 text-muted-foreground" data-contract="rascunho-estado">{salvo ?? 'O que você escrever fica salvo sozinho.'}</p>
              <Button type="submit" disabled={enviando || deIa || evolucao.trim() === ''} className={BOTAO}>{enviando ? 'Salvando…' : 'Registrar atendimento'}</Button>
            </form>
          )}
        </section>

        <section aria-labelledby="h-hist" data-contract="atendimentos">
          <h2 id="h-hist" className="text-lg font-semibold">Atendimentos</h2>
          {atendimentos.length === 0 ? (
            <p className="mt-1 text-muted-foreground">Nenhum atendimento registrado nesta clínica ainda.</p>
          ) : (
            <ul className="mt-2 flex flex-col gap-2">
              {atendimentos.map((a) => (
                <li key={a.id} className="rounded-lg border border-border p-3">
                  <p className="text-muted-foreground">{dataBr(a.atendido_em)} · {a.profissao} · {a.autor}{a.situacao === 'pendente' && ' · esperando aceite'}</p>
                  <p className="mt-1 whitespace-pre-line text-base">{a.evolucao}</p>
                  {a.nota_privada && <p className="mt-2 whitespace-pre-line rounded-md bg-muted p-2"><Lock className="mr-1 inline size-4" aria-hidden="true" />{a.nota_privada}</p>}
                  {a.situacao === 'pendente' && pode_aceitar && !a.minha && (
                    <Button className={`mt-2 ${BOTAO}`} onClick={() => aceitar(a.id)}><Check className="size-4" aria-hidden="true" /> Aceitar registro</Button>
                  )}
                </li>
              ))}
            </ul>
          )}
        </section>

        {videos.length > 0 && (
          <section aria-labelledby="h-video" data-contract="videos">
            <h2 id="h-video" className="text-lg font-semibold">Consultas por vídeo</h2>
            <ul className="mt-2 flex flex-col gap-2">
              {videos.map((v) => (
                <li key={v.id} className="rounded-lg border border-border p-3">
                  <p>{hora(v.inicio)}{v.profissional && ` · ${v.profissional}`}</p>
                  <p className="text-muted-foreground">Termo {v.termo_versao} aceito em {hora(v.termo_aceito_em)}{v.entrou_em && ` · entrou na sala em ${hora(v.entrou_em)}`}</p>
                </li>
              ))}
            </ul>
          </section>
        )}

        {historico.length > 0 && (
          <section aria-labelledby="h-antigo" data-contract="historico-importado">
            <h2 id="h-antigo" className="text-lg font-semibold">Trazido de outro sistema</h2>
            <p className="mt-1 text-muted-foreground">Só leitura. A autoria é a que estava no sistema antigo.</p>
            <ul className="mt-2 flex flex-col gap-2">
              {historico.map((h) => (
                <li key={h.id} className="rounded-lg border border-border p-3">
                  <p className="text-muted-foreground">{[dataBr(h.data), h.profissional, h.conselho].filter(Boolean).join(' · ')}</p>
                  <p className="mt-1 whitespace-pre-line text-base">{h.texto}</p>
                </li>
              ))}
            </ul>
          </section>
        )}
      </Stack>
    </div>
  );
}

ClinicaPaciente.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;