// O que a ficha do item e os registros da OS querem dizer, em palavras de quem atende.
import type { ServiceOrderItemDto } from '../../ServiceOrders/_components/ServiceOrderItemRow';
import { dia, duracao, reais, sim, type EventoDaOs, type FichaDoItem, type RecursosDaOs } from './tipos';

const CONDICAO = { original: 'original', paralela: 'paralela', recondicionada: 'recondicionada', usada: 'usada' };
const VELHA = { entregue: 'velha entregue ao cliente', dispensada: 'cliente dispensou a velha', casco: 'velha vai como casco', descarte: 'velha para descarte' };

/** O que vale saber do item, em poucas palavras. O que pede atenção vem primeiro e com outra cor. */
export function notasDoItem(item: ServiceOrderItemDto, f: FichaDoItem, d: RecursosDaOs, hoje = new Date()): { alerta: string[]; normal: string[] } {
  const alerta: string[] = [];
  const normal: string[] = [];
  const iso = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`;
  const falta = d.faltas?.find((x) => x.item === item.id && (f.origem !== 'encomenda' || !!f.recebido_em));
  const separado = Number(f.reservado_qtd);
  const t = d.tempos?.find((x) => x.item === item.id);
  const rodando = d.andamento.filter((x) => x.item === item.id).map((x) => d.nomes.pessoas[x.user_id]).filter(Boolean);
  if (sim(f.seguranca)) normal.push('segurança');
  if (falta) alerta.push(`faltam ${falta.faltou.toLocaleString('pt-BR')} no estoque`);
  if (f.origem === 'cliente') normal.push('peça do cliente');
  if (f.condicao) normal.push(CONDICAO[f.condicao]);
  if (!f.recebido_em && (f.origem === 'encomenda' || (item.tipo === 'servico_terceiro' && f.previsto_para))) {
    const atrasada = !!f.previsto_para && f.previsto_para.slice(0, 10) < iso;
    (atrasada ? alerta : normal).push(f.previsto_para ? `${atrasada ? 'era para' : 'chega em'} ${dia(f.previsto_para).slice(0, 5)}` : 'encomendada, sem data');
  }
  if (f.recebido_em) normal.push(`chegou em ${dia(f.recebido_em).slice(0, 5)}`);
  // Custo acima do orçado: na compra que dá entrada sozinha não há clique, e o aviso só chega a alguém por aqui.
  if (!d.fechada && f.recebido_em && Number(f.custo_previsto) > 0 && Number(f.custo) > Number(f.custo_previsto)) alerta.push('custou acima do orçado');
  if (separado > 0) normal.push(separado >= Number(item.quantidade) ? 'separada' : `${separado.toLocaleString('pt-BR')} de ${Number(item.quantidade).toLocaleString('pt-BR')} separadas`);
  if (f.defeito_em) alerta.push('veio com defeito');
  if (Number(f.casco_valor) > 0 && !f.casco_devolvido_em) alerta.push('casco por devolver');
  if (rodando.length > 0) normal.push(`em andamento: ${rodando.join(', ')}`);
  else if (f.mecanico_id) normal.push(d.nomes.pessoas[f.mecanico_id] ?? '');
  if (t) (t.estourou ? alerta : normal).push(t.feito > 0 ? `${duracao(t.feito)} de ${duracao(t.previsto)}` : `previsto ${duracao(t.previsto)}`);
  if (f.garantia_dias || f.garantia_km) normal.push(`garantia de ${[f.garantia_dias ? `${f.garantia_dias} dias` : '', f.garantia_km ? `${f.garantia_km.toLocaleString('pt-BR')} km` : ''].filter(Boolean).join(' ou ')}`);
  if (f.cobrado_em) normal.push('já cobrado');
  if (f.peca_velha) normal.push(VELHA[f.peca_velha]);
  if (f.posicao) normal.push(f.posicao);
  if (f.numero_serie) normal.push(`série ${f.numero_serie}`);
  return { alerta, normal: normal.filter(Boolean) };
}

const MEIO: Record<string, string> = { balcao: 'no balcão', telefone: 'por telefone', mensagem: 'por mensagem', email: 'por e-mail' };

/** Cada registro das funções em palavras de quem atende. Tipo desconhecido não some: aparece pelo nome. */
export function eventoEmPalavras(e: EventoDaOs, veValores: boolean): { titulo: string; detalhe?: string } {
  const t = (k: string) => (typeof e.dados[k] === 'string' || typeof e.dados[k] === 'number' ? String(e.dados[k]) : '');
  const v = (k: string) => (veValores && e.dados[k] !== null && e.dados[k] !== undefined ? reais(Number(e.dados[k])) : '');
  const junta = (...x: string[]) => x.filter(Boolean).join(' · ') || undefined;
  switch (e.tipo) {
    case 'aprovacao': return { titulo: `${t('nome')} aprovou ${MEIO[t('meio')] ?? ''}`.trim(), detalhe: junta(v('total')) };
    case 'aprovacao_dispensada': return { titulo: 'Aprovação dispensada pelo contrato', detalhe: junta(v('total')) };
    case 'desconto': return { titulo: 'Desconto', detalhe: junta(v('valor'), t('motivo')) };
    case 'reaberta': return { titulo: 'OS reaberta', detalhe: junta(t('motivo')) };
    case 'encerrada': return { titulo: 'Encerrada sem terminar', detalhe: junta(t('motivo')) };
    case 'entrega_liberada': return { titulo: 'Entrega liberada sem receber', detalhe: junta(t('motivo'), v('falta') && `faltava ${v('falta')}`) };
    case 'qualidade': return { titulo: e.dados.aprovada ? 'Qualidade conferida' : 'Qualidade: precisa refazer', detalhe: junta(t('obs')) };
    case 'teste_de_rua': return { titulo: `Teste de rua de ${t('rodou')} km`, detalhe: junta(t('obs')) };
    case 'ocorrencia': return { titulo: t('tipo') === 'objeto' ? 'Reclamação: objeto sumiu' : 'Reclamação: dano no veículo', detalhe: junta(t('descricao'), t('objetos_na_entrada') && `na entrada: ${t('objetos_na_entrada')}`) };
    case 'retorno': return { titulo: `Voltou: OS ${t('os')}, ${t('tipo') === 'garantia' ? 'na garantia' : 'serviço cobrado'}`, detalhe: junta(t('motivo')) };
    case 'peca_com_defeito': return { titulo: 'Peça com defeito', detalhe: junta(t('motivo'), Number(e.dados.recuperado) > 0 ? v('recuperado') && `devolvido ${v('recuperado')}` : '') };
    case 'glosa': return { titulo: 'A seguradora pagou a menos', detalhe: junta(v('valor'), t('quem_paga') === 'cliente' ? 'cobrado do cliente' : 'a oficina assumiu', t('motivo')) };
    case 'contestacao': return { titulo: `${t('quem')} contestou a OS`, detalhe: junta(t('motivo')) };
    case 'contestacao_resolvida': return { titulo: 'Contestação resolvida', detalhe: junta(t('resposta')) };
    case 'relato': return { titulo: `Relatado por ${t('quem')}`, detalhe: junta(t('texto')) };
    case 'conversa': return { titulo: 'Conversa do WhatsApp ligada à OS' };
    default: return { titulo: e.tipo.replace(/_/g, ' ') };
  }
}
