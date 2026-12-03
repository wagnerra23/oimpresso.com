// @memcofre
//   tela: /clinica/pacientes/{id}
//   module: Clinica
//   stories: US-CLIN-003 (UC-CLINPAC-01..06) · PR C4 (C4-03, C4-04, C4-08, C4-09, C4-10, C4-11)
//   permissao: clinica.clinico.ver (Recepção: 403 por URL) · escrever: clinica.clinico.escrever + conselho conferido
//
// Ficha do paciente na clínica: o prontuário da clínica e, ao lado, só o que o paciente liberou para
// ESTE profissional (etapas do laudo, documentos, o que a equipe registrou), lido na hora. Nota
// privada só aparece para quem escreveu. Registro do supervisionado fica "esperando aceite".
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Check, Lock } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { chamar, dataBr, mensagemDeErro } from './_components/api';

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
}

const ROTULO_SECAO = { etapas: 'Etapas do laudo', documentos: 'Documentos', evolucao: 'O que a equipe registrou' } as const;

function Secao({ titulo, itens }: { titulo: string; itens: Fhir[] | null }) {
  return (
    <div className="rounded-lg border border-border p-3">
      <h3 className="text-sm font-semibold">{titulo}</h3>
      {itens === null ? (
        <p className="mt-1 flex items-center gap-1 text-sm text-muted-foreground"><Lock className="size-3.5" aria-hidden="true" /> O paciente não liberou.</p>
      ) : itens.length === 0 ? (
        <p className="mt-1 text-sm text-muted-foreground">Nada registrado ainda.</p>
      ) : (
        <ul className="mt-1 flex flex-col gap-1 text-sm">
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

export default function ClinicaPaciente({ paciente, atendimentos: iniciais, compartilhado, escrita, pode_aceitar }: Props) {
  const [atendimentos, setAtendimentos] = useState(iniciais);
  const [evolucao, setEvolucao] = useState('');
  const [nota, setNota] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  const registrar = async (e: FormEvent) => {
    e.preventDefault();
    setEnviando(true);
    const r = await chamar<{ atendimentos: Atendimento[]; situacao: string }>('POST', `/clinica/pacientes/${paciente.id}/atendimentos`, { evolucao, nota_privada: nota || null });
    setEnviando(false);
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setAtendimentos(r.json.atendimentos);
    setEvolucao('');
    setNota('');
    setMsg(r.json.situacao === 'pendente' ? 'Registro salvo. Ele vale depois do aceite do seu supervisor.' : 'Atendimento registrado.');
  };
  const aceitar = async (id: number) => {
    const r = await chamar('POST', `/clinica/atendimentos/${id}/aceitar`);
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setAtendimentos((l) => l.map((a) => (a.id === id ? { ...a, situacao: 'valido' } : a)));
  };

  return (
    <div data-screen-label="Clínica · Paciente">
      <PageHeader title={paciente.nome} subtitle="Prontuário da clínica" actions={<Link href="/clinica" className="inline-flex min-h-11 items-center gap-1 text-sm"><ArrowLeft className="size-4" aria-hidden="true" /> Hoje</Link>} />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4">
        {msg && <p role="status" className="rounded-lg border border-border bg-muted p-3 text-sm">{msg}</p>}

        {compartilhado && (
          <section aria-labelledby="h-lib" data-contract="liberado">
            <h2 id="h-lib" className="text-base font-semibold">O que {paciente.nome.split(' ')[0]} liberou para você</h2>
            {compartilhado.compartilhamento === null ? (
              <p className="mt-1 text-sm text-muted-foreground">Nada: este paciente não autorizou você, ou revogou a autorização.</p>
            ) : (
              <div className="mt-2 grid gap-2">
                {(Object.keys(ROTULO_SECAO) as (keyof typeof ROTULO_SECAO)[]).map((s) => <Secao key={s} titulo={ROTULO_SECAO[s]} itens={compartilhado.secoes[s]} />)}
              </div>
            )}
          </section>
        )}

        <section aria-labelledby="h-novo" data-contract="novo-atendimento" className="rounded-lg border border-border p-4">
          <h2 id="h-novo" className="text-base font-semibold">Novo atendimento</h2>
          {!escrita.pode ? (
            <p className="mt-1 text-sm text-muted-foreground">{escrita.motivo}</p>
          ) : (
            <form onSubmit={registrar} className="mt-2 flex flex-col gap-3">
              {escrita.supervisionado && <p className="text-sm text-muted-foreground">Você está supervisionado: o registro vale depois do aceite do supervisor.</p>}
              <div>
                <Label htmlFor="evolucao">Como foi o atendimento</Label>
                <Textarea id="evolucao" rows={5} className="text-base" value={evolucao} onChange={(e) => setEvolucao(e.target.value)} />
              </div>
              {escrita.nota_privada && (
                <div>
                  <Label htmlFor="nota">Nota privada (só você lê)</Label>
                  <Textarea id="nota" rows={3} className="text-base" value={nota} onChange={(e) => setNota(e.target.value)} />
                </div>
              )}
              <Button type="submit" disabled={enviando || evolucao.trim() === ''} className="min-h-11">{enviando ? 'Salvando…' : 'Registrar atendimento'}</Button>
            </form>
          )}
        </section>

        <section aria-labelledby="h-hist" data-contract="atendimentos">
          <h2 id="h-hist" className="text-base font-semibold">Atendimentos</h2>
          {atendimentos.length === 0 ? (
            <p className="mt-1 text-sm text-muted-foreground">Nenhum atendimento registrado nesta clínica ainda.</p>
          ) : (
            <ul className="mt-2 flex flex-col gap-2">
              {atendimentos.map((a) => (
                <li key={a.id} className="rounded-lg border border-border p-3">
                  <p className="text-sm text-muted-foreground">{dataBr(a.atendido_em)} · {a.profissao} · {a.autor}{a.situacao === 'pendente' && ' · esperando aceite'}</p>
                  <p className="mt-1 whitespace-pre-line text-base">{a.evolucao}</p>
                  {a.nota_privada && <p className="mt-2 whitespace-pre-line rounded-md bg-muted p-2 text-sm"><Lock className="mr-1 inline size-3.5" aria-hidden="true" />{a.nota_privada}</p>}
                  {a.situacao === 'pendente' && pode_aceitar && !a.minha && (
                    <Button size="sm" className="mt-2 min-h-11" onClick={() => aceitar(a.id)}><Check className="size-4" aria-hidden="true" /> Aceitar registro</Button>
                  )}
                </li>
              ))}
            </ul>
          )}
        </section>
      </Stack>
    </div>
  );
}

ClinicaPaciente.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;