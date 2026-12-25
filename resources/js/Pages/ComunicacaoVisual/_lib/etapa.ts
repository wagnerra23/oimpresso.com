/** Nome das etapas da OS e o que a tela pergunta antes de seguir. Quem decide o que pode é a API (`OrdemController::avancar`). */

import type { PedidoConfirmacao } from '@/Hooks/useConfirmarAcao';

export const ETAPAS: Array<[string, string]> = [
  ['arte', 'Arte'],
  ['producao', 'Produção'],
  ['finalizando', 'Acabamento'],
  ['entrega', 'Pronta para entrega'],
  ['instalacao', 'Instalação'],
  ['concluida', 'Entregue'],
  ['cancelada', 'Cancelada'],
];
export const ROTULO_ETAPA: Record<string, string> = Object.fromEntries(ETAPAS);

/** Rótulo do botão que leva a OS para a etapa `para`. */
export const rotuloAcao = (para: string) => (para === 'concluida' ? 'Marcar entregue' : para === 'entrega' ? 'Marcar pronta para entrega' : `Mandar para ${ROTULO_ETAPA[para] ?? para}`);

/** "Parada há 0 dias" não diz nada: no primeiro dia é "desde hoje". */
export const paradaHa = (dias: number) => (dias <= 0 ? 'desde hoje' : `há ${dias} ${dias === 1 ? 'dia' : 'dias'}`);

/** A API respondeu "falta isto, seguir assim mesmo?": a pessoa lê e decide. */
export const perguntaDeSeguir = (etapa: string, mensagem: string, onConfirmar: () => void): PedidoConfirmacao => {
  const acao = etapa === 'concluida' ? 'Entregar' : 'Seguir';
  return { titulo: `${acao} assim mesmo?`, descricao: `${mensagem.replace(/ (Entregar|Seguir) assim mesmo\?$/, '')} Se seguir, fica anotado em "O que mudou".`, rotuloConfirmar: `${acao} assim mesmo`, onConfirmar };
};
