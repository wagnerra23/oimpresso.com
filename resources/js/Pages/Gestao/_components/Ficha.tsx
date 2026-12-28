// Ficha de uma pessoa: registros, férias e o que o gestor pode lançar.
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { apagar, brl, diaMesAno, enviar, numeroBr } from './formatos';
import { Bloco, FormularioEmJanela, TabelaDaGestao, type Opcao } from './gestao';

export interface Registro { id: number; tipo: string; titulo: string; data: string | null; vence_em: string | null; situacao: string; tem_arquivo: boolean; dados: Record<string, unknown> }
export interface Periodo { inicio: string; fim: string; concessivo_fim: string; dias_direito: number; dias_gozados: number; dias_vendidos: number; saldo: number; faltas_injustificadas: number }

const TIPOS: Record<string, string> = { documento: 'Documento', leitura: 'Para ler', treinamento: 'Treinamento', avaliacao: 'Avaliação', cargo: 'Cargo e salário', entrada: 'Entrada', saida: 'Saída', reembolso: 'Reembolso', adiantamento: 'Adiantamento' };
const SITUACAO: Record<string, string> = { aberto: 'Aberto', feito: 'Feito', aceito: 'Confirmado', recusado: 'Recusado' };

function detalhe(r: Registro): string {
  const d = r.dados as { media?: number; criterios?: { nome: string; nota: number }[]; salario?: number; salario_antes?: number; cargo_antes?: string; motivo?: string; valor?: number; comentario?: string };
  return [
    d.media !== undefined && `Média ${numeroBr(d.media, 1)} (${(d.criterios ?? []).map((c) => `${c.nome} ${numeroBr(c.nota, 1)}`).join(', ')})`,
    d.cargo_antes && `antes: ${d.cargo_antes}`, d.salario !== undefined && `de ${brl(d.salario_antes)} para ${brl(d.salario)}`, d.valor !== undefined && brl(d.valor), d.motivo, d.comentario,
  ].filter(Boolean).join(' · ');
}

export function Ficha({ pessoa, nome, propria, pode, registros, periodos, cargos, motivos }: {
  pessoa: number; nome: string; propria: boolean; pode: { gestor: boolean; editar: boolean; apagar: boolean; salario: boolean }; registros: Registro[]; periodos: Periodo[]; cargos: Opcao[]; motivos: string[];
}) {
  const { pedir, dialogo } = useConfirmarAcao();
  const lanca = !propria && pode.gestor;
  return (
    <Stack gap={4}>
      <Bloco titulo={nome || 'Ficha'} ancora="ficha" acao={
        <Inline gap={2} wrap>
          {lanca && <>
            <FormularioEmJanela botao="Registrar" titulo={`Registro de ${nome}`} url="/gestao/pessoas/registros" extra={{ pessoa }} campos={[
              { nome: 'tipo', rotulo: 'Tipo', tipo: 'opcao', inicial: 'documento', opcoes: ['documento', 'leitura', 'treinamento'].map((t) => ({ id: t, nome: TIPOS[t] ?? t })) }, { nome: 'titulo', rotulo: 'Nome' }, { nome: 'data', rotulo: 'Data', tipo: 'data', opcional: true },
              { nome: 'vence_em', rotulo: 'Vence em', tipo: 'data', opcional: true, ajuda: 'Avisa 30 dias antes' }, { nome: 'arquivo', rotulo: 'Arquivo', tipo: 'arquivo', opcional: true }, { nome: 'comentario', rotulo: 'Nota', tipo: 'area', opcional: true }]} />
            <FormularioEmJanela botao="Avaliar" titulo={`Avaliar ${nome}`} descricao="Um critério por linha, com a nota de 0 a 10 no fim. Exemplo: Prazo 8" url="/gestao/pessoas/registros" extra={{ pessoa, tipo: 'avaliacao' }}
              campos={[{ nome: 'titulo', rotulo: 'Período' }, { nome: 'criterios', rotulo: 'Critérios e notas', tipo: 'area' }, { nome: 'comentario', rotulo: 'Comentário', tipo: 'area', opcional: true }]}
              arruma={(v) => ({ ...v, criterios: String(v.criterios ?? '').split('\n').map((l) => l.trim().match(/^(.+?)[\s:]+(\d+(?:[.,]\d+)?)$/)).filter((m) => m !== null).map((m) => ({ nome: m[1], nota: Number((m[2] ?? '0').replace(',', '.')) })) })} />
            <FormularioEmJanela botao="Entrada ou saída" titulo={`Lista de ${nome}`} descricao="Cria as tarefas com responsável e prazo." url="/gestao/pessoas/listas" extra={{ pessoa }} enviar="Criar" campos={[
              { nome: 'tipo', rotulo: 'Lista', tipo: 'opcao', inicial: 'entrada', opcoes: [{ id: 'entrada', nome: 'Entrada' }, { id: 'saida', nome: 'Saída' }] }, { nome: 'data', rotulo: 'Data', tipo: 'data' },
              { nome: 'motivo', rotulo: 'Motivo da saída', tipo: 'opcao', opcoes: motivos.map((m) => ({ id: m, nome: m })), quando: (v) => v.tipo === 'saida' }]} />
          </>}
          {lanca && pode.editar && <FormularioEmJanela botao="Cargo ou salário" titulo={`Mudança de ${nome}`} descricao="Vale a partir da data. O valor de antes fica no histórico." url="/gestao/pessoas/cargo" extra={{ pessoa }} campos={[
            { nome: 'a_partir_de', rotulo: 'A partir de', tipo: 'data' }, { nome: 'cargo_id', rotulo: 'Novo cargo', tipo: 'opcao', opcoes: cargos, opcional: true }, ...(pode.salario ? [{ nome: 'salario', rotulo: 'Novo salário', tipo: 'numero' as const, opcional: true }] : []), { nome: 'motivo', rotulo: 'Motivo' }]} />}
          <Button asChild size="sm" variant="outline"><a href={`/gestao/pessoas/${pessoa}/dados`}>Baixar {propria ? 'meus dados' : 'os dados'}</a></Button>
          {lanca && pode.apagar && <Button type="button" size="sm" variant="ghost" onClick={() => pedir({ titulo: `Apagar dados de ${nome}?`, descricao: 'Apaga contato, endereço, redes, família e banco de quem já saiu. Ponto, folha e documentos de trabalho ficam, porque a lei manda guardar. Não dá para desfazer.', rotuloConfirmar: 'Apagar', perigo: true, onConfirmar: () => apagar(`/gestao/pessoas/${pessoa}/dados`) })}>Apagar dados</Button>}
        </Inline>
      }>
        <TabelaDaGestao linhas={registros} chave={(r) => r.id} vazio="Nenhum registro." colunas={[
          { titulo: 'Tipo', valor: (r) => TIPOS[r.tipo] ?? r.tipo }, { titulo: 'O quê', valor: (r) => <>{r.titulo}{detalhe(r) && <span className="block text-xs text-muted-foreground">{detalhe(r)}</span>}</> }, { titulo: 'Data', valor: (r) => diaMesAno(r.data) }, { titulo: 'Vence', valor: (r) => diaMesAno(r.vence_em) },
          { titulo: 'Situação', valor: (r) => SITUACAO[r.situacao] ?? r.situacao },
          { titulo: '', direita: true, valor: (r) => (
            <Inline gap={2} justify="end">
              {r.tem_arquivo && <Button asChild size="sm" variant="ghost"><a href={`/gestao/pessoas/registros/${r.id}/arquivo`}>Abrir</a></Button>}
              {r.situacao === 'aberto' && (r.tipo === 'leitura' ? propria : lanca && ['entrada', 'saida', 'treinamento'].includes(r.tipo)) && <Button type="button" size="sm" variant="outline" onClick={() => enviar(`/gestao/pessoas/registros/${r.id}/concluir`)}>{r.tipo === 'leitura' ? 'Li e entendi' : 'Feito'}</Button>}
            </Inline>
          ) }]} />
      </Bloco>
      {periodos.length > 0 && (
        <Bloco titulo="Saldo de férias" ancora="saldo">
          <TabelaDaGestao linhas={periodos} chave={(f) => f.inicio} vazio="" colunas={[
            { titulo: 'Período', valor: (f) => `${diaMesAno(f.inicio)} a ${diaMesAno(f.fim)}` }, { titulo: 'Direito', direita: true, valor: (f) => f.dias_direito }, { titulo: 'Tirados', direita: true, valor: (f) => f.dias_gozados }, { titulo: 'Vendidos', direita: true, valor: (f) => f.dias_vendidos }, { titulo: 'Saldo', direita: true, valor: (f) => f.saldo }, { titulo: 'Tirar até', direita: true, valor: (f) => diaMesAno(f.concessivo_fim) },
            { titulo: '', direita: true, valor: (f) => (lanca && f.saldo > 0 ? <FormularioEmJanela botao="Vender" titulo="Vender férias" descricao={`Até ${Math.floor(f.dias_direito / 3)} dias deste período, um terço do direito.`} url="/gestao/pessoas/ferias/venda" extra={{ pessoa, periodo: f.inicio }} campos={[{ nome: 'dias', rotulo: 'Dias', tipo: 'numero' }]} /> : null) }]} />
        </Bloco>
      )}
      {dialogo}
    </Stack>
  );
}
