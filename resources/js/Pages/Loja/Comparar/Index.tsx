// Loja/Comparar — Comparar lojas na mesma base (/loja/comparar), UC-VLOJ-481 e 482. Chave `comparar_lojas`. Só lê.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Skeleton } from '@/Components/ui/skeleton';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Dia } from '../_shared/Filtros';
import Tabela, { type Coluna } from '../_shared/Tabela';
import { brl, dia, qtd } from '../_shared/texto';

interface Numeros { vendas: number; vendido: number; ticket: number | null; pecas_por_venda: number | null; margem_pct: number | null }
export interface LojaComparada { id: number; nome: string; agora: Numeros; antes: Numeros; cresceu: number | null; fora: string | null; meta: number | null; meta_pct: number | null }
export interface CompararProps {
  filtros: { de: string; ate: string }; verMargem: boolean;
  dados?: { antes: { de: string; ate: string }; lojas: LojaComparada[]; total: { agora: number; antes: number; lojas: number; cresceu: number | null } };
}

const pct = (v: number | null) => (v === null ? '—' : `${v > 0 ? '+' : ''}${qtd(v)}%`);
const de = (agora: string, antes: string) => <>{agora}<span className="block text-muted-foreground">{antes}</span></>;
const talvez = (v: number | null, f: (n: number) => string) => (v === null ? '—' : f(v));

function Corpo({ dados, verMargem }: Pick<CompararProps, 'dados' | 'verMargem'>) {
  if (!dados) return null;
  const mesma = dados.lojas.filter((l) => l.fora === null);
  const fora = dados.lojas.filter((l) => l.fora !== null);
  if (dados.lojas.length === 0) return <EmptyState icon="search-x" title="Nenhuma venda nos dois períodos" description="Mude as datas." />;
  const colunas: Coluna<LojaComparada>[] = [
    { titulo: 'Loja', ver: (l) => l.nome },
    { titulo: 'Vendido', numero: true, ver: (l) => de(brl(l.agora.vendido), brl(l.antes.vendido)) },
    { titulo: 'Cresceu', numero: true, ver: (l) => <strong className={l.cresceu !== null && l.cresceu < 0 ? 'text-destructive' : ''}>{pct(l.cresceu)}</strong> },
    { titulo: 'Vendas', numero: true, ver: (l) => de(qtd(l.agora.vendas), qtd(l.antes.vendas)) },
    { titulo: 'Ticket médio', numero: true, ver: (l) => de(talvez(l.agora.ticket, brl), talvez(l.antes.ticket, brl)) },
    { titulo: 'Peças por venda', numero: true, ver: (l) => de(talvez(l.agora.pecas_por_venda, qtd), talvez(l.antes.pecas_por_venda, qtd)) },
    ...(verMargem ? [{ titulo: 'Margem', numero: true, ver: (l: LojaComparada) => de(talvez(l.agora.margem_pct, (v) => `${qtd(v)}%`), talvez(l.antes.margem_pct, (v) => `${qtd(v)}%`)) }] : []),
    ...(mesma.some((l) => l.meta !== null) ? [{ titulo: 'Meta', numero: true, ver: (l: LojaComparada) => (l.meta === null ? '—' : de(`${qtd(l.meta_pct ?? 0)}%`, brl(l.meta))) }] : []),
  ];
  // Rede nova: sem ano passado não há "mesmas lojas", mas dá para pôr uma loja ao lado da outra neste período.
  const lado: Coluna<LojaComparada>[] = [
    { titulo: 'Loja', ver: (l) => l.nome },
    { titulo: 'Vendido agora', numero: true, ver: (l) => brl(l.agora.vendido) },
    { titulo: 'Vendas', numero: true, ver: (l) => qtd(l.agora.vendas) },
    { titulo: 'Ticket médio', numero: true, ver: (l) => talvez(l.agora.ticket, brl) },
    { titulo: 'Peças por venda', numero: true, ver: (l) => talvez(l.agora.pecas_por_venda, qtd) },
    ...(verMargem ? [{ titulo: 'Margem', numero: true, ver: (l: LojaComparada) => talvez(l.agora.margem_pct, (v) => `${qtd(v)}%`) }] : []),
    { titulo: 'Por quê', ver: (l) => l.fora },
  ];
  return (
    <Stack gap={4} align="stretch">
      {mesma.length > 0 && (
        <>
          <Grid fit="sm" gap={3}>
            <KpiCard label="Mesmas lojas" value={pct(dados.total.cresceu)} description={dados.total.lojas === 1 ? '1 loja que já vendia no ano passado' : `${dados.total.lojas} lojas que já vendiam no ano passado`} />
            <KpiCard label="Vendido agora" value={brl(dados.total.agora)} /><KpiCard label="No ano passado" value={brl(dados.total.antes)} description={`De ${dia(dados.antes.de)} a ${dia(dados.antes.ate)}`} />
          </Grid>
          <Tabela legenda="Lojas na mesma base" linhas={mesma} chave={(l) => l.id} colunas={colunas} />
          <p className="text-xs text-muted-foreground">Em cada célula, em cima é agora e embaixo o ano passado.{verMargem && ' A margem fica em branco quando alguma peça saiu sem custo registrado.'}</p>
        </>
      )}
      {fora.length > 0 && (
        <Stack gap={2} align="stretch">
          <h2 className="text-base font-semibold">{mesma.length > 0 ? 'Fora da comparação' : 'As lojas lado a lado, só neste período'}</h2>
          {mesma.length === 0 && <p className="text-sm">Nenhuma loja vendia nos dois períodos, então ainda não há crescimento para mostrar.</p>}
          <Tabela legenda={mesma.length > 0 ? 'Lojas fora da comparação' : 'Lojas lado a lado'} linhas={fora} chave={(l) => l.id} colunas={lado} />
        </Stack>
      )}
    </Stack>
  );
}

export default function Comparar({ filtros, verMargem, dados }: CompararProps) {
  const navegar = (m: Partial<CompararProps['filtros']>) => router.get('/loja/comparar', { ...filtros, ...m }, { preserveScroll: true, preserveState: true });
  return (
    <>
      <Head title="Comparar lojas" />
      <PageHeader title="Comparar lojas" subtitle="Com o mesmo período do ano passado, só entre as lojas que já vendiam nele." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Inline gap={3} align="end" wrap><Dia rotulo="De" valor={filtros.de} max={filtros.ate} mudar={(v) => navegar({ de: v })} /><Dia rotulo="Até" valor={filtros.ate} mudar={(ate) => navegar({ ate })} /></Inline>
        <DeferredComErro data="dados" fallback={<Skeleton className="h-64 w-full" />}><Corpo dados={dados} verMargem={verMargem} /></DeferredComErro>
      </Stack>
    </>
  );
}

Comparar.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
