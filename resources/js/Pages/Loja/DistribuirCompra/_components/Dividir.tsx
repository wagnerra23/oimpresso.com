// Uma compra aberta: uma linha por peça, uma coluna por loja, e as transferências saem todas de uma vez.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { celulas, daLoja, dividido, fica, sugerida, type CompraAberta, type Divisao } from './divisao';

const num = (v: number) => v.toLocaleString('pt-BR');
const th = 'px-[10px] py-[7px] font-semibold text-right';
const td = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap';

export function Dividir({ c, lojas }: { c: CompraAberta; lojas: { id: number; nome: string }[] }) {
  const destinos = lojas.filter((l) => l.id !== c.origem.id);
  const [d, setD] = useState<Divisao>(() => sugerida(c.linhas, c.temMinimo ? 'minimo' : 'vendas'));
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const total = c.linhas.reduce((s, l) => s + dividido(d, l), 0);
  const passou = c.linhas.filter((l) => fica(d, l) < 0);

  async function gerar() {
    setOcupado(true); setAviso(null);
    const r = await enviarJson<{ transferencias: string[] }>(`/loja/distribuir-compra/${c.id}`, { celulas: celulas(d) });
    setOcupado(false);
    if (!r.ok) { setAviso({ ok: false, texto: Object.values(r.erros)[0] ?? '' }); return; }
    setAviso({ ok: true, texto: `${r.dados.transferencias.length === 1 ? 'Transferência gerada' : `${r.dados.transferencias.length} transferências geradas`} como pendente: ${r.dados.transferencias.join(', ')}.` });
    setD({});
    router.reload();
  }

  return (
    <Stack gap={4} align="stretch">
      <Inline wrap justify="between" gap={3}>
        <Text weight="medium">Compra {c.ref}, recebida em {c.origem.nome}</Text>
        <Button variant="ghost" size="sm" onClick={() => router.get('/loja/distribuir-compra')}>Voltar às compras</Button>
      </Inline>
      {aviso && (
        <Inline wrap justify="between" className="rounded-md border p-3 text-sm" role={aviso.ok ? 'status' : 'alert'}>
          <span>{aviso.texto}</span>{aviso.ok && <a className="underline" href="/stock-transfers">Abrir as transferências</a>}
        </Inline>
      )}
      <Inline wrap gap={2}>
        <Button size="sm" variant="outline" onClick={() => setD(sugerida(c.linhas, 'vendas'))}>Dividir pela venda</Button>
        <Button size="sm" variant="outline" disabled={!c.temMinimo} title={c.temMinimo ? undefined : 'Nenhuma destas peças tem mínimo e máximo definido.'} onClick={() => setD(sugerida(c.linhas, 'minimo'))}>Completar o mínimo e máximo</Button>
        <Button size="sm" variant="ghost" onClick={() => setD({})}>Limpar</Button>
        <Text size="xs" tone="muted">Embaixo de cada campo: o que a loja tem (mais o que já vai para ela) e o que vendeu em 60 dias.</Text>
      </Inline>
      <div className="overflow-x-auto rounded-lg border">
        <table className="w-full text-[12.5px]">
          <caption className="sr-only">Divisão da compra {c.ref}</caption>
          <thead className="bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground">
            <tr>
              <th scope="col" className={`${th} text-left`}>Peça</th><th scope="col" className={th}>Para dividir</th>
              {destinos.map((l) => <th key={l.id} scope="col" className={th}>{l.nome}</th>)}
              <th scope="col" className={th}>Fica</th>
            </tr>
          </thead>
          <tbody>
            {c.linhas.map((l) => (
              <tr key={l.variation_id} className="border-t align-top">
                <td className="px-[10px] py-[5px]">{l.produto} {l.grade}</td><td className={td}>{num(l.para_dividir)}</td>
                {destinos.map((loja) => {
                  const x = l.lojas[loja.id];
                  return (
                    <td key={loja.id} className={td}>
                      <NumericInputPtBR aria-label={`${l.produto} ${l.grade} para ${loja.nome}`} className="ml-auto w-20! text-right" precision={0} value={d[l.variation_id]?.[loja.id] ?? 0}
                        onChange={(n) => setD({ ...d, [l.variation_id]: { ...d[l.variation_id], [loja.id]: Math.max(0, n) } })} />
                      {x && <span className="text-[10px] text-muted-foreground">tem {num(x.tem)}{x.vem > 0 ? ` + ${num(x.vem)}` : ''} · vendeu {num(x.vendeu)}</span>}
                    </td>
                  );
                })}
                <td className={`${td} ${fica(d, l) < 0 ? 'text-destructive' : ''}`}>{num(fica(d, l))}</td>
              </tr>
            ))}
          </tbody>
          <tfoot className="border-t bg-muted">
            <tr><td className="px-[10px] py-[7px] font-semibold">Peças por loja</td><td className={td} />{destinos.map((l) => <td key={l.id} className={`${td} font-semibold`}>{num(daLoja(d, l.id))}</td>)}<td className={td} /></tr>
          </tfoot>
        </table>
      </div>
      <Inline wrap gap={3}>
        <Button disabled={ocupado || total <= 0 || passou.length > 0} onClick={() => { void gerar(); }}>{ocupado ? 'Gerando…' : 'Gerar as transferências'}</Button>
        {passou.length > 0 && <Text size="sm" tone="destructive" role="alert">{passou[0]?.produto} {passou[0]?.grade} passou do que há para dividir.</Text>}
        <Text size="xs" tone="muted">Nascem pendentes: o estoque só muda quando cada uma sair e chegar.</Text>
      </Inline>
    </Stack>
  );
}
