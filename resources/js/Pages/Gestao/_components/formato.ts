import type { Celula, Coluna, Valor } from './tipos';

const MOEDA = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const NUMERO = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });

/** Data e hora chegam prontas no fuso da empresa: aqui só se troca a ordem, sem converter fuso. */
export function mostrar(valor: Valor | undefined, tipo: Coluna['tipo'] = 'texto'): string {
  if (valor === null || valor === undefined || valor === '') return '—';
  if (typeof valor === 'boolean') return valor ? 'Sim' : 'Não';
  if (tipo === 'moeda') return MOEDA.format(Number(valor));
  if (tipo === 'percentual') return `${NUMERO.format(Number(valor))}%`;
  if (tipo === 'numero') return NUMERO.format(Number(valor));
  if (tipo === 'data' || tipo === 'data_hora') {
    const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/.exec(String(valor));
    if (!m) return String(valor);
    return `${m[3]}/${m[2]}/${m[1]}${tipo === 'data_hora' && m[4] ? ` ${m[4]}` : ''}`;
  }
  return String(valor);
}

export const texto = (c: Celula | undefined, tipo?: Coluna['tipo']): string =>
  c !== null && typeof c === 'object' ? c.texto : mostrar(c, tipo);

/** `/x/{id}/y` com os campos da linha no lugar das chaves. */
export const montarUrl = (url: string, linha?: Record<string, Celula>): string =>
  url.replace(/\{(\w+)\}/g, (_, k: string) => encodeURIComponent(texto(linha?.[k])));
