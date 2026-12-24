// O que uma ação pergunta e como a resposta vai para o servidor. O desenho fica no AcaoDialog.
import type { Resposta } from './api';
import type { Opcao, TipoDeBusca } from './EscolhaRemota';

export type Valores = Record<string, unknown>;

export interface Campo {
  nome: string;
  rotulo: string;
  tipo: 'texto' | 'area' | 'inteiro' | 'decimal' | 'dinheiro' | 'data' | 'datahora' | 'hora' | 'sim' | 'lista' | 'busca' | 'itens';
  inicial?: unknown;
  obrigatorio?: boolean;
  ajuda?: string;
  opcoes?: Array<{ valor: string; nome: string; nota?: string }>;
  busca?: TipoDeBusca;
  max?: number;
  /** Ocupa meia linha. */
  meia?: boolean;
  /** Só aparece (e só é enviado) quando a condição vale. */
  se?: (v: Valores) => boolean;
}

export interface Acao {
  titulo: string;
  descricao?: string;
  campos?: Campo[];
  confirmar: string;
  destrutivo?: boolean;
  url: string;
  /** Quando o endereço depende do que foi escolhido (o cliente do contrato novo). */
  urlDe?: (v: Valores) => string;
  metodo?: 'POST' | 'PUT' | 'PATCH';
  /** Transforma os valores no corpo do pedido. Sem ela, vai o que está no formulário. */
  corpo?: (v: Valores) => unknown;
  aoTerminar?: (r: Resposta) => void;
}

/** O que o servidor espera: campo em branco vai nulo, número vai número, escolha vai o id. */
export function paraEnviar(campos: Campo[], v: Valores): Valores {
  return Object.fromEntries(campos.filter((c) => !c.se || c.se(v)).map((c) => {
    const x = v[c.nome];
    if (c.tipo === 'busca') return [c.nome, (x as Opcao | null)?.id ?? null];
    if (c.tipo === 'itens') return [c.nome, (x as string[]).map(Number)];
    if (c.tipo === 'inteiro') return [c.nome, x === '' || x === null ? null : Number(x)];
    return [c.nome, x === '' ? null : x];
  }));
}
