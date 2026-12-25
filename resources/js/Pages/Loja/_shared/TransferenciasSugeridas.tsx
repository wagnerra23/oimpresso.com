// As transferências sugeridas, uma por par de lojas, com a caixa para tirar uma peça e o botão que gera a
// transferência pendente. Usada pelo remanejamento, pelo recolhimento da coleção e pela reposição do mínimo.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Inline, Stack } from '@/Components/layout';
import { corpoDaTransferencia, enviarJson, peca } from './transferencia';
import type { LinhaSugerida, TransferenciaSugerida } from './transferencia';

interface Props {
  transferencias: TransferenciaSugerida[];
  agora: string;
  observacao: string;
  /** Diz o período nas colunas de venda: "Vendeu em 30 dias". */
  periodo?: number;
  aoGerar: () => void;
}

const th = 'px-[10px] py-[7px] font-semibold';
const td = 'px-[10px] py-[5px]';
const num = `${td} text-right font-mono text-xs tabular-nums whitespace-nowrap`;

export function TransferenciasSugeridas({ transferencias, agora, observacao, periodo, aoGerar }: Props) {
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);

  const gerar = async (t: TransferenciaSugerida, linhas: LinhaSugerida[]) => {
    setOcupado(true);
    setAviso(null);
    try {
      const r = await enviarJson<{ ref_no?: string }>('/stock-transfers', corpoDaTransferencia(t, linhas, agora, observacao));
      setAviso({ ok: true, texto: `Transferência ${r.ref_no ?? ''} gerada como pendente, de ${t.origem.nome} para ${t.destino.nome}.` });
      aoGerar();
    } catch (e) {
      setAviso({ ok: false, texto: e instanceof Error ? e.message : String(e) });
    } finally {
      setOcupado(false);
    }
  };

  return (
    <Stack gap={4}>
      {aviso && (
        <Inline wrap justify="between" className="rounded-md border p-3 text-sm" role={aviso.ok ? 'status' : 'alert'}>
          <span>{aviso.texto}</span>
          {aviso.ok && <a className="underline" href="/stock-transfers">Abrir as transferências para concluir</a>}
        </Inline>
      )}
      {transferencias.map((t) => (
        <UmaTransferencia key={`${t.origem.id}-${t.destino.id}-${t.linhas.length}-${t.pecas}`} t={t} periodo={periodo} ocupado={ocupado} gerar={gerar} />
      ))}
    </Stack>
  );
}

function UmaTransferencia({ t, periodo, ocupado, gerar }: {
  t: TransferenciaSugerida; periodo?: number; ocupado: boolean; gerar: (t: TransferenciaSugerida, linhas: LinhaSugerida[]) => void;
}) {
  const [fora, setFora] = useState<number[]>([]);
  const linhas = t.linhas.filter((l) => !fora.includes(l.variation_id));
  const pecas = linhas.reduce((s, l) => s + l.quantidade, 0);
  const titulo = `${t.origem.nome} → ${t.destino.nome}`;

  return (
    <Card data-contract="transferencia-sugerida">
      <CardHeader>
        <Inline wrap justify="between" gap={3}>
          <CardTitle className="text-sm">{titulo} · {peca(pecas)} {pecas === 1 ? 'peça' : 'peças'}</CardTitle>
          <Button size="sm" disabled={ocupado || linhas.length === 0} onClick={() => gerar(t, linhas)} aria-label={`Gerar transferência ${titulo}`}>
            Gerar transferência pendente
          </Button>
        </Inline>
      </CardHeader>
      <CardContent>
        <div className="overflow-x-auto rounded-lg border">
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Peças de {titulo}</caption>
            <thead className="bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className={th}><span className="sr-only">Incluir</span></th>
                <th scope="col" className={`${th} text-left`}>Peça</th>
                <th scope="col" className={`${th} text-left`}>Tamanho e cor</th>
                <th scope="col" className={`${th} text-right`}>Mandar</th>
                <th scope="col" className={`${th} text-right`}>Tem na origem</th>
                {periodo ? <th scope="col" className={`${th} text-right`}>Origem vendeu em {periodo} dias</th> : null}
                {periodo ? <th scope="col" className={`${th} text-right`}>Destino vendeu em {periodo} dias</th> : null}
              </tr>
            </thead>
            <tbody>
              {t.linhas.map((l) => (
                <tr key={l.variation_id} className="border-t">
                  <td className={td}>
                    <Checkbox
                      aria-label={`Incluir ${l.produto} ${l.grade}`}
                      checked={!fora.includes(l.variation_id)}
                      onCheckedChange={(v) => setFora(v === true ? fora.filter((x) => x !== l.variation_id) : [...fora, l.variation_id])}
                    />
                  </td>
                  <td className={td}>{l.produto} <span className="font-mono text-xs text-muted-foreground">{l.sku}</span></td>
                  <td className={td}>{l.grade || '—'}</td>
                  <td className={`${num} font-semibold`}>{peca(l.quantidade)}</td>
                  <td className={num}>{peca(l.saldo_origem)}</td>
                  {periodo ? <td className={num}>{peca(l.vendeu_origem)}</td> : null}
                  {periodo ? <td className={num}>{l.vendeu_destino === null ? '—' : peca(l.vendeu_destino)}</td> : null}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </CardContent>
    </Card>
  );
}
