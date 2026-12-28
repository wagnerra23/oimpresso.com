// Leve N pague M e cupom na venda (UC-VLOJ-200 a 214). A CONTA é do servidor (`POST /sells/descontos-da-loja`,
// App\Services\Loja\DescontosDaLoja): aqui só se pede, se mostra e se manda junto da venda o que foi mostrado. Ao gravar, o
// servidor refaz a conta e recusa se der outro valor.
import { useEffect, useMemo, useState } from 'react';

/** Prop `descontosDaLoja` do servidor; nula com as chaves `leve_pague` e `cupom` desligadas. */
export interface DescontosDaLojaProps { levePague: boolean; cupom: boolean }

export interface CampanhaUsada { id: number; nome: string; leva: number; paga: number; pecas: number; gratis: number; desconto: number }
export interface CupomAvaliado { ok: boolean; codigo: string; motivo: string | null; mensagem: string | null; desconto: number; valor_cheio: number }
export interface ContaDaLoja { leve_pague: { desconto: number; campanhas: CampanhaUsada[] }; cupom: CupomAvaliado | null }

interface LinhaDaVenda { variation_id: number | null; quantity: number; unit_price: number; discount: number; discount_type: 'fixed' | 'percentage' }
interface VendaAberta {
  products: LinhaDaVenda[]; location_id: number | null; price_group_id: number | null; contact_id: number;
  discount_type: string; discount_amount: number; cupom_codigo?: string;
}

const SEM_CONTA: ContaDaLoja = { leve_pague: { desconto: 0, campanhas: [] }, cupom: null };

/** O que a conta precisa saber do carrinho. Mudou isto, pede de novo. */
export function pedidoDaConta(v: VendaAberta) {
  return {
    products: v.products.map((p) => ({
      variation_id: p.variation_id, quantity: p.quantity, unit_price: p.unit_price,
      line_discount_type: p.discount_type ?? 'fixed', line_discount_amount: p.discount,
    })),
    location_id: v.location_id, price_group: v.price_group_id, contact_id: v.contact_id,
    discount_type: v.discount_type, discount_amount: v.discount_amount, cupom_codigo: (v.cupom_codigo ?? '').trim(),
  };
}

/** Os campos que vão com a venda. Vazio com as chaves desligadas: o pedido sai igual ao de sempre. */
export function camposDosDescontosDaLoja(props: DescontosDaLojaProps | null, conta: ContaDaLoja): Record<string, unknown> {
  if (!props) return {};
  const cupom = conta.cupom?.ok ? conta.cupom : null;
  return {
    ...(props.levePague ? { leve_pague_desconto: conta.leve_pague.desconto } : {}),
    cupom_codigo: cupom?.codigo ?? '',
    cupom_desconto: cupom?.desconto ?? 0,
  };
}

function csrf(): string {
  return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

export function useDescontosDaLoja(props: DescontosDaLojaProps | null, venda: VendaAberta) {
  const pedido = useMemo(
    () => (props && venda.products.length > 0 ? JSON.stringify(pedidoDaConta(venda)) : ''),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [props, venda.products, venda.location_id, venda.price_group_id, venda.contact_id, venda.discount_type, venda.discount_amount, venda.cupom_codigo],
  );
  const [resposta, setResposta] = useState<{ pedido: string; conta: ContaDaLoja; erro: boolean }>({ pedido: '', conta: SEM_CONTA, erro: false });

  useEffect(() => {
    if (pedido === '') return;
    const cancela = new AbortController();
    const espera = setTimeout(() => {
      fetch('/sells/descontos-da-loja', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        credentials: 'same-origin', body: pedido, signal: cancela.signal,
      })
        .then((r) => (r.ok ? (r.json() as Promise<ContaDaLoja>) : Promise.reject(new Error(String(r.status)))))
        .then((conta) => setResposta({ pedido, conta, erro: false }))
        .catch(() => { if (!cancela.signal.aborted) setResposta({ pedido, conta: SEM_CONTA, erro: true }); });
    }, 200);
    return () => { clearTimeout(espera); cancela.abort(); };
  }, [pedido]);

  // Enquanto a conta nova não chega, vale a anterior na tela e o botão de salvar espera (ver `calculando`).
  const conta = pedido === '' ? SEM_CONTA : resposta.conta;
  return {
    conta,
    levePague: conta.leve_pague.desconto,
    cupom: conta.cupom?.ok ? conta.cupom.desconto : 0,
    calculando: pedido !== '' && resposta.pedido !== pedido,
    erro: pedido !== '' && resposta.erro,
  };
}
