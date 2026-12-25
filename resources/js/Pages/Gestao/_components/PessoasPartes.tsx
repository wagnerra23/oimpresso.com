// Partes da tela de Pessoas: pedidos, setores em árvore, vagas e pesquisa anônima.
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { brl, diaMesAno, enviar, numeroBr, quantos } from './formatos';
import { Bloco, FormularioDaGestao, TabelaDaGestao, type Opcao } from './gestao';

export interface Pedido { id: number; pessoa: string; tipo: string; titulo: string; data: string | null; situacao: string; tem_arquivo: boolean; valor: number | null; recusa: string | null; para_mim: boolean }
export interface DaEquipe { id: string; tipo: 'licenca' | 'ponto'; pessoa: string; o_que: string; de: string; ate: string; motivo: string | null }
export interface No { id: number; nome: string; pessoas: { id: number; nome: string; cargo: string | null; responsavel: boolean }[]; abaixo: No[] }
export interface Vaga { id: number; titulo: string; setor: string | null; situacao: string; prazo: string | null; candidatos: { id: number; nome: string; etapa: string; dados: { contato?: string | null; nota?: string | null } }[] }
export interface Pesquisa { id: number; titulo: string; perguntas: string[]; encerra_em: string | null; respondi: boolean; aberta: boolean; respostas: number | null; medias: number[] | null }

const ETAPAS: Opcao[] = [{ id: 'novo', nome: 'Novo' }, { id: 'entrevista', nome: 'Entrevista' }, { id: 'proposta', nome: 'Proposta' }, { id: 'contratado', nome: 'Contratado' }, { id: 'recusado', nome: 'Recusado' }];

export function PedidosDaPessoa({ pedidos, daEquipe }: { pedidos: Pedido[]; daEquipe: DaEquipe[] }) {
  return (
    <Stack gap={4}>
    {daEquipe.length > 0 && (
      <Bloco titulo="Licenças e ajustes de ponto da equipe" ancora="da-equipe">
        <TabelaDaGestao linhas={daEquipe} chave={(p) => `${p.tipo}-${p.id}`} vazio="" colunas={[
          { titulo: 'Pessoa', valor: (p) => p.pessoa }, { titulo: 'Pedido', valor: (p) => p.o_que }, { titulo: 'Quando', valor: (p) => (p.de === p.ate ? diaMesAno(p.de) : `${diaMesAno(p.de)} a ${diaMesAno(p.ate)}`) }, { titulo: 'Motivo', valor: (p) => p.motivo || '—' },
          { titulo: '', direita: true, valor: (p) => (
            <Inline gap={2} justify="end">
              <Button type="button" size="sm" onClick={() => enviar(`/gestao/pessoas/equipe/${p.tipo}/${p.id}`, { aprova: true })}>Aprovar</Button>
              <FormularioDaGestao botao="Recusar" titulo="Recusar pedido" url={`/gestao/pessoas/equipe/${p.tipo}/${p.id}`} extra={{ aprova: false }} enviar="Recusar" campos={[{ nome: 'motivo', rotulo: 'Motivo', tipo: 'area' }]} />
            </Inline>
          ) }]} />
      </Bloco>
    )}
    <Bloco titulo="Reembolsos e adiantamentos" ancora="pedidos" acao={
      <Inline gap={2} wrap>
        <FormularioDaGestao botao="Pedir reembolso" titulo="Pedir reembolso" url="/gestao/pessoas/pedidos" extra={{ tipo: 'reembolso' }} enviar="Enviar" campos={[{ nome: 'titulo', rotulo: 'O que foi' }, { nome: 'valor', rotulo: 'Valor', tipo: 'numero' }, { nome: 'data', rotulo: 'Data', tipo: 'data' }, { nome: 'arquivo', rotulo: 'Foto do comprovante', tipo: 'arquivo' }]} />
        <FormularioDaGestao botao="Pedir adiantamento" titulo="Pedir adiantamento" descricao="Sai como desconto no resumo do mês." url="/gestao/pessoas/pedidos" extra={{ tipo: 'adiantamento' }} enviar="Enviar" campos={[{ nome: 'titulo', rotulo: 'Motivo' }, { nome: 'valor', rotulo: 'Valor', tipo: 'numero' }, { nome: 'data', rotulo: 'Para quando', tipo: 'data' }]} />
      </Inline>
    }>
      <TabelaDaGestao linhas={pedidos} chave={(p) => p.id} vazio="Nenhum pedido." colunas={[
        { titulo: 'Pessoa', valor: (p) => p.pessoa }, { titulo: 'Pedido', valor: (p) => `${p.tipo === 'reembolso' ? 'Reembolso' : 'Adiantamento'}: ${p.titulo}` }, { titulo: 'Data', valor: (p) => diaMesAno(p.data) }, { titulo: 'Valor', direita: true, valor: (p) => brl(p.valor) },
        { titulo: 'Situação', valor: (p) => (p.situacao === 'aberto' ? 'Esperando' : p.situacao === 'aceito' ? 'Aprovado' : `Recusado: ${p.recusa ?? ''}`) },
        { titulo: '', direita: true, valor: (p) => (
          <Inline gap={2} justify="end">
            {p.tem_arquivo && <Button asChild size="sm" variant="ghost"><a href={`/gestao/pessoas/registros/${p.id}/arquivo`}>Ver foto</a></Button>}
            {p.para_mim && <><Button type="button" size="sm" onClick={() => enviar(`/gestao/pessoas/pedidos/${p.id}`, { aprova: true })}>Aprovar</Button>
              <FormularioDaGestao botao="Recusar" titulo="Recusar pedido" url={`/gestao/pessoas/pedidos/${p.id}`} extra={{ aprova: false }} enviar="Recusar" campos={[{ nome: 'motivo', rotulo: 'Motivo', tipo: 'area' }]} /></>}
          </Inline>
        ) }]} />
    </Bloco>
    </Stack>
  );
}

export function Organograma({ nos }: { nos: No[] }) {
  if (!nos.length) return <p className="py-3 text-sm text-muted-foreground">Nenhum setor cadastrado. O cadastro fica em Pessoas › Departamentos.</p>;
  return (
    <ul className="space-y-2">
      {nos.map((n) => (
        <li key={n.id} className="border-l pl-3">
          <strong className="text-sm">{n.nome}</strong>
          <p className="text-sm text-muted-foreground">{n.pessoas.map((p) => `${p.nome}${p.responsavel ? ' (responsável)' : p.cargo ? ` (${p.cargo})` : ''}`).join(', ') || 'Ninguém neste setor'}</p>
          {n.abaixo.length > 0 && <Organograma nos={n.abaixo} />}
        </li>
      ))}
    </ul>
  );
}

export function Vagas({ vagas, setores, pessoas }: { vagas: Vaga[]; setores: Opcao[]; pessoas: Opcao[] }) {
  return (
    <Stack gap={4}>
      <Inline><FormularioDaGestao botao="Abrir vaga" variante="default" titulo="Abrir vaga" url="/gestao/pessoas/vagas" campos={[{ nome: 'titulo', rotulo: 'Vaga' }, { nome: 'setor_id', rotulo: 'Setor', tipo: 'opcao', opcoes: setores, opcional: true }, { nome: 'descricao', rotulo: 'Descrição', tipo: 'area', opcional: true }, { nome: 'prazo', rotulo: 'Prazo', tipo: 'data', opcional: true }]} /></Inline>
      {vagas.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma vaga.</p>}
      {vagas.map((v) => (
        <Bloco key={v.id} titulo={`${v.titulo}${v.setor ? ` · ${v.setor}` : ''}${v.situacao === 'aberta' ? '' : ` (${v.situacao})`}`} acao={v.situacao === 'aberta' && (
          <FormularioDaGestao botao="Candidato" titulo="Incluir candidato" url={`/gestao/pessoas/vagas/${v.id}/candidatos`} campos={[{ nome: 'nome', rotulo: 'Nome' }, { nome: 'contato', rotulo: 'Contato', opcional: true }, { nome: 'nota', rotulo: 'Nota', tipo: 'area', opcional: true }]} />)}>
          <TabelaDaGestao linhas={v.candidatos} chave={(c) => c.id} vazio="Nenhum candidato." colunas={[
            { titulo: 'Nome', valor: (c) => c.nome }, { titulo: 'Contato', valor: (c) => c.dados.contato ?? '—' }, { titulo: 'Nota', valor: (c) => c.dados.nota ?? '—' }, { titulo: 'Etapa', valor: (c) => ETAPAS.find((e) => e.id === c.etapa)?.nome ?? c.etapa },
            { titulo: '', direita: true, valor: (c) => <FormularioDaGestao botao="Mudar etapa" titulo={c.nome} url={`/gestao/pessoas/candidatos/${c.id}`} campos={[{ nome: 'etapa', rotulo: 'Etapa', tipo: 'opcao', opcoes: ETAPAS, inicial: c.etapa }, { nome: 'user_id', rotulo: 'Cadastro da pessoa', tipo: 'opcao', opcoes: pessoas, opcional: true, quando: (x) => x.etapa === 'contratado' }]} /> }]} />
        </Bloco>
      ))}
    </Stack>
  );
}

export function Pesquisas({ pesquisas, podeAbrir }: { pesquisas: Pesquisa[]; podeAbrir: boolean }) {
  return (
    <Stack gap={4}>
      {podeAbrir && <Inline><FormularioDaGestao botao="Nova pesquisa" variante="default" titulo="Nova pesquisa anônima" descricao="Uma pergunta por linha. Cada pessoa dá uma nota de 0 a 10, e o resultado aparece com cinco respostas ou mais." url="/gestao/pessoas/pesquisas" campos={[{ nome: 'titulo', rotulo: 'Nome' }, { nome: 'perguntas', rotulo: 'Perguntas', tipo: 'area' }, { nome: 'encerra_em', rotulo: 'Termina em', tipo: 'data', opcional: true }]}
        arruma={(v) => ({ ...v, perguntas: String(v.perguntas ?? '').split('\n').map((l) => l.trim()).filter(Boolean) })} /></Inline>}
      {pesquisas.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma pesquisa.</p>}
      {pesquisas.map((p) => (
        <Bloco key={p.id} titulo={p.titulo} acao={p.aberta && !p.respondi
          ? <FormularioDaGestao botao="Responder" titulo={p.titulo} descricao="Sua resposta é guardada sem o seu nome. Nota de 0 a 10." url={`/gestao/pessoas/pesquisas/${p.id}`} enviar="Enviar" campos={p.perguntas.map((q, i) => ({ nome: `n${i}`, rotulo: q, tipo: 'numero' as const }))} arruma={(v) => ({ notas: p.perguntas.map((_, i) => Number(v[`n${i}`])) })} />
          : <span className="text-sm text-muted-foreground">{p.respondi ? 'Você já respondeu' : 'Encerrada'}</span>}>
          {p.respostas === null ? <p className="text-sm text-muted-foreground">{quantos(p.perguntas.length, 'pergunta', 'perguntas')}{p.encerra_em ? `, até ${diaMesAno(p.encerra_em)}` : ''}.</p>
            : p.medias ? <TabelaDaGestao linhas={p.perguntas.map((q, i) => ({ q, m: p.medias?.[i] ?? 0 }))} chave={(l) => l.q} vazio="" colunas={[{ titulo: 'Pergunta', valor: (l) => l.q }, { titulo: `Média de ${p.respostas}`, direita: true, valor: (l) => numeroBr(l.m, 1) }]} />
              : <p className="text-sm text-muted-foreground">{quantos(p.respostas, 'resposta', 'respostas')}. O resultado aparece com cinco, para ninguém ser reconhecido.</p>}
        </Bloco>
      ))}
    </Stack>
  );
}
