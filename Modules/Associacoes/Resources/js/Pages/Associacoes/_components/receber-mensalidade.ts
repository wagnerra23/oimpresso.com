// O que "Marcar como pago" vai baixar, dito em palavras. Sem React, para a tela e o teste.
import { moedaBR } from './mensalidade-formato';

export interface ProximaMensalidade { id: number; vencimento: string; valor: number }
export interface QuemPaga { id: number; nome: string; proxima?: ProximaMensalidade | null }

const dataBR = (iso: string) => iso.split('-').reverse().join('/');

/** O que o diálogo diz: `adiantado` só quando ninguém da seleção deve nada. */
export function resumoDoRecebimento(quem: QuemPaga[]): { adiantado: boolean; titulo: string; texto: string } {
  const semDever = quem.filter((q) => q.proxima);
  const adiantado = quem.length > 0 && semDever.length === quem.length;
  const nomes = quem.length === 1 ? quem[0]!.nome : `${quem.length} associadas`;
  if (adiantado) {
    const total = semDever.reduce((s, q) => s + q.proxima!.valor, 0);
    return {
      adiantado,
      titulo: `Receber adiantado de ${nomes}?`,
      texto: quem.length === 1
        ? `Não há mensalidade vencida nem deste mês. Esta é a de ${dataBR(quem[0]!.proxima!.vencimento)}, de ${moedaBR(total)}.`
        : `Ninguém da seleção deve mensalidade. Entra a próxima de cada uma, no total de ${moedaBR(total)}.`,
    };
  }
  return {
    adiantado,
    titulo: `Marcar como pago: ${nomes}`,
    texto: `Baixa no Financeiro o que venceu e a mensalidade deste mês. A do mês que vem continua em aberto.${semDever.length > 0 ? ` ${semDever.length === 1 ? '1 da seleção não deve nada e fica' : `${semDever.length} da seleção não devem nada e ficam`} de fora.` : ''}`,
  };
}
