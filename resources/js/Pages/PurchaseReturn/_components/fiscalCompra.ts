// PurchaseReturn · tipos e estado da NF-e de devolução de compra (onda 6 do roteiro Devolução V3.2).
// Fora dos componentes para o Fast Refresh (react-refresh/only-export-components): paridade
// NfeDaDevolucaoCompra::situacaoDaCompra. A tela não calcula imposto; isto é só a escolha da pessoa.

import { useEffect, useState } from 'react';

export interface ParametrosFiscais {
  finalidade: string;
  motivo: string;
  st_modo: string;
  contribuinte_ipi: boolean;
  estorno_pis_cofins: boolean;
  acessorios: boolean;
  itens_nota: Record<string, number>;
}

export interface ItemDaNota {
  n_item: number;
  codigo: string;
  descricao: string;
  quantidade: number;
  quantidade_texto: string;
  unidade: string;
  valor: number;
  valor_texto: string;
  cst: string;
}

/** Paridade NfeDaDevolucaoCompra::situacaoDaCompra (+ `parametros` na gaveta). */
export interface FiscalCompra {
  situacao: 'sem_nota' | 'sem_xml' | 'com_xml';
  chave: string | null;
  motivo: string | null;
  regime: { crt: number; simples: boolean; lucro_real: boolean; mei: boolean; rotulo: string };
  finalidades: Record<string, string>;
  st_modos: Record<string, string>;
  motivos: string[];
  padrao: ParametrosFiscais;
  itens_nota: ItemDaNota[];
  linhas: { purchase_line_id: number; produto: string }[];
  sugestao: Record<string, number>;
  pela_ordem: boolean;
  tem_st_retido: boolean;
  tem_acessorios: boolean;
  tem_pis: boolean;
  parametros?: ParametrosFiscais;
}

/** Os parâmetros com que a tela abre: os gravados (rascunho/ocorrência) ou o padrão do servidor. */
export function parametrosIniciais(fiscal: FiscalCompra, salvos?: Partial<ParametrosFiscais> | null): ParametrosFiscais {
  const base = { ...fiscal.padrao, ...(fiscal.parametros ?? {}), ...(salvos ?? {}) };
  return { ...base, itens_nota: { ...(base.itens_nota ?? {}) } };
}

export interface EscolhaNfe {
  /** Parâmetros a mandar (null: a NF-e não se aplica a esta compra ou a tela está desligada). */
  fiscal: ParametrosFiscais | null;
  emitir: boolean;
}

/** Estado do painel no registro: os parâmetros (do rascunho ou o padrão) e o "emitir ao concluir". */
export function useEscolhaNfe(fiscal: FiscalCompra | null | undefined, salvos: Partial<ParametrosFiscais> | null | undefined) {
  const [valor, setValor] = useState<ParametrosFiscais | null>(fiscal ? parametrosIniciais(fiscal, salvos) : null);
  const [emitir, setEmitir] = useState(true);
  const situacao = fiscal?.situacao ?? null;

  useEffect(() => {
    if (fiscal && valor === null) setValor(parametrosIniciais(fiscal, salvos));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fiscal]);

  const escolha: EscolhaNfe = {
    fiscal: situacao === 'com_xml' ? valor : null,
    emitir: situacao === 'com_xml' && emitir,
  };

  return { valor, setValor, emitir, setEmitir, escolha };
}
