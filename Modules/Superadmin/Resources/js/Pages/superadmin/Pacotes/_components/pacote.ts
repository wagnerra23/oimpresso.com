// O pacote como a tela o lê: textos de preço, ciclo e limite, e a separação entre pacote e contrato.

import { plural } from '../../_components/assinatura';
import { descreverModulo, type ModuloDoPacote } from './modulos';

export interface Pacote {
  id: number;
  nome: string;
  descricao: string;
  preco: number;
  intervalo: string;
  intervalo_count: number;
  trial_dias: number;
  /** Os 4 limites vêm CRUS. `0` = ilimitado, ver `limite()` abaixo. */
  locais: number;
  usuarios: number;
  produtos: number;
  faturas: number;
  ativo: boolean;
  privado: boolean;
  avulso: boolean;
  modulos: string[];
  /** Chave de cada item de `modulos`, na mesma ordem. */
  modulo_chaves: string[];
  /** Assinaturas que apontam para o pacote, vencidas inclusive. Não é número de clientes. */
  assinantes: number;
}

// Formatador de moeda: o VALOR vem do payload, sempre. Não existe literal monetário neste
// arquivo — Tier 0 (memory/proibicoes.md).
const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

/** Plural do intervalo por MAPA explícito, nunca concatenando "s" ("mêses" não existe). */
const INTERVALOS: Record<string, [string, string]> = { months: ['mês', 'meses'], years: ['ano', 'anos'], days: ['dia', 'dias'] };

export function ciclo(p: Pacote): string {
  const [um, varios] = INTERVALOS[p.intervalo] ?? [p.intervalo, p.intervalo];
  return p.intervalo_count === 1 ? um : `${p.intervalo_count} ${varios}`;
}

export const preco = (p: Pacote) => (p.preco === 0 ? 'Grátis' : moeda.format(p.preco));

/**
 * `0` = ILIMITADO. É a convenção do UltimatePOS, escrita no COMMENT da própria coluna. Desenhar
 * `0 locais` seria dizer o oposto do que o dado significa.
 */
function limite(n: number, sing: string, plur: string, ilimitado: string): string {
  return n === 0 ? ilimitado : plural(n, sing, plur);
}

export function limites(p: Pacote): { texto: string; temTeto: boolean }[] {
  return [
    { texto: limite(p.locais, 'local', 'locais', 'locais ilimitados'), temTeto: p.locais > 0 },
    { texto: limite(p.usuarios, 'usuário', 'usuários', 'usuários ilimitados'), temTeto: p.usuarios > 0 },
    { texto: limite(p.produtos, 'produto', 'produtos', 'produtos ilimitados'), temTeto: p.produtos > 0 },
    { texto: limite(p.faturas, 'fatura', 'faturas', 'faturas ilimitadas'), temTeto: p.faturas > 0 },
  ];
}

/** Na linha só cabem os tetos que existem; sem nenhum, "Sem limites". */
export function limitesNaLinha(p: Pacote): string {
  const comTeto = limites(p).filter((l) => l.temTeto);
  return comTeto.length === 0 ? 'Sem limites' : comTeto.map((l) => l.texto).join(', ');
}

export const modulosDe = (p: Pacote): ModuloDoPacote[] => p.modulos.map((rotulo, i) => descreverModulo(p.modulo_chaves[i] ?? rotulo, rotulo));

/**
 * Contrato = pacote de um cliente só. O registro do Office cria um por empresa, sempre com o nome
 * `Contrato <razão social>` (`Connector\...\BusinessController`), e não há coluna que os distinga.
 */
export const ehContrato = (p: Pacote) => /^contrato\s/i.test(p.nome);

/** Dois contratos são iguais quando tudo o que o cliente recebe é igual; nome e descrição não contam. */
function conteudo(p: Pacote): string {
  return JSON.stringify([p.preco, p.intervalo, p.intervalo_count, p.trial_dias, p.locais, p.usuarios, p.produtos, p.faturas, p.ativo, p.privado, p.avulso, [...p.modulo_chaves].sort()]);
}

export type Grupo = [Pacote, ...Pacote[]];

export function agruparIguais(contratos: Pacote[]): Grupo[] {
  const grupos = new Map<string, Grupo>();
  for (const p of contratos) {
    const k = conteudo(p);
    const grupo = grupos.get(k);
    if (grupo) grupo.push(p);
    else grupos.set(k, [p]);
  }
  return [...grupos.values()].sort((a, b) => a.length - b.length);
}

const normalizar = (s: string) => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

/** Busca por nome, descrição ou módulo (nome curto e rótulo), sem acento nem caixa. */
export function casa(p: Pacote, busca: string): boolean {
  const alvo = [p.nome, p.descricao, ...p.modulos, ...modulosDe(p).map((m) => m.nome)].join(' ');
  return normalizar(alvo).includes(normalizar(busca.trim()));
}
