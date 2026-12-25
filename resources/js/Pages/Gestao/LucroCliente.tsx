// Gestao/LucroCliente — receita menos o vendido, as horas e o custo direto, por cliente.
import { useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { apagar, brl, diaMesAno, horas, mesPorExtenso, porcento } from './_components/formatos';
import { Abrir, Bloco, CorpoDaGestao, FormularioEmJanela, KpiCardDaGestao, KpiGridDaGestao, RecusaDaGestao, TabelaDaGestao } from './_components/gestao';

interface Cliente { id: number; nome: string; receita: number; mensalidade: number; custo_vendido: number; minutos: number; custo_horas: number; custos_diretos: number; lucro: number; margem_pct: number | null; prejuizo: boolean; participacao_pct: number; acumulado_pct: number; nos_80: boolean }
interface Props {
  de: string; ate: string; cliente: number | null;
  resultado: { clientes: Cliente[]; receita: number; lucro: number; maiores: { quantos: number; pct: number }; oitenta_pct: number; minutos_sem_custo: number; custo_das_horas: boolean; so_vendas: boolean };
  vendedores: { id: number; nome: string; receita: number; lucro: number }[];
  serie: { mes: string; receita: number; lucro: number; mensalidade: number; reajuste_pct: number | null }[] | null;
  contratos: { id: number; nome: string; lucro: number; meses: { mes: string; valor: number; reajuste_pct: number | null; lucro: number }[] }[];
  custos: { id: number; data: string; descricao: string; valor: string; repete: number; repete_ate: string | null }[];
  errors?: Record<string, string>;
}

export default function LucroCliente({ de, ate, cliente, resultado: r, vendedores, serie, contratos, custos, errors }: Props) {
  const [periodo, setPeriodo] = useState({ de, ate });
  const abrir = (extra: Record<string, unknown> = {}) => router.get('/gestao/lucro-por-cliente', { ...periodo, ...extra } as never, { preserveScroll: true, preserveState: true });
  const atual = r.clientes.find((c) => c.id === cliente);

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Lucro por cliente" subtitle="Receita menos o que foi vendido, as horas e os custos diretos" below={<ModuleTabs modulo="Gestão" />} />
      </div>
      <CorpoDaGestao>
        <RecusaDaGestao errors={errors} />
        <Inline gap={3} align="end" wrap data-contract="filtros">
          <Stack gap={1}><Label htmlFor="lc-de">De</Label><Input id="lc-de" type="date" value={periodo.de} onChange={(e) => setPeriodo({ ...periodo, de: e.target.value })} /></Stack>
          <Stack gap={1}><Label htmlFor="lc-ate">Até</Label><Input id="lc-ate" type="date" value={periodo.ate} onChange={(e) => setPeriodo({ ...periodo, ate: e.target.value })} /></Stack>
          <Button type="button" size="sm" onClick={() => abrir()}>Ver</Button>
          <Button asChild size="sm" variant="outline"><a href={`/gestao/lucro-por-cliente/csv?de=${de}&ate=${ate}`}>Baixar planilha</a></Button>
          <FormularioEmJanela botao="Lançar horas" titulo="Minhas horas de trabalho" url="/gestao/lucro-por-cliente/horas" campos={[
            { nome: 'contact_id', rotulo: 'Cliente', tipo: 'busca', fonte: 'cliente' }, { nome: 'data', rotulo: 'Dia', tipo: 'data' }, { nome: 'minutos', rotulo: 'Minutos', tipo: 'numero' }, { nome: 'descricao', rotulo: 'O que foi feito', opcional: true }]} />
          <FormularioEmJanela botao="Custo da hora" titulo="Quanto custa a hora de cada pessoa" descricao="O salário do cadastro mais os encargos que o seu contador informar." url="/gestao/lucro-por-cliente/encargos" campos={[
            { nome: 'encargos_pct', rotulo: 'Encargos (%)', tipo: 'numero' }, { nome: 'provisao', rotulo: 'Somar 13º e férias com um terço', tipo: 'sim' }, { nome: 'horas_mes', rotulo: 'Horas no mês', tipo: 'numero', inicial: '220' }]} />
        </Inline>
        <div data-contract="kpis">
          <KpiGridDaGestao cols={4}>
            <KpiCardDaGestao label="Receita" value={brl(r.receita)} />
            <KpiCardDaGestao label="Lucro" value={brl(r.lucro)} />
            <KpiCardDaGestao label={`${r.maiores.quantos} maiores clientes`} value={porcento(r.maiores.pct)} description="da receita" />
            <KpiCardDaGestao label="Fazem 80% do lucro" value={r.oitenta_pct} description={r.oitenta_pct === 1 ? 'cliente' : 'clientes'} />
          </KpiGridDaGestao>
        </div>
        {r.so_vendas && <p role="status" className="rounded-md border px-3 py-2 text-sm">Aqui entram só as vendas das suas lojas. Mensalidade, horas e custo direto são da empresa toda e não aparecem.</p>}
        {!r.so_vendas && !r.custo_das_horas && <p role="status" className="rounded-md border px-3 py-2 text-sm">O lucro está sem o custo das horas: ele aparece só para quem vê a folha.</p>}
        {r.minutos_sem_custo > 0 && <p role="status" className="rounded-md border px-3 py-2 text-sm">{horas(r.minutos_sem_custo)} de trabalho são de pessoas sem salário no cadastro e ainda não entram como custo.</p>}

        <Bloco titulo="Clientes" ancora="clientes">
          <TabelaDaGestao linhas={r.clientes} chave={(c) => c.id} destaque={(c) => c.prejuizo} vazio="Nenhuma venda, mensalidade ou custo no período." rodape={['Total', brl(r.receita), '', '', '', '', brl(r.lucro), '']} colunas={[
            { titulo: 'Cliente', valor: (c) => <Abrir onClick={() => abrir({ cliente: c.id })}>{c.nome}{c.prejuizo && ' (prejuízo)'}</Abrir> },
            { titulo: 'Receita', direita: true, valor: (c) => brl(c.receita) }, { titulo: 'Custo do vendido', direita: true, valor: (c) => brl(c.custo_vendido) },
            { titulo: 'Horas', direita: true, valor: (c) => (c.minutos ? (r.custo_das_horas ? `${horas(c.minutos)} · ${brl(c.custo_horas)}` : horas(c.minutos)) : '—') }, { titulo: 'Custo direto', direita: true, valor: (c) => (c.custos_diretos ? brl(c.custos_diretos) : '—') },
            { titulo: 'Da receita', direita: true, valor: (c) => porcento(c.participacao_pct) }, { titulo: 'Lucro', direita: true, valor: (c) => brl(c.lucro) }, { titulo: 'Margem', direita: true, valor: (c) => porcento(c.margem_pct) },
          ]} />
        </Bloco>

        {cliente && serie && (
          <Bloco titulo={atual?.nome ?? 'Cliente'} ancora="cliente" acao={
            <FormularioEmJanela botao="Lançar custo" titulo="Custo direto deste cliente" url="/gestao/lucro-por-cliente/custos" extra={{ contact_id: cliente }} campos={[
              { nome: 'descricao', rotulo: 'O que é' }, { nome: 'valor', rotulo: 'Valor', tipo: 'numero' }, { nome: 'data', rotulo: 'Data', tipo: 'data' }, { nome: 'repete', rotulo: 'Repete todo mês', tipo: 'sim' }, { nome: 'repete_ate', rotulo: 'Repete até', tipo: 'data', opcional: true, quando: (v) => v.repete === true }]} />
          }>
            <TabelaDaGestao linhas={serie} chave={(s) => s.mes} vazio="" colunas={[
              { titulo: 'Mês', valor: (s) => mesPorExtenso(s.mes) }, { titulo: 'Receita', direita: true, valor: (s) => brl(s.receita) }, { titulo: 'Mensalidade', direita: true, valor: (s) => (s.mensalidade ? brl(s.mensalidade) : '—') },
              { titulo: 'Reajuste', direita: true, valor: (s) => porcento(s.reajuste_pct) }, { titulo: 'Lucro', direita: true, valor: (s) => brl(s.lucro) }]} />
            {contratos.length > 0 && <TabelaDaGestao linhas={contratos.flatMap((k) => k.meses.map((m) => ({ ...m, contrato: k.nome, id: k.id })))} chave={(m) => `${m.id}-${m.mes}`} vazio="" colunas={[
              { titulo: 'Contrato', valor: (m) => m.contrato }, { titulo: 'Mês', valor: (m) => mesPorExtenso(m.mes) }, { titulo: 'Cobrado', direita: true, valor: (m) => brl(m.valor) },
              { titulo: 'Reajuste', direita: true, valor: (m) => porcento(m.reajuste_pct) }, { titulo: 'Lucro do contrato', direita: true, valor: (m) => brl(m.lucro) }]} />}
            {custos.length > 0 && <TabelaDaGestao linhas={custos} chave={(c) => c.id} vazio="" colunas={[
              { titulo: 'Custo direto', valor: (c) => c.descricao }, { titulo: 'Quando', valor: (c) => (c.repete ? `Todo mês desde ${diaMesAno(c.data)}${c.repete_ate ? ` até ${diaMesAno(c.repete_ate)}` : ''}` : diaMesAno(c.data)) }, { titulo: 'Valor', direita: true, valor: (c) => brl(c.valor) },
              { titulo: '', direita: true, valor: (c) => <Button type="button" size="sm" variant="ghost" onClick={() => apagar(`/gestao/lucro-por-cliente/custos/${c.id}`)}>Apagar</Button> }]} />}
          </Bloco>
        )}

        <Bloco titulo="Por vendedor" ancora="vendedores">
          <TabelaDaGestao linhas={vendedores} chave={(v) => v.id} vazio="Nenhuma venda no período." colunas={[{ titulo: 'Pessoa', valor: (v) => v.nome }, { titulo: 'Receita', direita: true, valor: (v) => brl(v.receita) }, { titulo: 'Lucro da venda', direita: true, valor: (v) => brl(v.lucro) }]} />
        </Bloco>
      </CorpoDaGestao>
    </>
  );
}

LucroCliente.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
