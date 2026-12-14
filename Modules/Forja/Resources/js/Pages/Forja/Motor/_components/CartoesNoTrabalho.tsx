// Os cartões do gerente dentro da tela do trabalho (onda D · UC-MOTOR-300..310): a gaveta da venda e do
// orçamento, a ficha da OS na Produção e o orçamento da gráfica. O dono decide ali mesmo, sem ir ao motor.
//
// Dois passos, cada um com o seu dono:
//  1. `fonte` é o endereço da própria tela (GET /sells/{id}/cartoes-do-gerente,
//     /producao/ordens/{id}/cartoes-do-gerente, /comunicacao-visual/orcamentos/{id}/cartoes-do-gerente; nas compras,
//     /purchase-order/cartoes-do-gerente, /purchase-requisition/cartoes-do-gerente e /compras/cartoes-do-gerente), que
//     diz QUAIS cartões são do trabalho pelo contrato do núcleo `CartoesDoTrabalho`;
//  2. com os ids, o motor devolve o cartão completo, com a mensagem exata e o hash
//     (GET /forja/motor/cartoes-do-trabalho?ids[]=), e a decisão vai pelo POST /forja/motor/{id}/decidir de
//     sempre, pelo DecisaoDoCartao (o mesmo do título a receber).
// Quem não é dono recebe lista vazia (passo 1) ou 403 (passo 2): nada aparece. Depois de decidir, o cartão
// é relido e mostra em que pé ficou (parqueado, recusado, aprovado) até a tela ser aberta de novo.

import { useCallback, useEffect, useState } from 'react';
import { Stack } from '@/Components/layout';
import DecisaoDoCartao from './DecisaoDoCartao';
import type { Cartao, MotivoRecusa } from './tipos';

/** Um cartão como a tela do trabalho o lista (contrato `App\Contracts\Motor\CartoesDoTrabalho`). */
export type CartaoDoTrabalho = {
  id: number;
  origem: 'venda' | 'op' | 'orcamento_grafica' | 'os_grafica' | 'pedido_compra' | 'estoque_minimo' | string;
  ref_id: number;
  titulo: string;
  motivo: string | null;
  proposta: string;
  estado: 'proposta' | 'aprovada' | string;
  estado_rotulo: string;
  url: string;
};

type DoMotor = { cartoes: Cartao[]; envio_ligado: boolean; motivos_recusa: MotivoRecusa[] };

const CABECALHOS = { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } } as const;

async function listar(fonte: string, sinal: AbortSignal): Promise<CartaoDoTrabalho[]> {
  const r = await fetch(fonte, { ...CABECALHOS, signal: sinal });
  // 403/404 ou sessão vencida: o cartão é um extra da tela, então some em silêncio.
  if (!r.ok) return [];
  const d = (await r.json().catch(() => null)) as { cartoes?: CartaoDoTrabalho[] } | null;
  return Array.isArray(d?.cartoes) ? d.cartoes : [];
}

async function completos(ids: number[], sinal: AbortSignal): Promise<DoMotor | null> {
  const q = new URLSearchParams();
  ids.forEach((id) => q.append('ids[]', String(id)));
  const r = await fetch(`/forja/motor/cartoes-do-trabalho?${q.toString()}`, { ...CABECALHOS, signal: sinal });
  if (!r.ok) return null;
  const d = (await r.json().catch(() => null)) as DoMotor | null;
  return d && Array.isArray(d.cartoes) ? d : null;
}

/** De que parte do trabalho o cartão fala, quando a tela junta mais de uma (a venda e as OS dela). */
export function rotuloDaOrigem(c: Pick<CartaoDoTrabalho, 'origem' | 'ref_id'>): string {
  switch (c.origem) {
    case 'op':
      return `OP ${c.ref_id}`;
    case 'os_grafica':
      return `OS ${c.ref_id}`;
    case 'orcamento_grafica':
      return 'Orçamento';
    case 'pedido_compra':
      return 'Pedido de compra';
    case 'estoque_minimo':
      return 'Estoque mínimo';
    default:
      return 'Venda';
  }
}

const ignorarAbort = (e: unknown) => e instanceof DOMException && e.name === 'AbortError';

export default function CartoesNoTrabalho({ fonte, enabled = true }: { fonte: string; enabled?: boolean }) {
  const [lista, setLista] = useState<CartaoDoTrabalho[]>([]);
  const [doMotor, setDoMotor] = useState<DoMotor | null>(null);
  const [versao, setVersao] = useState(0);
  const reler = useCallback(() => setVersao((v) => v + 1), []);

  // Outro trabalho: os cartões anteriores somem na hora.
  useEffect(() => {
    setLista([]);
    setDoMotor(null);
    if (!enabled || !fonte) return;
    const ctrl = new AbortController();
    listar(fonte, ctrl.signal)
      .then(setLista)
      .catch((e: unknown) => {
        if (!ignorarAbort(e)) setLista([]);
      });
    return () => ctrl.abort();
  }, [fonte, enabled]);

  // Os ids do trabalho ficam fixos enquanto a tela está aberta: depois de decidir, o mesmo cartão é
  // relido (com o estado novo), sem piscar.
  const ids = lista.map((c) => c.id).join(',');
  useEffect(() => {
    if (ids === '') return;
    const ctrl = new AbortController();
    completos(ids.split(',').map(Number), ctrl.signal)
      .then(setDoMotor)
      .catch((e: unknown) => {
        if (!ignorarAbort(e)) setDoMotor(null);
      });
    return () => ctrl.abort();
  }, [ids, versao]);

  if (!doMotor || lista.length === 0) return null;
  const porId = new Map(doMotor.cartoes.map((c) => [c.id, c]));
  const itens = lista.filter((l) => porId.has(l.id));
  if (itens.length === 0) return null;
  const varias = new Set(itens.map((l) => `${l.origem}:${l.ref_id}`)).size > 1;

  return (
    <Stack gap={2} align="stretch" asChild data-contract="cartoes-no-trabalho">
      <section aria-label="O que o gerente propõe">
        {itens.map((l) => {
          const c = porId.get(l.id)!;
          return (
            <DecisaoDoCartao
              key={`${c.id}-${c.status}-${c.mensagem?.hash ?? ''}`}
              c={c}
              envioLigado={doMotor.envio_ligado}
              motivos={doMotor.motivos_recusa}
              onDecidido={reler}
              contrato="cartao-no-trabalho"
              testId={`motor-trabalho-cartao-${c.id}`}
              sobretitulo={varias ? `O gerente propõe · ${rotuloDaOrigem(l)}` : 'O gerente propõe'}
              nota={
                <p className="text-[12px] text-muted-foreground">
                  <span className="font-medium text-foreground">{l.proposta}</span>
                  {l.motivo ? ` · ${l.motivo}` : ''}
                </p>
              }
            />
          );
        })}
      </section>
    </Stack>
  );
}
