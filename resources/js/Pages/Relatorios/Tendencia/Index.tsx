// Relatório Produtos em tendência (trending_products) · charter/casos ao lado.
// Não calcula nada: o ranking vem de ProductUtil::getTrendingProducts, a mesma lista que vira o
// gráfico da Blade. Desenho: relatorios-data.jsx `trending_products`.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';

type Opcao = { id: number | string; nome: string };
type Filtros = {
  location_id: string; category: string; brand: string; unit: string; product_type: string;
  limit: string; start_date: string; end_date: string;
};
type CampoSelect = 'location_id' | 'category' | 'brand' | 'unit' | 'product_type';
type Props = {
  linhas: { produto: string; sku: string; unidade: string; vendido: number }[];
  filtros: Filtros;
  locais: Opcao[];
  categorias: Opcao[];
  marcas: Opcao[];
  unidades: Opcao[];
};

const TODOS = 'todos';
// Os mesmos três tipos do select da Blade.
const TIPOS: Opcao[] = [{ id: 'single', nome: 'Simples' }, { id: 'variable', nome: 'Variável' }, { id: 'combo', nome: 'Combo' }];

function TendenciaIndex({ linhas, filtros, locais, categorias, marcas, unidades }: Props) {
  const consulta = useCarregando();
  const [limite, setLimite] = useState(filtros.limit);
  useEffect(() => setLimite(filtros.limit), [filtros.limit]);
  const limiteInvalido = !(Number(limite) >= 1);
  const aplicarLimite = () => {
    if (Number(limite) >= 1 && limite !== filtros.limit) filtrar({ limit: limite });
  };

  const filtrar = (mudanca: Partial<Filtros>) =>
    router.get('/reports/trending-products', { tela: 'nova', ...filtros, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'filtros'],
    });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: CampoSelect) => (
    <CampoFiltro rotulo={rotulo} largura={filtros[campo] ? 'w-52' : 'w-52 print:hidden'}>
      <Select value={filtros[campo] || TODOS} onValueChange={v => filtrar({ [campo]: v === TODOS ? '' : v })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Produtos em tendência" subtitle="Os produtos que mais saíram no período" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={2}>
          {filtro('Local', 'Todos os locais', locais, 'location_id')}
          {filtro('Categoria', 'Todas as categorias', categorias, 'category')}
          {filtro('Marca', 'Todas as marcas', marcas, 'brand')}
          {filtro('Unidade', 'Todas as unidades', unidades, 'unit')}
          {filtro('Tipo de produto', 'Todos os tipos', TIPOS, 'product_type')}
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => filtrar({ start_date, end_date })} aceitaVazio />
          {/* Aplica ao sair do campo ou com Enter (antes consultava a cada tecla e ignorava o vazio sem aviso). */}
          <CampoFiltro rotulo="Nº de produtos" largura="w-32">
            <Input
              type="number" min={1} aria-label="Nº de produtos" aria-describedby="tendencia-limite-dica" aria-invalid={limiteInvalido || undefined}
              value={limite}
              onChange={e => setLimite(e.target.value)}
              onBlur={aplicarLimite}
              onKeyDown={e => { if (e.key === 'Enter') aplicarLimite(); }}
            />
            <span id="tendencia-limite-dica" className={`text-[11px] ${limiteInvalido ? 'text-destructive' : 'text-muted-foreground'}`}>
              {limiteInvalido ? 'Use 1 ou mais.' : 'Enter para aplicar'}
            </span>
          </CampoFiltro>
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-hidden rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Produtos mais vendidos no período</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Produto</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">SKU</th>
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Total vendido</th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={3} texto="Nenhuma venda no período." />
              ) : linhas.map((l, i) => (
                <tr key={`${l.sku}-${i}`} className="border-t">
                  <td className="px-[10px] py-[5px]">{l.produto}</td>
                  <td className="px-[10px] py-[5px] font-mono text-xs text-muted-foreground">{l.sku}</td>
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums">{formatDecimalPtBR(l.vendido, 2)} {l.unidade}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Stack>
    </>
  );
}

TendenciaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default TendenciaIndex;
