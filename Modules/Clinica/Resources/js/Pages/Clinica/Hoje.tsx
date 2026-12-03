// @memcofre
//   tela: /clinica
//   module: Clinica
//   stories: US-CLIN-002 (UC-CLINHOJE-01..04) · PR C4 (C4-07, C4-09, C4-10)
//   permissao: clinica.acesso + clinica.pacientes.ver; o resto muda pelo nível
//
// "Hoje" da clínica: pacientes (indicados pela associação e atendidos), registros do supervisionado
// esperando aceite e o plano. Celular primeiro (uma coluna, alvos de 44 px). A Recepção vê só nomes:
// o servidor nem manda dado clínico, e a ficha do paciente devolve 403 por URL.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Check, ChevronRight, Sparkles, UserRound } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { chamar, dataBr, mensagemDeErro } from './_components/api';

interface Paciente { id: number; nome: string; indicado: boolean; compartilha_comigo: boolean }
interface Pendente { id: number; contact_id: number; atendido_em: string; paciente: string; autor: string }
interface Recurso { chave: string; titulo: string; ganho: string }
interface Props {
  clinica: { nome: string; plano: string };
  nivel: string | null;
  rotulo_nivel: string;
  pacientes: Paciente[];
  pendentes: Pendente[];
  pode: { clinico: boolean; agenda: boolean; equipe: boolean; plano: boolean };
  planos: { gratis: { nome: string; resumo: string }; pagos: { chave: string; nome: string; recursos: Recurso[] }[] };
}

export default function ClinicaHoje({ clinica, rotulo_nivel, pacientes, pendentes, pode, planos }: Props) {
  const [erro, setErro] = useState<string | null>(null);
  const aceitar = async (id: number) => {
    const r = await chamar('POST', `/clinica/atendimentos/${id}/aceitar`);
    if (!r.ok) return setErro(mensagemDeErro(r.json));
    router.reload({ only: ['pendentes'] });
  };

  return (
    <div data-screen-label="Clínica · Hoje">
      <PageHeader title="Hoje" subtitle={`${clinica.nome} · ${rotulo_nivel} · plano ${planos.gratis.nome}`} />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4">
        {erro && <p role="alert" className="rounded-lg border border-border bg-muted p-3 text-sm">{erro}</p>}

        {pendentes.length > 0 && (
          <section aria-labelledby="h-pend" data-contract="pendentes" className="rounded-xl border border-border p-4">
            <h2 id="h-pend" className="text-base font-semibold">Registros esperando o seu aceite</h2>
            <p className="text-sm text-muted-foreground">Registro do supervisionado só vale depois do seu aceite.</p>
            <ul className="mt-3 flex flex-col gap-2">
              {pendentes.map((p) => (
                <li key={p.id} className="flex min-h-11 items-center justify-between gap-2">
                  <Link href={`/clinica/pacientes/${p.contact_id}`} className="text-base underline-offset-4 hover:underline">
                    {p.paciente} · {dataBr(p.atendido_em)} · {p.autor}
                  </Link>
                  <Button size="sm" onClick={() => aceitar(p.id)}><Check className="size-4" aria-hidden="true" /> Aceitar</Button>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section aria-labelledby="h-pac" data-contract="pacientes">
          <h2 id="h-pac" className="text-base font-semibold">Pacientes</h2>
          {pacientes.length === 0 ? (
            <p className="mt-2 rounded-lg border border-border p-4 text-base text-muted-foreground">
              Ainda sem pacientes. Quando um paciente indicar você pela associação, ele aparece aqui.
            </p>
          ) : (
            <ul className="mt-2 flex flex-col divide-y divide-border rounded-xl border border-border">
              {pacientes.map((p) => {
                const conteudo = (
                  <>
                    <span className="flex items-center gap-2 text-base">
                      <UserRound className="size-4 text-muted-foreground" aria-hidden="true" /> {p.nome}
                      {p.indicado && <span className="text-xs text-muted-foreground">indicado pelo paciente</span>}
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

        <section aria-labelledby="h-plano" data-contract="plano" className="rounded-xl border border-border p-4">
          <h2 id="h-plano" className="text-base font-semibold">Plano {planos.gratis.nome}</h2>
          <p className="text-sm text-muted-foreground">{planos.gratis.resumo}</p>
          {planos.pagos.map((p) => (
            <div key={p.chave} className="mt-3">
              <p className="flex items-center gap-2 text-sm font-medium"><Sparkles className="size-4" aria-hidden="true" /> {p.nome} · em breve</p>
              <ul className="mt-1 flex flex-wrap gap-2">
                {p.recursos.filter(() => pode.agenda || pode.plano).map((r) => (
                  <li key={r.chave}><Link href={`/clinica/${r.chave}`} className="inline-flex min-h-11 items-center rounded-lg border border-border px-3 text-sm">{r.titulo}</Link></li>
                ))}
              </ul>
            </div>
          ))}
          {pode.equipe && <p className="mt-3"><Link href="/clinica/equipe" className="text-sm underline underline-offset-4">Equipe e níveis de acesso</Link></p>}
        </section>
      </Stack>
    </div>
  );
}

ClinicaHoje.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;