// Preços propostos pelo recebimento da compra (US-COM-028 · UC-FLX-17).
// Quando a regra da empresa está em "Propõe novo preço", o recebimento grava o custo novo e deixa
// o preço proposto aqui. Aprovar troca o preço de venda do produto; recusar mantém o preço.
// O cálculo é do servidor (Modules/Compras/Services/PropostasDePreco) — a tela só mostra e envia.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { AlertTriangle, Check, X } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import SugerirPeloMarkup from './SugerirPeloMarkup';

export interface PrecoProposto {
  id: number;
  status: 'pendente' | 'aprovada' | 'recusada';
  produto: string;
  variacao: string | null;
  custo_antes: number;
  custo_depois: number;
  preco_antes: number;
  preco_proposto: number;
  preco_atual: number;
  preco_mudou: boolean;
  decided_at: string | null;
}

export interface PrecosPropostosPayload {
  aprovacao: string | null;
  aviso: string | null;
  itens: PrecoProposto[];
}

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(v ?? 0);

const STATUS_LABEL: Record<PrecoProposto['status'], string> = { pendente: 'Pendente', aprovada: 'Aprovado', recusada: 'Recusado' };

interface PrecosPropostosProps {
  dados: PrecosPropostosPayload | null;
  podeAprovar: boolean;
  /** Chave `markup_na_compra`: sugere pelo markup e decide pelas rotas da loja; null = só a fila do recebimento. */
  markup?: { compra: number; padrao: number } | null;
}

export default function PrecosPropostos({ dados, podeAprovar, markup = null }: PrecosPropostosProps) {
  const { flash } = usePage<{ flash?: { success?: unknown; error?: unknown } }>().props;
  const [enviando, setEnviando] = useState<number | null>(null);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const sugere = markup !== null && podeAprovar;

  if (!dados || (dados.itens.length === 0 && !dados.aviso && !sugere)) return null;

  const pendentes = dados.itens.filter((p) => p.status === 'pendente' && !p.preco_mudou);
  const daLoja = async (id: number, url: string, corpo: Record<string, unknown>, feito: (d: Record<string, number>) => string) => {
    setEnviando(id);
    const r = await enviarJson<Record<string, number>>(url, corpo);
    setEnviando(null);
    setAviso({ ok: r.ok, texto: r.ok ? feito(r.dados) : Object.values(r.erros)[0] ?? '' });
    if (r.ok) router.reload({ only: ['precos_propostos'] });
  };
  const aceitar = (ids: number[] | null) => markup && daLoja(ids?.[0] ?? 0, `/loja/preco-da-compra/${markup.compra}/aceitar`, { ids },
    (d) => `${d.aceitas === 1 ? '1 preço aceito' : `${d.aceitas} preços aceitos`}.${d.ficaram ? ` ${d.ficaram} ficaram na fila: o preço mudou depois da sugestão.` : ''}`);

  const decidir = (id: number, acao: 'aprovar' | 'recusar') => {
    if (markup) {
      void (acao === 'aprovar' ? aceitar([id]) : daLoja(id, `/loja/preco-da-compra/propostas/${id}/recusar`, {}, () => 'Sugestão recusada; o preço ficou como estava.'));
      return;
    }
    setEnviando(id);
    router.post(`/compras/propostas-preco/${id}/${acao}`, {}, { preserveScroll: true, onFinish: () => setEnviando(null) });
  };

  const mensagem = [flash?.error, flash?.success].find((m): m is string => typeof m === 'string' && m !== '');

  return (
    <Card className="mt-4" data-testid="precos-propostos">
      <CardHeader className="pb-2 pt-3 px-4">
        <h3 className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Preços propostos</h3>
      </CardHeader>
      <CardContent className="px-4 pb-4 text-[13px] space-y-3">
        {dados.aviso && (
          <Inline role="note" gap={2} align="start" wrap={false} className="rounded border border-warning/20 bg-warning-soft px-3 py-2 text-[12px] text-warning-fg">
            <AlertTriangle className="h-4 w-4 shrink-0 mt-0.5" />
            <span>{dados.aviso}</span>
          </Inline>
        )}
        {sugere && (
          <SugerirPeloMarkup padrao={markup.padrao} ocupado={enviando !== null} pendentes={pendentes.length} onAceitarTodos={() => { void aceitar(null); }}
            onSugerir={(corpo) => { void daLoja(0, `/loja/preco-da-compra/${markup.compra}/sugerir`, corpo, (d) => (d.sugeridas === 0 ? 'Os preços já estão nesse markup.' : `${d.sugeridas === 1 ? '1 preço sugerido' : `${d.sugeridas} preços sugeridos`}. Nada mudou ainda: aceite os que quiser.`)); }} />
        )}
        {aviso && <p role={aviso.ok ? 'status' : 'alert'} className={aviso.ok ? 'text-[12px] text-success-fg' : 'text-[12px] text-destructive'}>{aviso.texto}</p>}
        {mensagem && (
          <p role="status" className={flash?.error ? 'text-[12px] text-destructive' : 'text-[12px] text-success-fg'}>{mensagem}</p>
        )}
        {dados.itens.length > 0 && (
          <table className="w-full text-[12px]">
            <thead>
              <tr className="text-[10px] uppercase tracking-widest text-muted-foreground border-b border-border">
                <th className="py-1.5 text-left font-medium">Produto</th>
                <th className="py-1.5 text-right font-medium">Custo</th>
                <th className="py-1.5 text-right font-medium">Preço de venda</th>
                <th className="py-1.5 text-right font-medium">Situação</th>
              </tr>
            </thead>
            <tbody>
              {dados.itens.map((p) => (
                <tr key={p.id} className="border-b border-border align-top">
                  <td className="py-2">
                    <div className="font-medium text-foreground">{p.produto}</div>
                    {p.variacao && <div className="text-[11px] text-muted-foreground">{p.variacao}</div>}
                  </td>
                  <td className="py-2 text-right tabular-nums whitespace-nowrap">
                    {brl(p.custo_antes)} → {brl(p.custo_depois)}
                  </td>
                  <td className="py-2 text-right tabular-nums whitespace-nowrap">
                    {brl(p.preco_antes)} → <span className="font-medium">{brl(p.preco_proposto)}</span>
                    {p.preco_mudou && (
                      <div className="text-[11px] text-destructive">Preço mudou para {brl(p.preco_atual)} depois da proposta</div>
                    )}
                  </td>
                  <td className="py-2 text-right">
                    {p.status === 'pendente' && podeAprovar ? (
                      <Inline justify="end" wrap={false} className="gap-1.5">
                        <Button size="sm" variant="outline" disabled={enviando !== null || p.preco_mudou} onClick={() => decidir(p.id, 'aprovar')}>
                          <Check className="h-3.5 w-3.5 mr-1" /> Aprovar
                        </Button>
                        <Button size="sm" variant="outline" disabled={enviando !== null} onClick={() => decidir(p.id, 'recusar')}>
                          <X className="h-3.5 w-3.5 mr-1" /> Recusar
                        </Button>
                      </Inline>
                    ) : (
                      <span className="text-muted-foreground">{STATUS_LABEL[p.status]}</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </CardContent>
    </Card>
  );
}
