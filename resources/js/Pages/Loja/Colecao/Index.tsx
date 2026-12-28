// @memcofre
//   tela: /loja/colecao
//   casos: ./Index.casos.md (UC-VLOJ-163 a 169) · charter: ./Index.charter.md
//   permissao: stock_report.view (desempenho) · purchase.create (remanejar e recolher)
//   liga por empresa: chaves `colecao` e `remanejamento` (RegrasDaLoja)
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import SubNav from '@/Components/shared/SubNav';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack, Text } from '@/Components/layout';
import { CampoFiltro } from '../../Relatorios/_shared/CampoFiltro';
import { TransferenciasSugeridas } from '../_shared/TransferenciasSugeridas';
import type { TransferenciaSugerida } from '../_shared/transferencia';
import { Desempenho } from './_components/Desempenho';
import type { DadosDesempenho } from './_components/desempenho-dados';

type Aba = 'desempenho' | 'remanejar' | 'recolher';
interface Filtros { colecao: string; loja: number | null; destino: number | null; dias: number; giro: number; periodo: number }
interface Props {
  aba: Aba;
  abas: Aba[];
  filtros: Filtros;
  colecoes: string[];
  lojas: { id: number; nome: string }[];
  remarcarUrl: string | null;
  agora: string;
  dados?: DadosDesempenho | { transferencias: TransferenciaSugerida[] };
}

const TODAS = '__todas__';
const NOMES: Record<Aba, string> = { desempenho: 'Desempenho', remanejar: 'Remanejar entre lojas', recolher: 'Recolher a coleção' };

export default function LojaColecaoIndex({ aba, abas, filtros, colecoes, lojas, remarcarUrl, agora, dados }: Props) {
  const navegar = (mudanca: Partial<Filtros> & { aba?: Aba }) => {
    const { aba: nova, ...resto } = mudanca;
    const busca = Object.fromEntries(Object.entries({ aba: nova ?? aba, ...filtros, ...resto }).filter(([, v]) => v !== null && v !== ''));
    router.get('/loja/colecao', busca, { preserveState: true, preserveScroll: true, replace: true });
  };
  const seletor = (rotulo: string, valor: string, mudar: (v: string) => void, opcoes: { valor: string; nome: string }[], vazio: string) => (
    <CampoFiltro rotulo={rotulo}>
      <Select value={valor || TODAS} onValueChange={(v) => mudar(v === TODAS ? '' : v)}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODAS}>{vazio}</SafeSelectItem>
          {opcoes.map((o) => <SafeSelectItem key={o.valor} value={o.valor}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );
  const opcoesDeLoja = lojas.map((l) => ({ valor: String(l.id), nome: l.nome }));

  return (
    <>
      <Head title="Coleção nas lojas" />
      <div data-contract="cabecalho">
        <PageHeader title="Coleção nas lojas" subtitle="O que girou, o que encalhou e o que vale mandar de uma loja para a outra" />
      </div>
      <Stack gap={4} className="px-6 pt-4 pb-7">
        {abas.length > 1 && (
          <SubNav ariaLabel="Coleção nas lojas" value={aba} onChange={(v) => v !== aba && navegar({ aba: v as Aba })}
            items={abas.map((a) => ({ value: a, label: NOMES[a], testId: `aba-${a}` }))} />
        )}

        <Inline data-contract="filtros" wrap gap={3} align="end">
          {colecoes.length > 0 && seletor('Coleção', filtros.colecao, (v) => navegar({ colecao: v }), colecoes.map((c) => ({ valor: c, nome: c })), aba === 'recolher' ? 'Escolha a coleção' : 'Todas')}
          {aba === 'desempenho' && seletor('Loja', String(filtros.loja ?? ''), (v) => navegar({ loja: v ? Number(v) : null }), opcoesDeLoja, 'Todas')}
          {aba === 'desempenho' && <NumeroDoFiltro rotulo="Encalhada após (dias)" valor={filtros.dias} min={1} max={730} mudar={(dias) => navegar({ dias })} />}
          {aba === 'desempenho' && <NumeroDoFiltro rotulo="Com giro abaixo de (%)" valor={filtros.giro} min={0} max={100} mudar={(giro) => navegar({ giro })} />}
          {aba === 'remanejar' && <NumeroDoFiltro rotulo="Vendas dos últimos (dias)" valor={filtros.periodo} min={1} max={365} mudar={(periodo) => navegar({ periodo })} />}
          {aba === 'recolher' && seletor('Mandar para', String(filtros.destino ?? ''), (v) => navegar({ destino: v ? Number(v) : null }), opcoesDeLoja, 'Escolha a loja')}
        </Inline>

        {aba === 'remanejar' && (
          <Text size="sm" tone="muted">
            Regra: a loja que está sem um tamanho e vendeu esse tamanho nos últimos {filtros.periodo} dias precisa do que vendeu, menos o que já está a caminho.
            Quem manda é a loja com mais sobra, que é o saldo dela menos o que ela mesma vendeu no período. Peça reservada ou já em transferência não entra.
          </Text>
        )}
        {aba === 'recolher' && (
          <Text size="sm" tone="muted">
            Junta numa loja só o que sobrou da coleção nas outras. Peça reservada ou já em transferência fica onde está.
          </Text>
        )}

        <DeferredComErro data="dados" fallback={<Skeleton className="h-64 w-full" />}>
          <Corpo aba={aba} dados={dados} filtros={filtros} remarcarUrl={remarcarUrl} agora={agora} abrirColecao={(colecao) => navegar({ colecao })} />
        </DeferredComErro>
      </Stack>
    </>
  );
}

function Corpo({ aba, dados, filtros, remarcarUrl, agora, abrirColecao }: Pick<Props, 'aba' | 'dados' | 'filtros' | 'remarcarUrl' | 'agora'> & { abrirColecao: (c: string) => void }) {
  if (!dados) return null;
  if ('total' in dados) return <Desempenho dados={dados} filtros={filtros} remarcarUrl={remarcarUrl} abrirColecao={abrirColecao} />;
  const vazio = aba === 'remanejar'
    ? 'Nenhuma loja está sem um tamanho que vendeu no período e que sobra em outra.'
    : filtros.colecao && filtros.destino
      ? 'Não há saldo livre desta coleção nas outras lojas.'
      : 'Escolha a coleção e a loja de destino.';
  return (
    <Stack gap={4}>
      {dados.transferencias.length === 0 && <Text size="sm">{vazio}</Text>}
      <TransferenciasSugeridas
        transferencias={dados.transferencias}
        agora={agora}
        periodo={aba === 'remanejar' ? filtros.periodo : undefined}
        observacao={aba === 'recolher' ? `Recolhimento da coleção ${filtros.colecao}` : `Remanejamento sugerido pelas vendas de ${filtros.periodo} dias`}
        aoGerar={() => router.reload({ only: ['dados'] })}
      />
    </Stack>
  );
}

/** Número que só consulta ao sair do campo ou no Enter, para não pedir a cada tecla. */
function NumeroDoFiltro({ rotulo, valor, min, max, mudar }: { rotulo: string; valor: number; min: number; max: number; mudar: (n: number) => void }) {
  const [texto, setTexto] = useState(String(valor));
  const aplicar = () => {
    const n = Math.round(Number(texto.replace(',', '.')));
    if (!Number.isFinite(n) || texto.trim() === '' || n < min || n > max) {
      setTexto(String(valor));
    } else if (n !== valor) {
      mudar(n);
    }
  };
  return (
    <CampoFiltro rotulo={rotulo} largura="w-44">
      <Input aria-label={rotulo} inputMode="numeric" value={texto} onChange={(e) => setTexto(e.target.value)} onBlur={aplicar} onKeyDown={(e) => e.key === 'Enter' && aplicar()} />
    </CampoFiltro>
  );
}

LojaColecaoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
