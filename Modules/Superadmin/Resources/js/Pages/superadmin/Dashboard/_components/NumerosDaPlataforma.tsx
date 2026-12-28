// Números de TODOS os clientes na Visão geral: empresas por tipo, uso das clínicas e empresas novas por
// semana. Vieram do hub /plataforma quando ele se juntou a esta tela ([W] 2026-12-22, US-SUPER-013).
// SÓ NÚMEROS: o servidor manda contagens; nenhum nome de paciente, nenhum dado clínico (ADR 0469).
import { Grid, Stack } from '@/Components/layout';

export interface ResumoDaPlataforma {
  empresas: { total: number; associacoes: number; clinicas: number; outras: number };
  associados: { ativos: number };
  clinicas: { atendimentos_30d: number; consultas_30d: number; convites_aceitos: number };
  semanas: { semana: string; empresas_novas: number }[];
}

const numero = (n: number) => new Intl.NumberFormat('pt-BR').format(n);
const dataBr = (iso: string) => iso.split('-').reverse().join('/');

function Numero({ rotulo, valor, href }: { rotulo: string; valor: number; href?: string }) {
  const corpo = (
    <>
      <span className="text-xs text-muted-foreground">{rotulo}</span>
      <span className="text-2xl font-semibold tabular-nums">{numero(valor)}</span>
    </>
  );
  return href ? (
    <a href={href} className="rounded-lg border border-border bg-card p-4 hover:border-primary">
      <Stack gap={1}>{corpo}</Stack>
    </a>
  ) : (
    <div className="rounded-lg border border-border bg-card p-4"><Stack gap={1}>{corpo}</Stack></div>
  );
}

export default function NumerosDaPlataforma({ resumo }: { resumo?: ResumoDaPlataforma }) {
  if (!resumo) return null;
  const maximo = Math.max(1, ...resumo.semanas.map((s) => s.empresas_novas));
  return (
      <Stack gap={6}>
        <section aria-labelledby="h-empresas">
          <Stack gap={3}>
            <h2 id="h-empresas" className="text-sm font-semibold">Clientes</h2>
            <Grid fit="xs" gap={3} data-contract="numeros-empresas">
              <Numero rotulo="Empresas" valor={resumo.empresas.total} href="/superadmin/business" />
              <Numero rotulo="Associações" valor={resumo.empresas.associacoes} href="/superadmin/business" />
              <Numero rotulo="Clínicas" valor={resumo.empresas.clinicas} href="/superadmin/business" />
              <Numero rotulo="Outras empresas" valor={resumo.empresas.outras} />
            </Grid>
          </Stack>
        </section>

        <section aria-labelledby="h-uso">
          <Stack gap={3}>
            <h2 id="h-uso" className="text-sm font-semibold">Uso</h2>
            <Grid fit="xs" gap={3} data-contract="numeros-uso">
              <Numero rotulo="Associados ativos" valor={resumo.associados.ativos} />
              <Numero rotulo="Atendimentos nas clínicas (30 dias)" valor={resumo.clinicas.atendimentos_30d} />
              <Numero rotulo="Consultas marcadas (30 dias)" valor={resumo.clinicas.consultas_30d} />
              <Numero rotulo="Profissionais que aceitaram convite" valor={resumo.clinicas.convites_aceitos} href="/clinica-plataforma/indicacoes" />
            </Grid>
          </Stack>
        </section>

        <section aria-labelledby="h-semanas">
          <Stack gap={3}>
            <h2 id="h-semanas" className="text-sm font-semibold">Empresas novas por semana</h2>
            <table className="w-full max-w-2xl text-sm" data-contract="semanas">
              <caption className="sr-only">Empresas novas nas últimas 8 semanas</caption>
              <thead>
                <tr className="text-left text-muted-foreground">
                  <th scope="col" className="py-2 font-medium">Semana de</th>
                  <th scope="col" className="py-2 font-medium">Empresas novas</th>
                </tr>
              </thead>
              <tbody>
                {resumo.semanas.map((s) => (
                  <tr key={s.semana} className="border-t border-border">
                    <td className="py-2">{dataBr(s.semana)}</td>
                    <td className="py-2">
                      <Stack gap={1}>
                        <span className="font-mono tabular-nums">{s.empresas_novas}</span>
                        <span aria-hidden="true" className="h-2 rounded-full bg-primary" style={{ width: `${Math.max(2, (s.empresas_novas / maximo) * 100)}%` }} />
                      </Stack>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Stack>
        </section>
        <p className="text-xs text-muted-foreground">
          Só números. Nome de paciente e dado clínico não chegam à plataforma: cada associação e cada clínica é dona do que é dela.
        </p>
      </Stack>
  );
}
