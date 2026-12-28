// US-RB-072 — o que a tela Contratos, o bloco da assinatura e a página do cliente têm em comum.

import { falar } from '@/Lib/chamados';

export const centavosEmReais = (centavos: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(centavos / 100);

/** '2031-01-20' → '20/01/2031', sem passar por Date (fuso). */
export const dia = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '');

export const mesAno = (m: string) => m.split('-').reverse().join('/');

export type Valores = Record<string, string | number | boolean | null>;

export function chamar<T>(caminho: string, corpo?: FormData | Record<string, unknown>) {
  return falar<T & { msg?: string }>(`/recurring-billing/${caminho}`, corpo, undefined, {
    403: 'Seu usuário não pode fazer isso.',
    404: 'Este contrato não está mais disponível.',
    413: 'O arquivo é grande demais.',
  });
}

/** Um campo do formulário de uma ação. `dinheiro` guarda centavos. */
export interface Campo {
  nome: string;
  rotulo: string;
  tipo: 'texto' | 'dinheiro' | 'numero' | 'percentual' | 'data' | 'mes' | 'escolha' | 'simnao' | 'cliente';
  opcoes?: Array<[string, string]>;
  obrigatorio?: boolean;
  dica?: string;
  /** `cliente`: o nome de quem já está escolhido. */
  escolhido?: string | null;
  /** Só aparece quando os valores atuais passam. */
  quando?: (v: Valores) => boolean;
}

export interface Acao {
  chave: string;
  titulo: string;
  texto?: string;
  campos: Campo[];
  /** O servidor calcula e mostra antes de aplicar. */
  previa?: boolean;
  /** Manda uma chave criada ao abrir o formulário: o mesmo envio, repetido pela rede, vale uma vez. */
  umaVez?: boolean;
  confirmar: string;
  perigosa?: boolean;
}
