// Um consignado aberto: quanto vendeu, quanto pagar agora e o que volta ao fornecedor.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import ConfirmarAcao from '@/Components/shared/ConfirmarAcao';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

export interface LinhaConsignada { id: number; nome: string; custo: number; recebeu: number; vendeu: number; devolveu: number; acertado: number; a_acertar: number; saiu: number; em_loja: number }
export interface Consignado { id: number; ref: string; fornecedor: string; loja: string; data: string; acertar_ate: string | null; recebeu: number; vendeu: number; em_loja: number; a_pagar: number; encerrado: boolean }
export interface ConsignadoAberto extends Consignado { linhas: LinhaConsignada[]; acertos: { id: number; ref: string; data: string; valor: number }[] }

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (v: number) => v.toLocaleString('pt-BR');
const dia = (iso: string) => iso.split('-').reverse().join('/');
const th = 'px-[10px] py-[7px] font-semibold text-right';
const td = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap';

export function Acerto({ c, podeDevolver }: { c: ConsignadoAberto; podeDevolver: boolean }) {
  // Pagar começa no que vendeu; o que saiu sem venda (outra loja, perda) só entra se a pessoa somar.
  const [pagar, setPagar] = useState<Record<number, number>>(() => Object.fromEntries(c.linhas.map((l) => [l.id, l.a_acertar])));
  const [volta, setVolta] = useState<Record<number, number>>({});
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const [confirma, setConfirma] = useState<'acertar' | 'devolver' | null>(null);
  const valor = c.linhas.reduce((s, l) => s + Math.round((pagar[l.id] ?? 0) * l.custo * 100), 0) / 100;
  const pecasDeVolta = Object.values(volta).reduce((s, q) => s + q, 0);
  const saiu = c.linhas.some((l) => l.saiu > 0);

  const mandar = async (acao: 'acertar' | 'devolver', q: Record<number, number>) => {
    setConfirma(null); setOcupado(true);
    const r = await enviarJson<{ ref?: string; valor?: number; devolvidas?: number }>(`/loja/consignados/${c.id}/${acao}`, { linhas: Object.entries(q).filter(([, n]) => n !== 0).map(([id, quantidade]) => ({ id: Number(id), quantidade })) });
    setOcupado(false);
    setAviso({ ok: r.ok, texto: r.ok ? (acao === 'acertar' ? `Acerto ${r.dados.ref} de ${brl(r.dados.valor ?? 0)} lançado nas contas a pagar.` : `${num(r.dados.devolvidas ?? 0)} peças saíram do estoque para voltar ao fornecedor.`) : Object.values(r.erros)[0] ?? '' });
    if (r.ok) router.reload({ onSuccess: (p) => {
      const aberto = (p.props as unknown as { aberto: ConsignadoAberto | null }).aberto;
      setPagar(Object.fromEntries((aberto?.linhas ?? []).map((l) => [l.id, l.a_acertar]))); setVolta({});
    } });
  };

  return (
    <Card>
      <CardHeader>
        <Inline wrap justify="between" gap={3}>
          <CardTitle className="text-base">{c.fornecedor} · {c.ref}</CardTitle>
          <Button variant="ghost" size="sm" onClick={() => router.get('/loja/consignados')}>Voltar à lista</Button>
        </Inline>
      </CardHeader>
      <CardContent>
        <Stack gap={4} align="stretch">
          {aviso && <Text size="sm" role={aviso.ok ? 'status' : 'alert'} tone={aviso.ok ? 'success' : 'destructive'}>{aviso.texto}</Text>}
          <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-[12.5px]">
              <caption className="sr-only">Peças do consignado {c.ref}</caption>
              <thead className="bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground">
                <tr>
                  <th scope="col" className={`${th} text-left`}>Peça</th><th scope="col" className={th}>Custo</th><th scope="col" className={th}>Recebeu</th><th scope="col" className={th}>Vendeu</th>
                  {saiu && <th scope="col" className={th}>Saiu sem venda</th>}
                  <th scope="col" className={th}>Já pago</th><th scope="col" className={th}>Pagar agora</th><th scope="col" className={th}>Na loja</th>{podeDevolver && <th scope="col" className={th}>Devolver</th>}
                </tr>
              </thead>
              <tbody>
                {c.linhas.map((l) => (
                  <tr key={l.id} className="border-t">
                    <td className="px-[10px] py-[5px]">{l.nome}</td><td className={td}>{brl(l.custo)}</td><td className={td}>{num(l.recebeu)}</td><td className={td}>{num(l.vendeu)}</td>
                    {saiu && <td className={td}>{num(l.saiu)}</td>}
                    <td className={td}>{num(l.acertado)}</td>
                    <td className={td}>{l.a_acertar + l.saiu === 0 ? '—' : <NumericInputPtBR aria-label={`Pagar agora ${l.nome}`} className="ml-auto w-20! text-right" precision={0} value={pagar[l.id] ?? 0} onChange={(n) => setPagar({ ...pagar, [l.id]: n })} />}</td>
                    <td className={td}>{num(l.em_loja)}</td>
                    {podeDevolver && <td className={td}>{l.em_loja === 0 ? '—' : <NumericInputPtBR aria-label={`Devolver ${l.nome}`} className="ml-auto w-20! text-right" precision={0} value={volta[l.id] ?? 0} onChange={(n) => setVolta({ ...volta, [l.id]: n })} />}</td>}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {saiu && <Text size="xs" tone="muted">Saiu sem venda: peça mandada a outra loja ou baixada do estoque. O sistema não cobra sozinho; some em "Pagar agora" se for pagar por ela.</Text>}
          <Inline wrap gap={2}>
            <Button disabled={ocupado || valor <= 0} onClick={() => setConfirma('acertar')}>Fechar acerto de {brl(Math.max(0, valor))}</Button>
            {podeDevolver && <Button variant="outline" disabled={ocupado || pecasDeVolta <= 0} onClick={() => setConfirma('devolver')}>Devolver {num(pecasDeVolta)} peças</Button>}
            {podeDevolver && <Button variant="ghost" disabled={ocupado} onClick={() => setVolta(Object.fromEntries(c.linhas.map((l) => [l.id, l.em_loja])))}>Marcar tudo o que está na loja</Button>}
          </Inline>
          {c.acertos.length > 0 && <Text size="sm" tone="muted">Acertos: {c.acertos.map((a) => `${a.ref} em ${dia(a.data)}, ${brl(a.valor)}`).join(' · ')}</Text>}
        </Stack>
      </CardContent>
      <ConfirmarAcao onFechar={() => setConfirma(null)} pedido={confirma === null ? null : confirma === 'acertar'
        ? { titulo: `Fechar acerto de ${brl(valor)}?`, descricao: 'O valor entra nas contas a pagar em nome do fornecedor.', rotuloConfirmar: 'Fechar acerto', onConfirmar: () => { void mandar('acertar', pagar); } }
        : { titulo: `Devolver ${num(pecasDeVolta)} peças?`, descricao: 'Elas saem do estoque agora. A nota de devolução, se o contador pedir, é emitida à parte.', rotuloConfirmar: 'Devolver', onConfirmar: () => { void mandar('devolver', volta); } }} />
    </Card>
  );
}
