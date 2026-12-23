// SellReturn/PorCausa/Index — relatório das devoluções de venda por causa (/vendas/devolucoes/por-causa).
// Só leitura: período × causa (Produção, Arte, Comercial, Transporte, Cliente), com quantas
// ocorrências e o valor de cada causa. Separa as efetivadas das que aguardam recebimento e, quando o
// período passa de um mês, mostra mês a mês. A causa é a mesma da aba Rastro da gaveta
// (RazaoDaDevolucao::partesPorOcorrencia); as somas são do servidor (RelatorioDevolucaoPorCausa).
// Acesso: botão "Por causa" no cabeçalho da lista de devoluções.
// Refs: Index.charter.md · Index.casos.md (UC-DVCAU-*) · RUNBOOK-devolucoes-por-causa · ADR 0465 · ADR 0093

import { useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { fmtBRL } from '../Ocorrencias/_components/ocorrencia';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade DevolucaoPorCausaController@index + RelatorioDevolucaoPorCausa::gerar
// ──────────────────────────────────────────────────────────────
interface Somas {
  ocorrencias: number;
  devolvido: number;
  abatido: number;
  valor: number;
  retrabalho: number;
}

interface LinhaCausa extends Somas {
  causa: string;
  rotulo: string;
}

interface Grupo {
  grupo: 'efetivadas' | 'aguardando';
  rotulo: string;
  linhas: LinhaCausa[];
  total: Somas;
}

interface Mes {
  mes: string;
  por_causa: Record<string, { ocorrencias: number; valor: number }>;
  total: { ocorrencias: number; valor: number };
}

interface Relatorio {
  periodo: { inicio: string; fim: string };
  causas: { causa: string; rotulo: string }[];
  grupos: Grupo[];
  meses: Mes[];
}

interface Props {
  relatorio?: Relatorio;
  filtros: { inicio: string; fim: string; local: number | null; cortado: boolean };
  locais: { id: number; nome: string }[];
  so_as_minhas: boolean;
}

const NAV_VENDAS = [
  { label: 'Vendas', href: '/sells', inertia: true },
  { label: 'Caixa do dia', href: '/vendas/caixa', inertia: true },
  { label: 'Devoluções', href: '/vendas/devolucoes', inertia: true },
  { label: 'RMA', href: '/vendas/devolucoes/rma', inertia: true },
  { label: 'Por causa', href: '/vendas/devolucoes/por-causa', inertia: true },
];

const ROTA = '/vendas/devolucoes/por-causa';
const TODOS = 'todos';

const DICA_GRUPO: Record<Grupo['grupo'], string> = {
  efetivadas: 'Pela data em que a devolução foi efetivada: já entrou no estoque e no financeiro.',
  aguardando: 'Pela data do registro: valor previsto, a mercadoria ainda não chegou.',
};

const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
const nomeMes = (ym: string) => {
  const [a, m] = ym.split('-');
  return `${MESES[Number(m) - 1] ?? m}/${a}`;
};

const th = 'px-3 py-2 text-left text-xs font-semibold uppercase text-[var(--text-dim)]';
const thNum = `${th} text-right`;
const td = 'px-3 py-2';
const tdNum = 'px-3 py-2 text-right font-mono tabular-nums';

function TabelaDoGrupo({ grupo }: { grupo: Grupo }) {
  const vazio = grupo.total.ocorrencias === 0;
  const comCusto = grupo.grupo === 'efetivadas';
  return (
    <section aria-labelledby={`grupo-${grupo.grupo}`} data-contract={`grupo-${grupo.grupo}`}>
      <Stack gap={1}>
        <h2 id={`grupo-${grupo.grupo}`} className="text-sm font-semibold text-[var(--text)]">
          {grupo.rotulo} <span className="ml-1 font-mono text-xs text-[var(--text-dim)]">{grupo.total.ocorrencias}</span>
        </h2>
        <p className="text-xs text-[var(--text-dim)]">{DICA_GRUPO[grupo.grupo]}</p>
        {vazio ? (
          <p className="rounded-md border border-dashed border-[var(--border)] px-3 py-4 text-sm text-[var(--text-dim)]">
            {grupo.grupo === 'efetivadas' ? 'Nenhuma devolução efetivada no período.' : 'Nada aguardando recebimento no período.'}
          </p>
        ) : (
          <div className="overflow-x-auto rounded-md border border-[var(--border)]">
            <table className="w-full text-[13px]">
              <caption className="sr-only">{`${grupo.rotulo} por causa`}</caption>
              <thead className="border-b border-[var(--border)]">
                <tr>
                  <th scope="col" className={th}>
                    Causa
                  </th>
                  <th scope="col" className={thNum}>
                    Ocorrências
                  </th>
                  <th scope="col" className={thNum}>
                    Devolvido
                  </th>
                  <th scope="col" className={thNum}>
                    Abatido
                  </th>
                  <th scope="col" className={thNum} title="Devolvido + abatido: o que saiu do cliente">
                    Valor
                  </th>
                  {comCusto && (
                    <th scope="col" className={thNum} title="Custo das OS de retrabalho (garantia ou refação)">
                      Retrabalho (OS)
                    </th>
                  )}
                </tr>
              </thead>
              <tbody>
                {grupo.linhas.map((l) => (
                  <tr
                    key={l.causa}
                    data-causa={l.causa}
                    className={`border-b border-[var(--border)] ${l.ocorrencias === 0 ? 'text-[var(--text-dim)]' : ''}`}
                  >
                    <th scope="row" className={`${td} text-left font-medium`}>
                      {l.rotulo}
                    </th>
                    <td className={tdNum}>{l.ocorrencias}</td>
                    <td className={tdNum}>{fmtBRL(l.devolvido)}</td>
                    <td className={tdNum}>{fmtBRL(l.abatido)}</td>
                    <td className={`${tdNum} font-semibold`}>{fmtBRL(l.valor)}</td>
                    {comCusto && <td className={tdNum}>{fmtBRL(l.retrabalho)}</td>}
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr className="font-semibold" data-contract={`total-${grupo.grupo}`}>
                  <th scope="row" className={`${td} text-left`}>
                    Total
                  </th>
                  <td className={tdNum}>{grupo.total.ocorrencias}</td>
                  <td className={tdNum}>{fmtBRL(grupo.total.devolvido)}</td>
                  <td className={tdNum}>{fmtBRL(grupo.total.abatido)}</td>
                  <td className={tdNum}>{fmtBRL(grupo.total.valor)}</td>
                  {comCusto && <td className={tdNum}>{fmtBRL(grupo.total.retrabalho)}</td>}
                </tr>
              </tfoot>
            </table>
          </div>
        )}
      </Stack>
    </section>
  );
}

function MesAMes({ relatorio }: { relatorio: Relatorio }) {
  return (
    <section aria-labelledby="mes-a-mes" data-contract="mes-a-mes">
      <Stack gap={1}>
        <h2 id="mes-a-mes" className="text-sm font-semibold text-[var(--text)]">
          Mês a mês (efetivadas)
        </h2>
        <p className="text-xs text-[var(--text-dim)]">Valor de cada causa no mês; entre parênteses, quantas devoluções.</p>
        <div className="overflow-x-auto rounded-md border border-[var(--border)]">
          <table className="w-full text-[13px]">
            <caption className="sr-only">Devoluções efetivadas por mês e por causa</caption>
            <thead className="border-b border-[var(--border)]">
              <tr>
                <th scope="col" className={th}>
                  Mês
                </th>
                {relatorio.causas.map((c) => (
                  <th key={c.causa} scope="col" className={thNum}>
                    {c.rotulo}
                  </th>
                ))}
                <th scope="col" className={thNum}>
                  Total
                </th>
              </tr>
            </thead>
            <tbody>
              {relatorio.meses.map((m) => (
                <tr key={m.mes} data-mes={m.mes} className="border-b border-[var(--border)]">
                  <th scope="row" className={`${td} text-left font-medium`}>
                    {nomeMes(m.mes)}
                  </th>
                  {relatorio.causas.map((c) => {
                    const x = m.por_causa[c.causa] ?? { ocorrencias: 0, valor: 0 };
                    return (
                      <td key={c.causa} className={`${tdNum} ${x.ocorrencias === 0 ? 'text-[var(--text-dim)]' : ''}`}>
                        {fmtBRL(x.valor)} <span className="text-xs text-[var(--text-dim)]">({x.ocorrencias})</span>
                      </td>
                    );
                  })}
                  <td className={`${tdNum} font-semibold`}>
                    {fmtBRL(m.total.valor)} <span className="text-xs text-[var(--text-dim)]">({m.total.ocorrencias})</span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Stack>
    </section>
  );
}

function Carregando() {
  return (
    <Stack gap={2} aria-label="Carregando o relatório">
      {Array.from({ length: 6 }).map((_, i) => (
        <Skeleton key={i} className="h-9 w-full" />
      ))}
    </Stack>
  );
}

function Conteudo({ relatorio }: { relatorio?: Relatorio }) {
  if (!relatorio) return <Carregando />;
  return (
    <Stack gap={6}>
      {relatorio.grupos.map((g) => (
        <TabelaDoGrupo key={g.grupo} grupo={g} />
      ))}
      <p className="text-xs text-[var(--text-dim)]" data-contract="nota-contagem">
        Uma devolução com itens de causas diferentes conta em cada causa; o total conta cada devolução uma vez. Canceladas e
        rascunhos não entram.
      </p>
      {relatorio.meses.length > 1 && <MesAMes relatorio={relatorio} />}
    </Stack>
  );
}

const doisDigitos = (n: number) => String(n).padStart(2, '0');

export default function DevolucoesPorCausa({ relatorio, filtros, locais, so_as_minhas }: Props) {
  const [inicio, setInicio] = useState(filtros.inicio);
  const [fim, setFim] = useState(filtros.fim);
  const [local, setLocal] = useState(filtros.local ? String(filtros.local) : TODOS);

  const aplicar = (de: string, ate: string, onde: string) =>
    router.get(ROTA, { inicio: de || undefined, fim: ate || undefined, local: onde !== TODOS ? onde : undefined }, { preserveScroll: true });

  const esteMes = () => {
    const hoje = new Date();
    const ultimo = new Date(hoje.getFullYear(), hoje.getMonth() + 1, 0);
    const de = `${hoje.getFullYear()}-${doisDigitos(hoje.getMonth() + 1)}-01`;
    const ate = `${ultimo.getFullYear()}-${doisDigitos(ultimo.getMonth() + 1)}-${doisDigitos(ultimo.getDate())}`;
    setInicio(de);
    setFim(ate);
    aplicar(de, ate, local);
  };

  return (
    <>
      <Head title="Devoluções por causa" />

      <div data-contract="cabecalho">
        <PageHeader
          title="Devoluções por causa"
          subtitle={`${fmtData(filtros.inicio)} a ${fmtData(filtros.fim)} · de quem foi a causa de cada devolução`}
          subnav={<SubNav items={NAV_VENDAS} ariaLabel="Vendas e telas vinculadas" />}
          actions={
            <Button asChild variant="outline">
              <Link href="/vendas/devolucoes">Devoluções</Link>
            </Button>
          }
        />
      </div>

      <form
        className="mt-6"
        data-contract="filtros"
        onSubmit={(e) => {
          e.preventDefault();
          aplicar(inicio, fim, local);
        }}
      >
        <Inline wrap gap={3} align="end">
          <Stack gap={1}>
            <Label htmlFor="pc-inicio">De</Label>
            <Input id="pc-inicio" type="date" value={inicio} onChange={(e) => setInicio(e.target.value)} className="h-[32px] w-[160px]" />
          </Stack>
          <Stack gap={1}>
            <Label htmlFor="pc-fim">Até</Label>
            <Input id="pc-fim" type="date" value={fim} onChange={(e) => setFim(e.target.value)} className="h-[32px] w-[160px]" />
          </Stack>
          {locais.length > 1 && (
            <Stack gap={1} data-contract="filtro-local">
              <Label htmlFor="pc-local">Local</Label>
              <Select value={local} onValueChange={setLocal}>
                <SelectTrigger id="pc-local" className="h-[32px] w-[200px]" aria-label="Local da venda">
                  <SelectValue placeholder="Todos os locais" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={TODOS}>Todos os locais</SelectItem>
                  {locais.map((l) => (
                    <SelectItem key={l.id} value={String(l.id)}>
                      {l.nome}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Stack>
          )}
          <Button type="submit" size="sm">
            Ver
          </Button>
          <Button type="button" size="sm" variant="ghost" onClick={esteMes}>
            Este mês
          </Button>
        </Inline>
      </form>

      {(filtros.cortado || so_as_minhas) && (
        <Stack gap={1} className="mt-3 text-xs text-[var(--text-dim)]" data-contract="avisos">
          {filtros.cortado && <p role="status">O período foi limitado a 2 anos (o início foi ajustado).</p>}
          {so_as_minhas && <p>Mostrando só as devoluções que você registrou.</p>}
        </Stack>
      )}

      <div className="mt-6" data-contract="relatorio">
        <Deferred data="relatorio" fallback={<Carregando />}>
          <Conteudo relatorio={relatorio} />
        </Deferred>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
DevolucoesPorCausa.layout = (page: ReactNode) => (
  <AppShellV2 title="Devoluções por causa" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Devoluções', href: '/vendas/devolucoes' }, { label: 'Por causa' }]}>{page}</AppShellV2>
);
