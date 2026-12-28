// Gestao/Folha — resumo do mês por pessoa para o contador, custo de pessoal e simulação.
import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { brl, diaMesAno, enviar, horas, mesPorExtenso, porcento } from './_components/formatos';
import { Bloco, CorpoDaGestao, FormularioEmJanela, KpiCardDaGestao, KpiGridDaGestao, RecusaDaGestao, TabelaDaGestao, TrocaMes } from './_components/gestao';

type Unidade = 'valor' | 'min' | 'dias';
type Pessoa = { user_id: number; nome: string; matricula: string; setor: string | null } & Record<string, number | string | null>;
interface Props {
  mes: string; resumo: { fechado_em: string | null; fechado_por: string | null; pessoas: Pessoa[]; mudou: string[] }; campos: Record<string, [string, Unidade]>; rubricas: Record<string, string>;
  custo: { total: number; provisao: number; pct_receita: number | null; pessoas: { user_id: number; nome: string; setor: string; salario: number; encargos: number; decimo: number; ferias: number; total: number }[]; setores: { setor: string; pessoas: number; total: number; pct_receita: number | null }[] };
  config: { encargos_pct: number; provisao: boolean; horas_mes: number }; ausencias: { setor: string; faltas: number; licencas: number; custo: number }[];
  simulacao: { hoje_mes: number; contratar_mes: number; reajuste_mes: number; novo_mes: number; meses: number; no_ano: number; em_doze_meses: number } | null;
  por_setor?: ({ setor: string; pessoas: number } & Record<string, number | string>)[]; pode_fechar: boolean; errors?: Record<string, string>;
}

const mostra = (v: number | string | null | undefined, u: Unidade) => (!v ? '—' : u === 'min' ? horas(Number(v)) : u === 'valor' ? brl(v) : String(v));

export default function Folha({ mes, resumo, campos, rubricas, custo, config, ausencias, simulacao, por_setor = [], pode_fechar, errors }: Props) {
  const { pedir, dialogo } = useConfirmarAcao();
  // Só as colunas que têm algum valor no mês: a planilha leva todas.
  const usados = Object.entries(campos).filter(([k]) => resumo.pessoas.some((p) => Number(p[k] ?? 0) !== 0));
  const semCodigo = usados.filter(([k]) => !rubricas[k]).map(([, c]) => c[0]);

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Resumo para o contador" subtitle="Horas, faltas, férias, comissão e verbas do mês. O imposto quem calcula é o contador." below={<ModuleTabs modulo="Gestão" />} actions={<TrocaMes mes={mes} url="/gestao/folha" />} />
      </div>
      <CorpoDaGestao>
        <RecusaDaGestao errors={errors} />
        <div data-contract="kpis">
          <KpiGridDaGestao cols={4}>
            <KpiCardDaGestao label="Pessoas" value={resumo.pessoas.length} />
            <KpiCardDaGestao label="Custo de pessoal" value={brl(custo.total)} description={config.encargos_pct ? `Com ${porcento(config.encargos_pct)} de encargos` : 'Encargos não informados'} />
            <KpiCardDaGestao label="Da receita" value={porcento(custo.pct_receita)} />
            <KpiCardDaGestao label="Situação" value={resumo.fechado_em ? 'Fechado' : 'Aberto'} description={resumo.fechado_em ? `${diaMesAno(resumo.fechado_em)}, por ${resumo.fechado_por ?? '—'}` : undefined} />
          </KpiGridDaGestao>
        </div>
        {resumo.mudou.length > 0 && <p role="status" className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm">Mudou depois do fechamento: {resumo.mudou.join(', ')}. O resumo abaixo é o que foi enviado; combine a diferença com o contador.</p>}

        <Bloco titulo={mesPorExtenso(mes)} ancora="resumo" acao={
          <Inline gap={2} wrap>
            <Button asChild size="sm" variant="outline"><a href={`/gestao/folha/csv/resumo?mes=${mes}`}>Baixar planilha</a></Button>
            <Button asChild size="sm" variant="outline"><a href={`/gestao/folha/csv/rubricas?mes=${mes}`}>Baixar por rubrica</a></Button>
            <FormularioEmJanela botao="Códigos do contador" titulo="Códigos das rubricas" descricao="O código que o seu contador usa para cada coluna. Coluna sem código não sai no arquivo por rubrica." url="/gestao/folha/rubricas"
              campos={Object.entries(campos).map(([k, c]) => ({ nome: k, rotulo: c[0], inicial: rubricas[k] ?? '', opcional: true }))} arruma={(v) => ({ codigos: v })} />
            {pode_fechar && !resumo.fechado_em && <Button type="button" size="sm" onClick={() => pedir({ titulo: `Fechar ${mesPorExtenso(mes)}?`, descricao: 'O resumo fica gravado como está. O que mudar depois aparece como diferença.', rotuloConfirmar: 'Fechar o mês', onConfirmar: () => enviar('/gestao/folha/fechar', { mes }) })}>Fechar o mês</Button>}
          </Inline>
        }>
          <TabelaDaGestao linhas={resumo.pessoas} chave={(p) => p.user_id} vazio="Ninguém com ponto, salário ou comissão neste mês." colunas={[
            { titulo: 'Pessoa', valor: (p) => p.nome }, { titulo: 'Setor', valor: (p) => p.setor ?? '—' },
            ...usados.map(([k, [rotulo, u]]) => ({ titulo: rotulo, direita: true, valor: (p: Pessoa) => mostra(p[k], u) })),
          ]} />
          {semCodigo.length > 0 && <p className="pt-2 text-xs text-muted-foreground">Sem código do contador: {semCodigo.join(', ')}.</p>}
        </Bloco>

        <Bloco titulo="Horas e faltas por setor" ancora="por-setor">
          <TabelaDaGestao linhas={por_setor} chave={(s) => s.setor} vazio="Ninguém com ponto neste mês." colunas={[
            { titulo: 'Setor', valor: (s) => s.setor }, { titulo: 'Pessoas', direita: true, valor: (s) => s.pessoas },
            ...usados.filter(([, c]) => c[1] !== 'valor').map(([k, [rotulo, u]]) => ({ titulo: rotulo, direita: true, valor: (s: Record<string, number | string>) => mostra(s[k], u) })),
          ]} />
        </Bloco>

        <Bloco titulo="Custo por setor" ancora="custo">
          <TabelaDaGestao linhas={custo.setores} chave={(s) => s.setor} vazio="Nenhum salário cadastrado." rodape={['Total', custo.pessoas.length, brl(custo.total), porcento(custo.pct_receita)]} colunas={[
            { titulo: 'Setor', valor: (s) => s.setor }, { titulo: 'Pessoas', direita: true, valor: (s) => s.pessoas }, { titulo: 'Custo no mês', direita: true, valor: (s) => brl(s.total) }, { titulo: 'Da receita', direita: true, valor: (s) => porcento(s.pct_receita) }]} />
          <div className="pt-5">
          <TabelaDaGestao linhas={custo.pessoas} chave={(p) => p.user_id} vazio="" colunas={[
            { titulo: 'Pessoa', valor: (p) => p.nome }, { titulo: 'Salário', direita: true, valor: (p) => brl(p.salario) }, { titulo: '13º', direita: true, valor: (p) => brl(p.decimo) }, { titulo: 'Férias', direita: true, valor: (p) => brl(p.ferias) },
            { titulo: 'Encargos', direita: true, valor: (p) => brl(p.encargos) }, { titulo: 'Custo', direita: true, valor: (p) => brl(p.total) }]} />
          </div>
        </Bloco>

        <Bloco titulo="Faltas e licenças por setor" ancora="ausencias">
          <TabelaDaGestao linhas={ausencias} chave={(a) => a.setor} vazio="Nenhuma falta ou licença no mês." colunas={[{ titulo: 'Setor', valor: (a) => a.setor }, { titulo: 'Faltas (dias)', direita: true, valor: (a) => a.faltas }, { titulo: 'Licenças (dias)', direita: true, valor: (a) => a.licencas }, { titulo: 'Custo dos dias', direita: true, valor: (a) => brl(a.custo) }]} />
        </Bloco>

        <Bloco titulo="E se eu contratar ou reajustar?" ancora="simulacao" acao={
          <FormularioEmJanela botao="Simular" titulo="Simular custo de pessoal" descricao="Nada é gravado." enviar="Ver o efeito" url="/gestao/folha" metodo="post" campos={[
            { nome: 'sim_salario', rotulo: 'Salário de quem entra', tipo: 'numero', opcional: true }, { nome: 'sim_quantas', rotulo: 'Quantas pessoas', tipo: 'numero', opcional: true }, { nome: 'sim_reajuste', rotulo: 'Reajuste de todos (%)', tipo: 'numero', opcional: true }]}
            aoEnviar={(v) => router.get('/gestao/folha', { mes, ...v } as never, { preserveScroll: true })} />
        }>
          {simulacao
            ? <p className="text-sm tabular-nums">O mês passa de {brl(simulacao.hoje_mes)} para <strong>{brl(simulacao.novo_mes)}</strong>: {brl(simulacao.contratar_mes)} de contratação e {brl(simulacao.reajuste_mes)} de reajuste. Até dezembro ({simulacao.meses} meses) são {brl(simulacao.no_ano)} a mais; em doze meses, {brl(simulacao.em_doze_meses)}.</p>
            : <p className="text-sm text-muted-foreground">Informe quem entra ou o reajuste para ver o efeito no mês e no ano.</p>}
        </Bloco>
      </CorpoDaGestao>
      {dialogo}
    </>
  );
}

Folha.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
