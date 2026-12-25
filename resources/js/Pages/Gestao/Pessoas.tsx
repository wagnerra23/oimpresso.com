// Gestao/Pessoas — equipe, ficha, pedidos, férias, setores, vagas e pesquisa. O que cada um vê é do servidor.
import { useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Segmented } from '@/Components/ui/segmented';
import { Stack } from '@/Components/layout';
import { diaMesAno, porcento, quantos } from './_components/formatos';
import { Abrir, Bloco, CorpoDaGestao, FormularioEmJanela, KpiCardDaGestao, KpiGridDaGestao, RecusaDaGestao, TabelaDaGestao, type Opcao } from './_components/gestao';
import { Ficha, type Periodo, type Registro } from './_components/Ficha';
import { Organograma, PedidosDaPessoa, Pesquisas, Vagas, type DaEquipe, type No, type Pedido, type Pesquisa, type Vaga } from './_components/PessoasPartes';

interface Pessoa { id: number; nome: string; setor: string | null; cargo: string | null; admissao: string | null; tempo_de_casa: string | null; aniversario: string | null }
interface Setor extends Opcao { responsavel_id: number | null; substituto_id: number | null; substituto_de: string | null; substituto_ate: string | null; setor_pai_id: number | null }
interface Props {
  aba: string; pessoa: number; ano: number; pode: { rh: boolean; gestor: boolean; editar: boolean; apagar: boolean; salario: boolean; eu: number };
  lista: Pessoa[]; registros: Registro[]; periodos: Periodo[]; pedidos: Pedido[]; da_equipe: DaEquipe[]; vencendo: { id: number; user_id: number; pessoa: string; titulo: string; vence_em: string }[];
  ferias: { id: number; pessoa: string; setor: string | null; de: string; ate: string; aprovada: boolean; junto_com: string[] }[]; ferias_vencendo: { user_id: number; vence: string; dias: number | null }[];
  organograma: No[]; setores: Setor[]; cargos: Opcao[]; motivos_saida: string[]; vagas: Vaga[]; pesquisas: Pesquisa[];
  rotatividade: { entradas: number; saidas: number; rotatividade_pct: number | null; por_setor: { setor: string; entradas: number; saidas: number }[]; por_motivo: Record<string, number> } | null;
  leituras: { o_que: string; quando: string; quem: string; de_quem: string | null }[]; errors?: Record<string, string>;
}

const LEITURA: Record<string, string> = { documento: 'documentos', avaliacao: 'avaliações', cargo: 'cargo e salário', saida: 'saída', arquivo: 'um arquivo', copia_dos_dados: 'a cópia dos dados', apagou_dados: 'e apagou dados', folha_do_mes: 'a folha do mês', folha_planilha: 'a planilha da folha', salario: 'o salário', mudou_salario: 'e mudou o salário' };

export default function Pessoas(p: Props) {
  const { pode, lista, ano } = p;
  const [aba, setAba] = useState(p.aba);
  const nomes = new Map(lista.map((l) => [l.id, l.nome]));
  const pessoas: Opcao[] = lista.map((l) => ({ id: l.id, nome: l.nome }));
  const abas = [
    ...(pode.gestor ? [{ value: 'equipe', label: 'Equipe' }] : []), { value: 'minha', label: p.pessoa === pode.eu ? 'Minha ficha' : 'Ficha' }, { value: 'pedidos', label: 'Pedidos' }, { value: 'ferias', label: 'Férias' },
    ...(pode.gestor ? [{ value: 'vencendo', label: 'Vencendo' }] : []), { value: 'organograma', label: 'Setores' }, ...(pode.rh ? [{ value: 'vagas', label: 'Vagas' }] : []), { value: 'pesquisas', label: 'Pesquisas' }, ...(pode.rh ? [{ value: 'ano', label: 'Ano' }] : []),
  ];
  const abrir = (id: number) => router.get('/gestao/pessoas', { pessoa: id, aba: 'minha' });

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Pessoas" subtitle={pode.gestor ? quantos(lista.length, 'pessoa', 'pessoas') : 'Seus registros e pedidos'} below={<ModuleTabs modulo="Gestão" />} />
      </div>
      <CorpoDaGestao>
        <RecusaDaGestao errors={p.errors} />
        <div data-contract="abas" className="overflow-x-auto"><Segmented value={aba} onValueChange={setAba} options={abas} className="w-max whitespace-nowrap" aria-label="Partes da tela" /></div>

        {aba === 'equipe' && (
          <Bloco titulo="Equipe" ancora="equipe">
            <TabelaDaGestao linhas={lista} chave={(l) => l.id} vazio="Ninguém para mostrar." colunas={[
              { titulo: 'Pessoa', valor: (l) => <Abrir onClick={() => abrir(l.id)}>{l.nome}</Abrir> }, { titulo: 'Setor', valor: (l) => l.setor ?? '—' }, { titulo: 'Cargo', valor: (l) => l.cargo ?? '—' },
              { titulo: 'Entrada', valor: (l) => diaMesAno(l.admissao) }, { titulo: 'Tempo de casa', valor: (l) => l.tempo_de_casa ?? '—' }, { titulo: 'Aniversário', valor: (l) => (l.aniversario ? l.aniversario.split('-').reverse().join('/') : '—') }]} />
          </Bloco>
        )}

        {aba === 'minha' && <Ficha pessoa={p.pessoa} nome={nomes.get(p.pessoa) ?? ''} propria={p.pessoa === pode.eu} pode={pode} registros={p.registros} periodos={p.periodos} cargos={p.cargos} motivos={p.motivos_saida} />}
        {aba === 'pedidos' && <PedidosDaPessoa pedidos={p.pedidos} daEquipe={p.da_equipe} />}

        {aba === 'ferias' && (
          <Bloco titulo={`Férias de ${ano}`} ancora="ferias" acao={pode.rh && (
            <FormularioEmJanela botao="Férias coletivas" titulo="Férias coletivas" descricao="Lança para todos ou para ninguém. Avisar o Ministério do Trabalho e o sindicato é com a empresa." url="/gestao/pessoas/ferias/coletivas" enviar="Lançar" campos={[
              { nome: 'setor_id', rotulo: 'Setor', tipo: 'opcao', opcoes: p.setores, opcional: true, ajuda: 'Em branco, a empresa toda' }, { nome: 'de', rotulo: 'De', tipo: 'data' }, { nome: 'ate', rotulo: 'Até', tipo: 'data' }]} />
          )}>
            {([['Já vencidas, devidas em dobro', p.ferias_vencendo.filter((f) => f.dias === null)], ['Perto de vencer em dobro', p.ferias_vencendo.filter((f) => f.dias !== null)]] as const).map(([rotulo, fs]) => fs.length > 0
              && <p key={rotulo} role="status" className="m-0 pb-2 text-sm">{rotulo}: {fs.map((f) => `${nomes.get(f.user_id) ?? ''} (${diaMesAno(f.vence)})`).join(', ')}.</p>)}
            <TabelaDaGestao linhas={p.ferias} chave={(f) => f.id} vazio="Nenhuma férias pedida neste ano." colunas={[
              { titulo: 'Pessoa', valor: (f) => f.pessoa }, { titulo: 'Setor', valor: (f) => f.setor ?? '—' }, { titulo: 'Período', valor: (f) => `${diaMesAno(f.de)} a ${diaMesAno(f.ate)}` }, { titulo: 'Situação', valor: (f) => (f.aprovada ? 'Aprovada' : 'Em análise') },
              { titulo: 'Fora junto no setor', valor: (f) => f.junto_com.join(', ') || '—' }]} />
          </Bloco>
        )}

        {aba === 'vencendo' && (
          <Bloco titulo="Vencendo em 30 dias" ancora="vencendo">
            <TabelaDaGestao linhas={p.vencendo} chave={(v) => v.id} vazio="Nada vencendo." colunas={[{ titulo: 'Pessoa', valor: (v) => <Abrir onClick={() => abrir(v.user_id)}>{v.pessoa}</Abrir> }, { titulo: 'O quê', valor: (v) => v.titulo }, { titulo: 'Vence', direita: true, valor: (v) => diaMesAno(v.vence_em) }]} />
          </Bloco>
        )}

        {aba === 'organograma' && (
          <Bloco titulo="Setores" ancora="organograma">
            <Organograma nos={p.organograma} />
            {pode.editar && p.setores.length > 0 && <TabelaDaGestao linhas={p.setores} chave={(s) => s.id} vazio="" colunas={[
              { titulo: 'Setor', valor: (s) => s.nome }, { titulo: 'Responsável', valor: (s) => (s.responsavel_id ? nomes.get(s.responsavel_id) ?? '—' : 'Sem responsável') },
              { titulo: '', direita: true, valor: (s) => <FormularioEmJanela botao="Definir" titulo={s.nome} descricao="O substituto aprova no lugar do responsável nas datas combinadas." metodo="put" url={`/gestao/pessoas/setores/${s.id}`} campos={[
                { nome: 'responsavel_id', rotulo: 'Responsável', tipo: 'opcao', opcoes: pessoas, inicial: s.responsavel_id ? String(s.responsavel_id) : '' }, { nome: 'substituto_id', rotulo: 'Substituto', tipo: 'opcao', opcoes: pessoas, opcional: true, inicial: s.substituto_id ? String(s.substituto_id) : '' },
                { nome: 'substituto_de', rotulo: 'Substitui de', tipo: 'data', opcional: true, inicial: s.substituto_de ?? '' }, { nome: 'substituto_ate', rotulo: 'Até', tipo: 'data', opcional: true, inicial: s.substituto_ate ?? '' },
                { nome: 'setor_pai_id', rotulo: 'Fica abaixo de', tipo: 'opcao', opcoes: p.setores.filter((o) => o.id !== s.id), opcional: true, inicial: s.setor_pai_id ? String(s.setor_pai_id) : '' }]} /> }]} />}
          </Bloco>
        )}

        {aba === 'vagas' && <Vagas vagas={p.vagas} setores={p.setores} pessoas={pessoas} />}
        {aba === 'pesquisas' && <Pesquisas pesquisas={p.pesquisas} podeAbrir={pode.editar} />}

        {aba === 'ano' && p.rotatividade && (
          <Stack gap={4}>
            <KpiGridDaGestao cols={3}>
              <KpiCardDaGestao label={`Entraram em ${ano}`} value={p.rotatividade.entradas} /><KpiCardDaGestao label="Saíram" value={p.rotatividade.saidas} /><KpiCardDaGestao label="Rotatividade" value={porcento(p.rotatividade.rotatividade_pct)} description="Média de entradas e saídas sobre a equipe" />
            </KpiGridDaGestao>
            <Bloco titulo="Por setor"><TabelaDaGestao linhas={p.rotatividade.por_setor} chave={(s) => s.setor} vazio="Ninguém entrou nem saiu." colunas={[{ titulo: 'Setor', valor: (s) => s.setor }, { titulo: 'Entraram', direita: true, valor: (s) => s.entradas }, { titulo: 'Saíram', direita: true, valor: (s) => s.saidas }]} /></Bloco>
            <Bloco titulo="Motivos de saída"><TabelaDaGestao linhas={Object.entries(p.rotatividade.por_motivo)} chave={([m]) => m} vazio="Nenhuma saída no ano." colunas={[{ titulo: 'Motivo', valor: ([m]) => m }, { titulo: 'Pessoas', direita: true, valor: ([, n]) => n }]} /></Bloco>
            <Bloco titulo="Quem viu dados de outras pessoas"><TabelaDaGestao linhas={p.leituras} chave={(_, i) => i} vazio="Ninguém ainda." colunas={[{ titulo: 'Quem', valor: (l) => l.quem }, { titulo: 'Viu', valor: (l) => `${LEITURA[l.o_que] ?? l.o_que}${l.de_quem ? ` de ${l.de_quem}` : ''}` }, { titulo: 'Quando', direita: true, valor: (l) => `${diaMesAno(l.quando)} ${l.quando.slice(11, 16)}` }]} /></Bloco>
          </Stack>
        )}
      </CorpoDaGestao>
    </>
  );
}

Pessoas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
