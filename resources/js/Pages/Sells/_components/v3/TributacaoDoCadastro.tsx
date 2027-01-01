/**
 * Aba Tributação do detalhe do item na venda que grava — só leitura (UC-V407).
 *
 * Quem vende não troca a natureza fiscal do item: ela é do produto, e quem a define é o contador
 * (decisão [W] 2026-11-19, PR 11191). Mas a venda AVISA o que a nota vai destacar e leva ao cadastro
 * do produto para corrigir. Por isso esta aba mostra, sem nenhum campo editável:
 *  - o NCM e o CFOP que a nota usaria, e se o produto está sem NCM (a nota cairia no NCM padrão);
 *  - cada imposto com código, alíquota e valor estimado;
 *  - o link "Corrigir no cadastro do produto", em outra aba, para não perder a venda;
 *  - produto que o Fiscal decidiu como serviço: diz que sai na NFS-e, sem ICMS (UC-V474).
 *
 * TIER 0: nada é calculado aqui. O número vem de `GET /sells/create-v3/produtos/{id}/impostos`,
 * que chama a mesma montagem da emissão da NF-e (`PreviaTributariaDoItem`). É estimativa: não entra
 * no total da venda, e o valor definitivo é o da emissão.
 */

import { useEffect, useState } from 'react';

import { Grid, Inline, Stack } from '@/Components/layout';

import { brl, fmtBR } from './numeros';
import { Lbl, Pill, Sec } from './primitivos';

type Tributo = { tributo: string; aliquota: number | string; valor: number | string; codigo: string | null };

export type PreviaDosImpostos = {
  ncm: string;
  ncm_padrao_usado: boolean;
  cfop: string;
  uf_origem: string;
  uf_destino: string;
  base: number;
  tributos: Tributo[];
  total_destacado: number;
};

type Estado =
  | { tipo: 'carregando' }
  | { tipo: 'pronto'; previa: PreviaDosImpostos }
  | { tipo: 'servico'; codigo: string | null }
  | { tipo: 'bloqueio'; motivo: string }
  | { tipo: 'erro' };

/** A resposta do servidor só vale se tiver o formato esperado; o resto vira "não deu para conferir". */
function previaValida(d: unknown): d is PreviaDosImpostos {
  if (!d || typeof d !== 'object' || Array.isArray(d)) return false;
  const p = d as Record<string, unknown>;
  return typeof p.ncm === 'string' && typeof p.cfop === 'string' && Array.isArray(p.tributos);
}

/** Alíquota do motor vem em fração (0,12 = 12%); a tela mostra em percentual. */
const pct = (a: number | string) => `${fmtBR(Number(a) * 100)}%`;

export default function TributacaoDoCadastro({
  productId,
  quantidade,
  valorUnitario,
  ufDestino,
  lojaId = null,
  clienteId = null,
}: {
  productId: number | null;
  quantidade: number;
  valorUnitario: number;
  ufDestino: string | null;
  lojaId?: number | null;
  clienteId?: number | null;
}) {
  const [estado, setEstado] = useState<Estado>({ tipo: 'carregando' });
  const podeConsultar = !!productId && quantidade > 0 && valorUnitario > 0;

  useEffect(() => {
    if (!podeConsultar) return;
    const ctrl = new AbortController();
    setEstado({ tipo: 'carregando' });
    const qs = new URLSearchParams({
      quantidade: String(quantidade),
      valor_unitario: String(Math.round(valorUnitario * 100) / 100),
    });
    if (ufDestino && /^[A-Z]{2}$/.test(ufDestino)) qs.set('uf_destino', ufDestino);
    if (lojaId) qs.set('location_id', String(lojaId));
    if (clienteId) qs.set('contact_id', String(clienteId));
    void (async () => {
      try {
        const res = await fetch(`/sells/create-v3/produtos/${productId}/impostos?${qs.toString()}`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          signal: ctrl.signal,
        });
        const d: unknown = await res.json().catch(() => null);
        if (res.status === 422 && d && typeof (d as { bloqueio?: unknown }).bloqueio === 'string') {
          setEstado({ tipo: 'bloqueio', motivo: (d as { bloqueio: string }).bloqueio });
          return;
        }
        if (res.ok && d && (d as { natureza?: unknown }).natureza === 'servico') {
          setEstado({ tipo: 'servico', codigo: (d as { codigo_servico?: string | null }).codigo_servico ?? null });
          return;
        }
        setEstado(res.ok && previaValida(d) ? { tipo: 'pronto', previa: d } : { tipo: 'erro' });
      } catch {
        if (!ctrl.signal.aborted) setEstado({ tipo: 'erro' });
      }
    })();
    return () => ctrl.abort();
  }, [podeConsultar, productId, quantidade, valorUnitario, ufDestino, lojaId, clienteId]);

  const linkDoCadastro = productId ? (
    <a
      href={`/products/${productId}/edit`}
      target="_blank"
      rel="noopener"
      className="text-[12.5px] font-medium text-primary underline-offset-2 hover:underline"
    >
      Corrigir no cadastro do produto
    </a>
  ) : null;

  return (
    <Stack gap={4}>
      <div className="rounded-lg border border-info/30 bg-info-soft px-3 py-2">
        <b className="block text-[12.5px] leading-tight text-info-fg">Só para conferir: quem define a tributação é o Fiscal</b>
        <span className="block text-[11.5px] leading-snug text-muted-foreground">
          CFOP, CST e alíquotas saem das regras do Fiscal, pelo NCM e pelo destino. NCM e origem se corrigem no cadastro do produto; o resto, em Fiscal → Tributação.
          Os valores são uma estimativa; o definitivo sai na emissão. Só o ICMS-ST entra no total da venda.
        </span>
      </div>

      {!podeConsultar && (
        <Sec title="Classificação fiscal">
          <p className="text-[12.5px] text-muted-foreground">
            Sem produto do cadastro ou sem quantidade e valor, não há imposto para conferir neste item.
          </p>
        </Sec>
      )}

      {podeConsultar && estado.tipo === 'carregando' && (
        <Sec title="Classificação fiscal">
          <p className="text-[12.5px] text-muted-foreground">Carregando a tributação do produto…</p>
        </Sec>
      )}

      {podeConsultar && estado.tipo === 'erro' && (
        <Sec title="Classificação fiscal">
          <p className="text-[12.5px] text-muted-foreground">Não foi possível conferir a tributação deste item agora.</p>
        </Sec>
      )}

      {podeConsultar && estado.tipo === 'servico' && (
        <Sec title="Classificação fiscal">
          <Stack gap={2}>
            <Inline gap={2} align="center">
              <Pill tom="info">serviço</Pill>
              <span className="text-[12.5px]">
                Este item sai na nota de serviço (NFS-e){estado.codigo ? `, item ${estado.codigo} da lista` : ''}. Não leva ICMS nem NCM.
              </span>
            </Inline>
            <p className="text-[12.5px] text-muted-foreground">
              Peça para revenda ou embalagem é mercadoria: use o produto cadastrado assim. Quem muda a natureza é o Fiscal.
            </p>
          </Stack>
        </Sec>
      )}

      {podeConsultar && estado.tipo === 'bloqueio' && (
        <Sec title="Classificação fiscal">
          <Stack gap={2}>
            <Inline gap={2} align="center">
              <Pill tom="destructive">a nota não sairia</Pill>
              <span className="text-[12.5px]">{estado.motivo}</span>
            </Inline>
            {linkDoCadastro}
          </Stack>
        </Sec>
      )}

      {podeConsultar && estado.tipo === 'pronto' && (
        <>
          <Sec title="Classificação fiscal" right={linkDoCadastro}>
            <Stack gap={3}>
              {estado.previa.ncm_padrao_usado && (
                <Inline gap={2} align="center">
                  <Pill tom="warning">produto sem NCM</Pill>
                  <span className="text-[12.5px]">
                    O cadastro não tem NCM válido; a nota usaria o NCM padrão da empresa ({estado.previa.ncm}).
                  </span>
                </Inline>
              )}
              <Grid gap={3} className="sm:grid-cols-2 lg:grid-cols-4">
                <div>
                  <Lbl>NCM</Lbl>
                  <span className="font-mono text-[13px]">{estado.previa.ncm}</span>
                </div>
                <div>
                  <Lbl>CFOP</Lbl>
                  <span className="font-mono text-[13px]">{estado.previa.cfop}</span>
                </div>
                <div>
                  <Lbl>Origem → destino</Lbl>
                  <span className="font-mono text-[13px]">
                    {estado.previa.uf_origem} → {estado.previa.uf_destino}
                  </span>
                </div>
                <div>
                  <Lbl>Base de cálculo</Lbl>
                  <span className="font-mono text-[13px]">{brl(estado.previa.base)}</span>
                </div>
              </Grid>
            </Stack>
          </Sec>

          <Sec title="Impostos do item">
            <table className="w-full text-[13px]" aria-label="Impostos do item">
              <thead>
                <tr className="text-left text-[10.5px] uppercase tracking-[.04em] text-muted-foreground">
                  <th className="py-1.5 font-semibold">Imposto</th>
                  <th className="py-1.5 font-semibold">CST / CSOSN</th>
                  <th className="py-1.5 text-right font-semibold">Alíquota</th>
                  <th className="py-1.5 text-right font-semibold">Valor estimado</th>
                </tr>
              </thead>
              <tbody>
                {estado.previa.tributos.map((t) => (
                  <tr key={t.tributo} className="border-t border-border">
                    <td className="py-1.5 font-semibold">{t.tributo}</td>
                    <td className="py-1.5 font-mono">{t.codigo || '—'}</td>
                    <td className="py-1.5 text-right font-mono tabular-nums">{pct(t.aliquota)}</td>
                    <td className="py-1.5 text-right font-mono tabular-nums">{brl(Number(t.valor))}</td>
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr className="border-t border-border">
                  <td colSpan={3} className="py-2 text-right text-[11px] font-semibold uppercase text-muted-foreground">
                    Total de impostos destacados
                  </td>
                  <td className="py-2 text-right font-mono font-semibold tabular-nums">
                    {brl(estado.previa.total_destacado)}
                  </td>
                </tr>
              </tfoot>
            </table>
          </Sec>
        </>
      )}
    </Stack>
  );
}
