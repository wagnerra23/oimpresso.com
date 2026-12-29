// Casco cobrado junto da venda (regra `casco_na_venda`, US-AP-018). A conta aqui é para a pessoa ver; quem cobra é o
// servidor, que refaz pelo cadastro e recusa se o total da tela não bater.
import { useEffect, useMemo, useState } from 'react';
import { pedir } from '@/Lib/pedir';

export interface LinhaComPeca { variation_id: number | null; name: string; quantity: number | string }
export interface CascoDaPeca { peca: number; nome: string; vendidas: number; trouxe: number; cobrar: number; unitario: number; total: number }
export interface CascoNaTela { itens: CascoDaPeca[]; total: number; metodo: string; trouxe: Record<string, number>; mudarMetodo: (m: string) => void; mudarTrouxe: (peca: number, quantas: number) => void }

/** Quanto de casco: a quantidade vendida menos as velhas que o cliente já entregou. */
export function contaDoCasco(linhas: LinhaComPeca[], valores: Record<string, number>, trouxe: Record<string, number>): CascoDaPeca[] {
  const porPeca = new Map<number, CascoDaPeca>();
  linhas.forEach((l) => {
    const unitario = l.variation_id === null ? 0 : Number(valores[String(l.variation_id)] ?? 0);
    if (l.variation_id === null || !(unitario > 0)) return;
    const c = porPeca.get(l.variation_id) ?? { peca: l.variation_id, nome: l.name, vendidas: 0, trouxe: 0, cobrar: 0, unitario, total: 0 };
    porPeca.set(l.variation_id, { ...c, vendidas: c.vendidas + (Number(l.quantity) || 0) });
  });
  return [...porPeca.values()].map((c) => {
    const velhas = Math.min(c.vendidas, Math.max(0, Number(trouxe[String(c.peca)]) || 0));
    const cobrar = Math.round((c.vendidas - velhas) * 10000) / 10000;
    return { ...c, trouxe: velhas, cobrar, total: Math.round(cobrar * c.unitario * 100) / 100 };
  });
}

/** O que vai com a venda. Vai mesmo zerado: se outra tela acabou de pôr casco na peça, o servidor avisa em vez de não cobrar. */
export function camposDoCasco(ligado: boolean | undefined, casco: CascoNaTela): Record<string, unknown> {
  return ligado ? { casco: { metodo: casco.metodo, total: casco.total, trouxe: Object.fromEntries(casco.itens.filter((i) => i.trouxe > 0).map((i) => [i.peca, i.trouxe])) } } : {};
}

export function useCasco(ligado: boolean | undefined, linhas: LinhaComPeca[]): CascoNaTela {
  const [valores, setValores] = useState<Record<string, number>>({});
  const [trouxe, setTrouxe] = useState<Record<string, number>>({});
  const [metodo, setMetodo] = useState('cash');
  const pecas = ligado ? [...new Set(linhas.map((l) => l.variation_id).filter((v): v is number => v !== null))].sort((a, b) => a - b).join(',') : '';
  useEffect(() => {
    if (pecas === '') { setValores({}); return undefined; }
    let vale = true;
    pedir<{ valores: Record<string, number> }>(`/balcao-de-pecas/cascos?${pecas.split(',').map((p) => `pecas[]=${p}`).join('&')}`)
      .then((r) => { if (vale) setValores(r.valores); }).catch(() => undefined); // sem resposta, o servidor confere ao gravar
    return () => { vale = false; };
  }, [pecas]);
  const itens = useMemo(() => contaDoCasco(linhas, valores, trouxe), [linhas, valores, trouxe]);
  return {
    itens, trouxe, metodo, total: Math.round(itens.reduce((s, i) => s + i.total, 0) * 100) / 100,
    mudarMetodo: setMetodo, mudarTrouxe: (peca, quantas) => setTrouxe((t) => ({ ...t, [String(peca)]: quantas })),
  };
}
