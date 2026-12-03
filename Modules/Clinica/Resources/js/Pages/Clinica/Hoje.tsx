// @memcofre
//   tela: /clinica
//   module: Clinica
//   stories: US-CLIN-002 (UC-CLIHOJ-01..03, 05..09) · PR C4 (C4-07, C4-09, C4-10) · PR U2 (U2-01, U2-05, U2-06, U2-07)
//   permissao: clinica.acesso + clinica.pacientes.ver; o resto muda pelo nível
//
// "Hoje" da clínica: começa pelo que fazer agora (princípio 1). O que ficou pela metade, as consultas
// do dia, os registros do supervisionado esperando aceite, os pacientes e o plano. Celular primeiro
// (uma coluna, letra de 16 px, alvos de 44 px). A Recepção vê só nomes e horários: o servidor nem
// manda dado clínico, e a ficha do paciente devolve 403 por URL.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { CalendarPlus, Check, ChevronRight, PenLine, Sparkles, UserRound } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { chamar, dataBr, mensagemDeErro } from './_components/api';
import { BOTAO } from './_components/celular';

interface Paciente { id: number; nome: string; indicado: boolean; compartilha_comigo: boolean }
interface Pendente { id: number; contact_id: number; atendido_em: string; paciente: string; autor: string }
interface Recurso { chave: string; titulo: string; ganho: string }
interface Rascunho { contact_id: number; paciente: string; salvo_em: string }
interface Consulta { id: number; hora: string; situacao: string; paciente: string; profissional: string | null }
interface Props {
  clinica: { nome: string; plano: string };
  nivel: string | null;
  rotulo_nivel: string;
  pacientes: Paciente[];
  pendentes: Pendente[];
  pode: { clinico: boolean; agenda: boolean; financeiro: boolean; equipe: boolean; plano: boolean };
  planos: { gratis: { nome: string; resumo: string }; pagos: { chave: string; nome: string; recursos: Recurso[] }[] };
  rascunhos?: Rascunho[];
  consultas_hoje?: Consulta[];
}

const NA_TELA = 8;
// Cada recurso "em breve" abre só para quem tem a permissão dele (a mesma do PlanosController::RECURSOS):
// link que daria 403 não aparece, e sem nenhum recurso o título do plano pago também some.
const PODE_DO_RECURSO: Record<string, 'agenda' | 'financeiro'> = { agenda: 'agenda', lembretes: 'agenda', financeiro: 'financeiro', nfse: 'financeiro' };

export default function ClinicaHoje({ clinica, rotulo_nivel, pacientes, pendentes, pode, planos, rascunhos = [], consultas_hoje = [] }: Props) {
  const [erro, setErro] = useState<string | null>(null);
  const aceitar = async (id: number) => {
    const r = await chamar('POST', `/clinica/atendimentos/${id}/aceitar`);
    if (!r.ok) return setErro(mensagemDeErro(r.json));
    router.reload({ only: ['pendentes'] });
  };
  const marcadas = consultas_hoje.filter((c) => c.situacao === 'marcada');

  return (
    <div data-screen-label="Clínica · Hoje">
      <PageHeader title="Hoje" />
      <Stack gap={5} className="mx-auto w-full max-w-2xl p-4 text-base" data-u2-corpo="">
        <p className="text-base text-muted-foreground">{clinica.nome} · {rotulo_nivel} · plano {planos.gratis.nome}</p>
        {erro && <p role="alert" className="rounded-lg border border-border bg-muted p-3">{erro}</p>}

        {rascunhos.length > 0 && (
          <section aria-labelledby="h-metade" data-contract="pela-metade" className="rounded-lg border border-primary/40 bg-primary/5 p-4">
            <h2 id="h-metade" className="text-lg font-semibold">Ficou pela metade</h2>
            <p className="text-muted-foreground">O que você começou a escrever está guardado. Só você vê.</p>
            <ul className="mt-2 flex flex-col gap-1">
              {rascunhos.map((r) => (
                <li key={r.contact_id}>
                  <Link href={`/clinica/pacientes/${r.contact_id}`} className="flex min-h-11 items-center justify-between gap-2 rounded-md px-2 hover:bg-muted">
                    <span className="flex items-center gap-2"><PenLine className="size-4" aria-hidden="true" /> Continuar o atendimento de {r.paciente}</span>
                    <ChevronRight className="size-4" aria-hidden="true" />
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        )}

        {pode.agenda && (
          <section aria-labelledby="h-agenda" data-contract="consultas-hoje" className="rounded-lg border border-border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 id="h-agenda" className="text-lg font-semibold">Consultas de hoje</h2>
              <Button asChild className={BOTAO}><Link href="/clinica/consultas?novo=1"><CalendarPlus className="size-4" aria-hidden="true" /> Marcar consulta</Link></Button>
            </div>
            {marcadas.length === 0 ? (
              <p className="mt-2 text-muted-foreground">Nenhuma consulta marcada para hoje. Use “Marcar consulta” quando um paciente ligar.</p>
            ) : (
              <ul className="mt-2 flex flex-col divide-y divide-border">
                {marcadas.map((c) => (
                  <li key={c.id} className="flex min-h-11 items-center gap-3 py-1">
                    <span className="w-14 font-mono tabular-nums font-semibold">{c.hora}</span>
                    <span>{c.paciente}{c.profissional && <span className="text-muted-foreground"> · {c.profissional}</span>}</span>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        {pendentes.length > 0 && (
          <section aria-labelledby="h-pend" data-contract="pendentes" className="rounded-lg border border-border p-4">
            <h2 id="h-pend" className="text-lg font-semibold">Registros esperando o seu aceite</h2>
            <p className="text-muted-foreground">Registro do supervisionado só vale depois do seu aceite.</p>
            <ul className="mt-3 flex flex-col gap-2">
              {pendentes.map((p) => (
                <li key={p.id} className="flex min-h-11 flex-wrap items-center justify-between gap-2">
                  <Link href={`/clinica/pacientes/${p.contact_id}`} className="inline-flex min-h-11 items-center underline-offset-4 hover:underline">
                    {p.paciente} · {dataBr(p.atendido_em)} · {p.autor}
                  </Link>
                  <Button className={BOTAO} onClick={() => aceitar(p.id)}><Check className="size-4" aria-hidden="true" /> Aceitar</Button>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section aria-labelledby="h-pac" data-contract="pacientes">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 id="h-pac" className="text-lg font-semibold">Pacientes</h2>
            {pacientes.length > 0 && <Link href="/clinica/pacientes" className="inline-flex min-h-11 items-center text-primary underline-offset-4 hover:underline">Ver todos e buscar</Link>}
          </div>
          {pacientes.length === 0 ? (
            <div className="mt-2 rounded-lg border border-dashed border-border p-4" data-contract="pacientes-vazio">
              <p className="font-medium">Ainda sem pacientes.</p>
              <p className="text-muted-foreground">
                {pode.agenda
                  ? 'Marque a primeira consulta: o paciente entra na clínica junto. Quem for indicado pela associação também aparece aqui.'
                  : 'Quando um paciente indicar você pela associação ou a recepção marcar uma consulta, ele aparece aqui.'}
              </p>
              {pode.agenda && (
                <Button asChild className={`mt-3 ${BOTAO}`}><Link href="/clinica/consultas?novo=1"><CalendarPlus className="size-4" aria-hidden="true" /> Marcar a primeira consulta</Link></Button>
              )}
            </div>
          ) : (
            <ul className="mt-2 flex flex-col divide-y divide-border rounded-lg border border-border">
              {pacientes.slice(0, NA_TELA).map((p) => {
                const conteudo = (
                  <>
                    <span className="flex items-center gap-2">
                      <UserRound className="size-4 text-muted-foreground" aria-hidden="true" /> {p.nome}
                      {p.indicado && <span className="text-muted-foreground">· indicado</span>}
                    </span>
                    {pode.clinico && <ChevronRight className="size-4" aria-hidden="true" />}
                  </>
                );
                return (
                  <li key={p.id}>
                    {pode.clinico ? (
                      <Link href={`/clinica/pacientes/${p.id}`} className="flex min-h-12 items-center justify-between px-4">{conteudo}</Link>
                    ) : (
                      <div className="flex min-h-12 items-center justify-between px-4">{conteudo}</div>
                    )}
                  </li>
                );
              })}
            </ul>
          )}
        </section>

        <section aria-labelledby="h-plano" data-contract="plano" className="rounded-lg border border-border p-4">
          <h2 id="h-plano" className="text-lg font-semibold">Plano {planos.gratis.nome}</h2>
          <p className="text-muted-foreground">{planos.gratis.resumo}</p>
          {planos.pagos.map((p) => {
            const recursos = p.recursos.filter((r) => {
              const chave = PODE_DO_RECURSO[r.chave];
              return chave !== undefined && pode[chave];
            });
            if (recursos.length === 0) return null;
            return (
              <div key={p.chave} className="mt-3">
                <p className="flex items-center gap-2 font-medium"><Sparkles className="size-4" aria-hidden="true" /> {p.nome} · em breve</p>
                <ul className="mt-1 flex flex-wrap gap-2">
                  {recursos.map((r) => (
                    <li key={r.chave}><Link href={`/clinica/${r.chave}`} className="inline-flex min-h-11 items-center rounded-lg border border-border px-3">{r.titulo}</Link></li>
                  ))}
                </ul>
              </div>
            );
          })}
          {pode.equipe && <p className="mt-3"><Link href="/clinica/equipe" className="inline-flex min-h-11 items-center underline underline-offset-4">Equipe e níveis de acesso</Link></p>}
        </section>
      </Stack>
    </div>
  );
}

ClinicaHoje.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
