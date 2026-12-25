// Gestao/Comissao — comissão do mês, venda a venda, com o fechamento e as regras.
import { Fragment, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { apagar, brl, diaMesAno, enviar, mesPorExtenso, porcento, quantos } from './_components/formatos';
import { Abrir, Bloco, CorpoDaGestao, FormularioDaGestao, KpiCardDaGestao, KpiGridDaGestao, RecusaDaGestao, TabelaDaGestao, TrocaMes, type Opcao } from './_components/gestao';

interface Linha { venda_id: number | null; numero: string | null; data: string | null; tipo: string; descricao: string | null; base: number; percentual: number | null; comissao: number }
interface Pessoa { user_id: number; nome: string; base: number; total: number; fechado: boolean; conta_id: number | null; linhas: Linha[] }
interface Contestacao { id: number; user_id: number; nome: string; mes: string; motivo: string; situacao: string; valor: string | null; resposta: string | null }
interface Regra { id: number; papel: string; escopo: string; tipo: string; valor: string; pessoa: string | null; produto: string | null; categoria: string | null; cliente: string | null }
interface Faixa { id: number; a_partir_de: string; percentual: string; pessoa: string | null }
interface Props {
  comissao: { mes: string; base: 'recebido' | 'vendido'; fechado: boolean; pessoas: Pessoa[]; total: number };
  mes: string;
  pode: { ver_todos: boolean; gerenciar: boolean; fechar: boolean };
  contestacoes: Contestacao[];
  regras: { regras: Regra[]; faixas: Faixa[]; pessoas: Opcao[]; categorias: Opcao[] } | null;
  errors?: Record<string, string>;
}

const TIPOS: Record<string, string> = { venda: 'Venda', acerto: 'Devolução', atrasada: 'Venda atrasada', equipe: 'Equipe', parceiro: 'Indicação', mensalidade: 'Mensalidade', ajuste: 'Ajuste' };
const paraQuem = (r: Regra) => (r.papel === 'gerente' ? `${r.pessoa}, sobre a equipe` : r.papel === 'parceiro' ? `${r.pessoa}, pelo cliente ${r.cliente}` : (r.pessoa ?? 'Todos'));

export default function Comissao({ comissao, mes, pode, contestacoes, regras, errors }: Props) {
  const [aberta, setAberta] = useState<number | null>(comissao.pessoas.length === 1 ? (comissao.pessoas[0]?.user_id ?? null) : null);
  const { pedir, dialogo } = useConfirmarAcao();
  const faltaFechar = comissao.pessoas.filter((p) => !p.fechado && p.total > 0);

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader
          title="Comissão do mês"
          subtitle={comissao.base === 'recebido' ? 'Sobre o que o cliente pagou no mês' : 'Sobre a venda feita no mês'}
          below={<ModuleTabs modulo="Gestão" />}
          actions={<TrocaMes mes={mes} url="/gestao/comissao" />}
        />
      </div>
      <CorpoDaGestao>
        <RecusaDaGestao errors={errors} />
        <div data-contract="kpis">
          <KpiGridDaGestao cols={3}>
            <KpiCardDaGestao label="Total do mês" value={brl(comissao.total)} />
            <KpiCardDaGestao label="Pessoas" value={comissao.pessoas.length} />
            <KpiCardDaGestao label="Situação" value={comissao.fechado ? 'Fechado' : 'Aberto'} description={comissao.fechado ? 'O valor não muda mais' : 'O valor ainda muda com as vendas'} />
          </KpiGridDaGestao>
        </div>

        <Bloco
          titulo="Por pessoa"
          ancora="pessoas"
          acao={
            <Inline gap={2} wrap>
              <Button asChild size="sm" variant="outline"><a href={`/gestao/comissao/csv?mes=${mes}`}>Baixar planilha</a></Button>
              <FormularioDaGestao botao="Contestar" titulo="Contestar a minha comissão" descricao="Quem cuida da comissão responde aqui mesmo." url="/gestao/comissao/contestar" extra={{ mes }} enviar="Enviar"
                campos={[{ nome: 'motivo', rotulo: 'O que está errado', tipo: 'area' }]} />
              {pode.gerenciar && regras && (
                <FormularioDaGestao botao="Ajuste" titulo="Ajuste na comissão" descricao="Em mês fechado, o ajuste entra no próximo mês aberto." url="/gestao/comissao/ajustes" extra={{ mes }}
                  campos={[{ nome: 'user_id', rotulo: 'Pessoa', tipo: 'opcao', opcoes: regras.pessoas }, { nome: 'valor', rotulo: 'Valor', tipo: 'numero', ajuda: 'Negativo desconta' }, { nome: 'motivo', rotulo: 'Motivo', tipo: 'area' }]} />
              )}
              {pode.fechar && faltaFechar.length > 0 && (
                <Button type="button" size="sm" onClick={() => pedir({
                  titulo: `Fechar ${mesPorExtenso(mes)}?`,
                  descricao: `Gera ${quantos(faltaFechar.length, 'conta', 'contas')} a pagar, somando ${brl(faltaFechar.reduce((s, p) => s + p.total, 0))}. Depois disso o valor do mês não muda.`,
                  rotuloConfirmar: 'Fechar o mês', onConfirmar: () => enviar('/gestao/comissao/fechar', { mes }),
                })}>Fechar o mês</Button>
              )}
            </Inline>
          }
        >
          {comissao.pessoas.length === 0 && <p className="py-3 text-sm text-muted-foreground">Nenhuma comissão neste mês.</p>}
          <Stack gap={0} className="divide-y">
            {comissao.pessoas.map((p) => (
              <Fragment key={p.user_id}>
                <Inline align="center" justify="between" gap={3} wrap className="py-2">
                  <Abrir aria-expanded={aberta === p.user_id} onClick={() => setAberta(aberta === p.user_id ? null : p.user_id)}>{p.nome}</Abrir>
                  <Inline gap={3} align="center">
                    {p.fechado && <Badge variant="secondary">Fechado</Badge>}
                    <span className="text-sm text-muted-foreground tabular-nums">sobre {brl(p.base)}</span>
                    <strong className="tabular-nums">{brl(p.total)}</strong>
                  </Inline>
                </Inline>
                {aberta === p.user_id && (
                  <TabelaDaGestao linhas={p.linhas} chave={(_, i) => i} vazio="Sem linhas." rodape={['Total', '', '', '', '', brl(p.total)]} colunas={[
                    { titulo: 'O que é', valor: (l) => TIPOS[l.tipo] ?? l.tipo },
                    { titulo: 'Venda', valor: (l) => l.numero ?? l.descricao ?? '—' },
                    { titulo: 'Data', valor: (l) => diaMesAno(l.data) },
                    { titulo: 'Base', direita: true, valor: (l) => (l.base ? brl(l.base) : '—') },
                    { titulo: '%', direita: true, valor: (l) => porcento(l.percentual) },
                    { titulo: 'Comissão', direita: true, valor: (l) => brl(l.comissao) },
                  ]} />
                )}
              </Fragment>
            ))}
          </Stack>
        </Bloco>

        {contestacoes.length > 0 && (
          <Bloco titulo="Contestações" ancora="contestacoes">
            <TabelaDaGestao linhas={contestacoes} chave={(c) => c.id} vazio="" colunas={[
              { titulo: 'Pessoa', valor: (c) => c.nome }, { titulo: 'Mês', valor: (c) => mesPorExtenso(c.mes.slice(0, 7)) }, { titulo: 'Motivo', valor: (c) => c.motivo },
              { titulo: 'Resposta', valor: (c) => (c.situacao !== 'pedido' ? `${c.situacao === 'aceito' ? `Aceita, ${brl(c.valor)}` : 'Recusada'}. ${c.resposta ?? ''}` : pode.gerenciar ? (
                <FormularioDaGestao botao="Responder" titulo={`Responder a ${c.nome}`} url={`/gestao/comissao/contestar/${c.id}`} campos={[
                  { nome: 'aceita', rotulo: 'Aceitar', tipo: 'sim' }, { nome: 'valor', rotulo: 'Valor do ajuste', tipo: 'numero', quando: (v) => v.aceita === true }, { nome: 'resposta', rotulo: 'Resposta', tipo: 'area' }]} />
              ) : 'Aguardando') },
            ]} />
          </Bloco>
        )}

        {regras && (
          <Bloco titulo="Regras" ancora="regras" acao={
            <FormularioDaGestao botao="Nova regra" titulo="Nova regra de comissão" descricao="Vale para os meses abertos, com a função Comissão por produto, categoria e faixa ligada." url="/gestao/comissao/regras" campos={[
              { nome: 'papel', rotulo: 'Quem ganha', tipo: 'opcao', inicial: 'vendedor', opcoes: [{ id: 'vendedor', nome: 'Quem vendeu' }, { id: 'faixa', nome: 'Quem vendeu, por faixa do mês' }, { id: 'gerente', nome: 'Responsável pelo setor' }, { id: 'parceiro', nome: 'Parceiro que indicou o cliente' }] },
              { nome: 'user_id', rotulo: 'Pessoa', tipo: 'opcao', opcoes: regras.pessoas, opcional: true, ajuda: 'Em branco, vale para todos. Responsável e parceiro precisam de pessoa.' },
              { nome: 'escopo', rotulo: 'Vale para', tipo: 'opcao', inicial: 'categoria', opcoes: [{ id: 'categoria', nome: 'Uma categoria' }, { id: 'produto', nome: 'Um produto' }, { id: 'vendedor', nome: 'Qualquer item' }], quando: (v) => v.papel === 'vendedor' },
              { nome: 'category_id', rotulo: 'Categoria', tipo: 'opcao', opcoes: regras.categorias, quando: (v) => v.papel === 'vendedor' && v.escopo === 'categoria' },
              { nome: 'product_id', rotulo: 'Produto', tipo: 'busca', fonte: 'produto', quando: (v) => v.papel === 'vendedor' && v.escopo === 'produto' },
              { nome: 'contact_id', rotulo: 'Cliente', tipo: 'busca', fonte: 'cliente', quando: (v) => v.papel === 'parceiro' },
              { nome: 'a_partir_de', rotulo: 'A partir de quanto vendido no mês', tipo: 'numero', quando: (v) => v.papel === 'faixa' },
              { nome: 'tipo', rotulo: 'Como paga', tipo: 'opcao', inicial: 'percentual', opcoes: [{ id: 'percentual', nome: 'Porcentagem' }, { id: 'valor', nome: 'Valor por unidade' }], quando: (v) => v.papel === 'vendedor' },
              { nome: 'valor', rotulo: 'Porcentagem ou valor', tipo: 'numero' },
            ]} />
          }>
            <TabelaDaGestao linhas={regras.regras} chave={(r) => r.id} vazio="Sem regra: vale a porcentagem do cadastro de cada pessoa." colunas={[
              { titulo: 'Para quem', valor: paraQuem }, { titulo: 'Vale para', valor: (r) => r.produto ?? r.categoria ?? 'Qualquer item' },
              { titulo: 'Paga', direita: true, valor: (r) => (r.tipo === 'valor' ? `${brl(r.valor)} por unidade` : porcento(Number(r.valor))) },
              { titulo: '', direita: true, valor: (r) => <Button type="button" size="sm" variant="ghost" onClick={() => apagar(`/gestao/comissao/regras/regra/${r.id}`)}>Apagar</Button> },
            ]} />
            {regras.faixas.length > 0 && <TabelaDaGestao linhas={regras.faixas} chave={(f) => f.id} vazio="" colunas={[
              { titulo: 'Faixa de', valor: (f) => f.pessoa ?? 'Todos' }, { titulo: 'A partir de', valor: (f) => brl(f.a_partir_de) }, { titulo: 'Paga', direita: true, valor: (f) => porcento(Number(f.percentual)) },
              { titulo: '', direita: true, valor: (f) => <Button type="button" size="sm" variant="ghost" onClick={() => apagar(`/gestao/comissao/regras/faixa/${f.id}`)}>Apagar</Button> },
            ]} />}
          </Bloco>
        )}
      </CorpoDaGestao>
      {dialogo}
    </>
  );
}

Comissao.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
