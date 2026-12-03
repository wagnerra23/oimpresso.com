// @memcofre
//   tela: /clinica-plataforma/indicacoes
//   module: Clinica
//   stories: US-CLIN-006 (UC-CLIIND-01..02) · PR C4 (C4-13) · PR U2 (abas da plataforma)
//   permissao: superadmin (administrador do sistema)
//
// Painel da plataforma: convites, aceites e clínicas ativas — só números. Nenhum nome de paciente,
// de profissional ou de clínica, e nenhum dado clínico (o servidor só manda contagens).
import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import AbasDaPlataforma from '@/Components/shared/AbasDaPlataforma';

interface Resumo {
  convites: { enviados: number; aceitos: number; vencidos: number; abertos: number; taxa_aceite: number };
  clinicas: { total: number; ativas_30d: number; por_convite: number; pelo_site: number };
  compartilhamentos: { vigentes: number; revogados: number };
  interesse: Record<string, number>;
  semanas: { semana: string; convites: number; aceites: number }[];
}

function Numero({ rotulo, valor }: { rotulo: string; valor: number | string }) {
  return (
    <div className="rounded-lg border border-border p-4">
      <p className="text-base text-muted-foreground">{rotulo}</p>
      <p className="font-mono text-2xl tabular-nums">{valor}</p>
    </div>
  );
}

export default function PlataformaIndicacoes({ resumo }: { resumo: Resumo }) {
  return (
    <div data-screen-label="Plataforma · Indicações">
      <PageHeader title="Indicações" below={<AbasDaPlataforma ativa="indicacoes" />} />
      <Stack gap={4} className="p-4" data-u2-corpo="">
        <p className="text-base text-muted-foreground">Convites dos pacientes, aceites e clínicas — só números.</p>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4" data-contract="numeros">
          <Numero rotulo="Convites enviados" valor={resumo.convites.enviados} />
          <Numero rotulo="Aceitos" valor={`${resumo.convites.aceitos} (${resumo.convites.taxa_aceite}%)`} />
          <Numero rotulo="Clínicas" valor={resumo.clinicas.total} />
          <Numero rotulo="Clínicas ativas (30 dias)" valor={resumo.clinicas.ativas_30d} />
          <Numero rotulo="Convites em aberto" valor={resumo.convites.abertos} />
          <Numero rotulo="Convites vencidos" valor={resumo.convites.vencidos} />
          <Numero rotulo="Autorizações vigentes" valor={resumo.compartilhamentos.vigentes} />
          <Numero rotulo="Interesse no plano de gestão" valor={resumo.interesse.gestao ?? 0} />
        </div>
        <table className="w-full max-w-xl text-base" data-contract="semanas">
          <caption className="text-left font-semibold">Últimas 8 semanas</caption>
          <thead><tr><th scope="col" className="text-left">Semana de</th><th scope="col" className="text-right">Convites</th><th scope="col" className="text-right">Aceites</th></tr></thead>
          <tbody>
            {resumo.semanas.map((s) => (
              <tr key={s.semana}><td>{s.semana.split('-').reverse().join('/')}</td><td className="text-right font-mono tabular-nums">{s.convites}</td><td className="text-right font-mono tabular-nums">{s.aceites}</td></tr>
            ))}
          </tbody>
        </table>
        <p className="text-base text-muted-foreground">Clínicas por convite: {resumo.clinicas.por_convite} · pelo site: {resumo.clinicas.pelo_site}</p>
      </Stack>
    </div>
  );
}

PlataformaIndicacoes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;