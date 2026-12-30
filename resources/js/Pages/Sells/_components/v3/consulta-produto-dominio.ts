/**
 * Regras da consulta "Consultar produto… F3" (UC-V454 e UC-V455): o que a busca pede ao servidor e
 * qual código de fábrica a linha mostra. Nenhum número muda: preço e estoque são os da busca.
 */
import { juntarCamposDaBusca } from '@/Lib/campos-da-busca';
import { parametrosDaBusca } from './tabela-preco-dominio';

/** Quantos produtos a consulta mostra. A busca pede um a mais, para saber se ficou produto de fora. */
export const LIMITE_DA_CONSULTA = 50;

/** Uma opção do filtro: gravando, o id da categoria no cadastro; sem gravar, o nome dela na cena. */
export type OpcaoDeCategoria = { id: string; nome: string };

/** A busca do cadastro começa com 2 letras, ou com uma categoria escolhida. */
export function buscaPronta(termo: string, categoria: string): boolean {
  return termo.trim().length >= 2 || categoria !== '';
}

/** Os parâmetros de `/products/list` para o passo 2 e o F3: os campos que o operador marcou (UC-V459), mais o código de fábrica. */
export function parametrosDaConsulta(termo: string, locationId: number, tabelaId: number | null, categoria: string, campos: string[]): URLSearchParams {
  const q = parametrosDaBusca(termo.trim(), locationId, tabelaId);
  juntarCamposDaBusca(q, campos).append('search_fields[]', 'codigo_fabrica');
  if (categoria) q.set('categoria_id', categoria);
  q.set('limite', String(LIMITE_DA_CONSULTA + 1));
  return q;
}

/**
 * O código que a linha mostra. O produto tem um por fornecedor: vale o que casa com o que foi
 * digitado e, sem isso, o mais recente (o servidor já manda nessa ordem).
 */
export function codigoDeFabrica(codigos: string[], termo: string): string | null {
  const palavras = termo.toLowerCase().split(/\s+/).filter(Boolean);
  return codigos.find((c) => palavras.some((p) => c.toLowerCase().includes(p))) ?? codigos[0] ?? null;
}
