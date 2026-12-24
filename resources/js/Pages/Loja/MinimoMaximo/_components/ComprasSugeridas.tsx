// O que não dá para transferir: uma requisição de compra por loja, pela rota que já existe (POST /purchase-requisition).
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson, peca } from '../../_shared/transferencia';
import { corpoDaRequisicao } from './compra';
import type { CompraSugerida } from './compra';

const th = 'px-[10px] py-[7px] font-semibold';
const num = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap';

export function ComprasSugeridas({ compras, podeRequisitar, aoGerar }: { compras: CompraSugerida[]; podeRequisitar: boolean; aoGerar: () => void }) {
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const gerar = async (c: CompraSugerida) => {
    setOcupado(true);
    setAviso(null);
    try {
      const r = await enviarJson<{ ref_no?: string }>('/purchase-requisition', corpoDaRequisicao(c));
      setAviso({ ok: true, texto: `Requisição ${r.ref_no ?? ''} gerada para ${c.loja.nome}.` });
      aoGerar();
    } catch (e) {
      setAviso({ ok: false, texto: e instanceof Error ? e.message : String(e) });
    } finally {
      setOcupado(false);
    }
  };

  return (
    <Stack gap={4}>
      {aviso && <Text size="sm" role={aviso.ok ? 'status' : 'alert'}>{aviso.texto}</Text>}
      {compras.map((c) => (
        <Card key={c.loja.id} data-contract="compra-sugerida">
          <CardHeader>
            <Inline wrap justify="between" gap={3}>
              <CardTitle className="text-sm">Comprar para {c.loja.nome} · {peca(c.pecas)} {c.pecas === 1 ? 'peça' : 'peças'}</CardTitle>
              {podeRequisitar
                ? <Button size="sm" disabled={ocupado} aria-label={`Gerar requisição de compra para ${c.loja.nome}`} onClick={() => { void gerar(c); }}>Gerar requisição de compra</Button>
                : <Text size="xs" tone="muted">Peça a quem faz as compras: seu usuário não cria requisição.</Text>}
            </Inline>
          </CardHeader>
          <CardContent>
            <div className="overflow-x-auto rounded-lg border">
              <table className="w-full text-[12.5px]">
                <caption className="sr-only">Peças para comprar para {c.loja.nome}</caption>
                <thead className="bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground">
                  <tr>
                    <th scope="col" className={`${th} text-left`}>Peça</th><th scope="col" className={`${th} text-left`}>Tamanho e cor</th><th scope="col" className={`${th} text-right`}>Comprar</th>
                    <th scope="col" className={`${th} text-right`}>Tem ou já vem</th><th scope="col" className={`${th} text-right`}>Mínimo</th><th scope="col" className={`${th} text-right`}>Máximo</th>
                  </tr>
                </thead>
                <tbody>
                  {c.linhas.map((l) => (
                    <tr key={l.variation_id} className="border-t">
                      <td className="px-[10px] py-[5px]">{l.produto} <span className="font-mono text-xs text-muted-foreground">{l.sku}</span></td>
                      <td className="px-[10px] py-[5px]">{l.grade || '—'}</td>
                      <td className={`${num} font-semibold`}>{peca(l.quantidade)}</td><td className={num}>{peca(l.posicao)}</td><td className={num}>{peca(l.minimo)}</td><td className={num}>{peca(l.maximo)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      ))}
    </Stack>
  );
}
