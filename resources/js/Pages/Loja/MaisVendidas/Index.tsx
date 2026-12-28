// Loja/MaisVendidas — Mais vendidas e encalhadas (/loja/mais-vendidas), UC-VLOJ-460 e 461. Só lê; a conta é do servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Skeleton } from '@/Components/ui/skeleton';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import SubNav from '@/Components/shared/SubNav';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Dia, EscolhaDoFiltro } from '../_shared/Filtros';
import Tabela, { type Coluna } from '../_shared/Tabela';
import { brl, dia, qtd, semVazios } from '../_shared/texto';

interface Peca { variation_id: number; peca: string; tamanho: string; cor: string; sku: string; pecas: number; valor: number; saldo: number; desde?: string; custo?: number | null }
interface Parte { nome: string; pecas: number; valor: number; saldo: number; parte: number; giro: number | null }
export interface MaisVendidasProps {
  filtros: { de: string; ate: string; loja: number | null; categoria: number | null }; lojas: Record<string, string>; categorias: Record<string, string>;
  dados?: {
    vendas: { vendidas: Peca[]; encalhadas: Peca[]; tamanhos: Parte[]; cores: Parte[]; totais: { pecas: number; valor: number; parado: number | null; parado_pecas: number }; outras?: { pecas: number; valor: number } | null } | null;
    veste: { peca: string; trocas: number; maior: number; menor: number; diz: string }[] | null;
  };
}

const PARTE = (nome: string): Coluna<Parte>[] => [
  { titulo: nome, ver: (l) => l.nome }, { titulo: 'Vendidas', numero: true, ver: (l) => qtd(l.pecas) }, { titulo: 'Parte das vendas', numero: true, ver: (l) => `${qtd(l.parte)}%` },
  { titulo: 'Valor', numero: true, ver: (l) => brl(l.valor) }, { titulo: 'Saldo de agora', numero: true, ver: (l) => qtd(l.saldo) }, { titulo: 'Vendeu do que tinha', numero: true, ver: (l) => (l.giro === null ? '—' : `${qtd(l.giro)}%`) },
];
const PECA: Coluna<Peca>[] = [{ titulo: 'Peça', ver: (l) => <>{l.peca} <span className="font-mono text-xs text-muted-foreground">{l.sku}</span></> }, { titulo: 'Tamanho', ver: (l) => l.tamanho || '—' }, { titulo: 'Cor', ver: (l) => l.cor || '—' }];

function Corpo({ dados }: Pick<MaisVendidasProps, 'dados'>) {
  const abas = dados ? [...(dados.vendas ? ['vendidas', 'encalhadas', 'tamanhos', 'cores'] : []), ...(dados.veste ? ['veste'] : [])] : [];
  const [aba, setAba] = useState('');
  if (!dados) return null;
  const atual = abas.includes(aba) ? aba : abas[0];
  const v = dados.vendas;
  // UC-VLOJ-807: a última linha junta o que vendeu e não tem linha própria; a tabela soma o total de cima.
  const outras: Peca[] = v?.outras ? [{ variation_id: 0, peca: 'Outras: serviço, item sem controle de estoque ou depois da 100ª', tamanho: '', cor: '', sku: '', pecas: v.outras.pecas, valor: v.outras.valor, saldo: 0 }] : [];
  const nomes: Record<string, string> = { vendidas: 'Mais vendidas', encalhadas: 'Encalhadas', tamanhos: 'Por tamanho', cores: 'Por cor', veste: 'Veste diferente' };
  const vazio = (titulo: string, texto: string) => <EmptyState icon="search-x" title={titulo} description={texto} />;
  return (
    <Stack gap={4} align="stretch">
      {v && (
        <Grid fit="sm" gap={3}>
          <KpiCard label="Peças vendidas" value={qtd(v.totais.pecas)} /><KpiCard label="Valor vendido" value={brl(v.totais.valor)} description="Sem o desconto dado no total da venda" />
          <KpiCard label="Peças encalhadas" value={qtd(v.totais.parado_pecas)} description={v.totais.parado === null ? undefined : `${brl(v.totais.parado)} pelo custo`} />
        </Grid>
      )}
      <SubNav ariaLabel="Mais vendidas" value={atual} onChange={setAba} items={abas.map((a) => ({ value: a, label: nomes[a]! }))} />
      {atual === 'vendidas' && v && (v.vendidas.length + outras.length === 0 ? vazio('Nada vendido no período', 'Mude as datas ou a loja.') : <Tabela legenda="Peças mais vendidas" linhas={[...v.vendidas, ...outras]} chave={(l) => l.variation_id} colunas={[...PECA, { titulo: 'Vendidas', numero: true, ver: (l) => <strong>{qtd(l.pecas)}</strong> }, { titulo: 'Valor', numero: true, ver: (l) => brl(l.valor) }, { titulo: 'Saldo de agora', numero: true, ver: (l) => (l.variation_id === 0 ? '—' : qtd(l.saldo)) }]} />)}
      {atual === 'encalhadas' && v && (v.encalhadas.length === 0 ? vazio('Nada encalhado', 'Tudo que tem saldo vendeu no período, ou chegou depois que ele começou.') : <Tabela legenda="Peças encalhadas" linhas={v.encalhadas} chave={(l) => l.variation_id} colunas={[...PECA, { titulo: 'Saldo', numero: true, ver: (l) => <strong>{qtd(l.saldo)}</strong> }, { titulo: 'Na loja desde', numero: true, ver: (l) => dia(l.desde ?? '') }, ...(v.totais.parado === null ? [] : [{ titulo: 'Parado (custo)', numero: true, ver: (l: Peca) => brl(l.custo ?? 0) }])]} />)}
      {atual === 'tamanhos' && v && <Tabela legenda="Vendas por tamanho" linhas={v.tamanhos} chave={(l) => l.nome} colunas={PARTE('Tamanho')} />}
      {atual === 'cores' && v && <Tabela legenda="Vendas por cor" linhas={v.cores} chave={(l) => l.nome} colunas={PARTE('Cor')} />}
      {atual === 'veste' && dados.veste && (
        <>
          <p className="text-sm text-muted-foreground">Peças com 3 trocas de tamanho ou mais no período, pelo menos 7 em cada 10 para o mesmo lado. Venda sem cliente identificada não entra.</p>
          {dados.veste.length === 0 ? vazio('Nenhuma peça aponta', 'As trocas de tamanho do período não se repetem numa peça.') : <Tabela legenda="Peças que vestem diferente" linhas={dados.veste} chave={(l) => l.peca} colunas={[{ titulo: 'Peça', ver: (l) => l.peca }, { titulo: 'Subiram de tamanho', numero: true, ver: (l) => l.maior }, { titulo: 'Desceram', numero: true, ver: (l) => l.menor }, { titulo: 'O que dizer', ver: (l) => l.diz }]} />}
        </>
      )}
    </Stack>
  );
}

export default function MaisVendidas({ filtros, lojas, categorias, dados }: MaisVendidasProps) {
  const navegar = (m: Partial<MaisVendidasProps['filtros']>) => router.get('/loja/mais-vendidas', semVazios({ ...filtros, ...m }), { preserveScroll: true, preserveState: true });
  return (
    <>
      <Head title="Mais vendidas e encalhadas" />
      <PageHeader title="Mais vendidas e encalhadas" subtitle="Por tamanho e cor, já sem o que as clientes devolveram." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Inline gap={3} align="end" wrap>
          <Dia rotulo="De" valor={filtros.de} max={filtros.ate} mudar={(de) => navegar({ de })} />
          <Dia rotulo="Até" valor={filtros.ate} mudar={(ate) => navegar({ ate })} />
          {Object.keys(lojas).length > 1 && <EscolhaDoFiltro rotulo="Loja" valor={filtros.loja} opcoes={lojas} todas="Todas" mudar={(v) => navegar({ loja: v ? Number(v) : null })} />}
          {Object.keys(categorias).length > 0 && <EscolhaDoFiltro rotulo="Categoria" valor={filtros.categoria} opcoes={categorias} todas="Todas" mudar={(v) => navegar({ categoria: v ? Number(v) : null })} />}
        </Inline>
        <DeferredComErro data="dados" fallback={<Skeleton className="h-64 w-full" />}><Corpo dados={dados} /></DeferredComErro>
      </Stack>
    </>
  );
}

MaisVendidas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
