// O pedido do terminal aberto no caixa: conferir (se sorteado), receber ou cancelar.
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import QRCode from 'react-qr-code';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { brl, primeiroErro, qtd } from '../../_shared/texto';
import { DO_PEDIDO, type PedidoAberto } from './painel';

interface Props { pedido: PedidoAberto; formas: Record<string, string>; pixNoBanco: boolean; onFechar: () => void; onMudou: () => void }

export default function ReceberPedido({ pedido: p, formas, pixNoBanco, onFechar, onMudou }: Props) {
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const [qr, setQr] = useState<string | null>(null);
  const [motivo, setMotivo] = useState('');
  const [passo, setPasso] = useState<'diferente' | 'cancelar' | null>(null);
  const espera = p.situacao === 'aguardando';

  async function fazer<T = Record<string, unknown>>(acao: string, corpo: Record<string, unknown>): Promise<T | null> {
    setOcupado(true);
    const r = await enviarJson<T>(`/loja/autoatendimento/painel/pedidos/${p.id}/${acao}`, corpo);
    setOcupado(false);
    setErro(r.ok ? '' : primeiroErro(r.erros));
    return r.ok ? r.dados : null;
  }
  const mudar = (acao: string, corpo: Record<string, unknown>) => void fazer(acao, corpo).then((d) => { if (d) onMudou(); });
  const receber = async (forma: string) => {
    if (forma !== 'pix' || !pixNoBanco) { mudar('receber', { forma }); return; }
    const d = await fazer<{ copia_cola: string }>('pix', {});
    if (d) setQr(d.copia_cola);
  };
  useEffect(() => {
    if (!qr) return undefined;
    const t = window.setInterval(() => {
      void fetch(`/loja/autoatendimento/painel/pedidos/${p.id}/situacao`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? (r.json() as Promise<{ pago: boolean }>) : null)).then((j) => { if (j?.pago) { setQr(null); onMudou(); } }).catch(() => undefined);
    }, 3000);
    return () => window.clearInterval(t);
  }, [qr, p.id, onMudou]);

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader><SheetTitle>Pedido {p.codigo ?? 'sem código'}</SheetTitle><SheetDescription>{p.com_cpf ? 'O cliente pediu CPF na nota.' : 'Sem CPF na nota.'}</SheetDescription></SheetHeader>
        <Stack gap={4} align="stretch" className="px-4 pb-6">
          <Inline gap={2}><Badge variant={p.situacao === 'pago' ? 'success' : p.conferir ? 'warning' : 'neutral'}>{p.conferir ? 'Conferir antes de receber' : DO_PEDIDO[p.situacao] ?? p.situacao}</Badge>{p.venda_id && <Link href={`/sells/${p.venda_id}`} className="text-sm underline">Ver a venda</Link>}</Inline>
          {p.itens.length === 0 ? <p className="text-sm">O cliente ainda está passando as peças.</p> : (
            <ul className="divide-y divide-border text-sm">
              {p.itens.map((i) => <li key={i.sku} className="py-2"><Inline gap={2} justify="between"><span>{qtd(i.quantidade)} x {i.nome} <span className="text-muted-foreground">({i.sku})</span></span><span className="tabular-nums">{brl(i.total)}</span></Inline></li>)}
            </ul>
          )}
          <strong>Total {brl(p.total)}</strong>
          {p.retiradas.length > 0 && <p className="text-sm text-muted-foreground">Tiradas com a liberação: {p.retiradas.map((r) => `${r.nome} (${r.por})`).join(', ')}.</p>}
          {p.motivo && <p className="text-sm text-muted-foreground">Motivo: {p.motivo}</p>}
          {espera && p.conferir && passo !== 'diferente' && (
            <Stack gap={2} align="start">
              <p className="text-sm">Conte as peças que estão com o cliente e compare com a lista.</p>
              <Inline gap={2} wrap><Button disabled={ocupado} onClick={() => mudar('conferir', { certo: true })}>Está certo</Button><Button variant="outline" onClick={() => setPasso('diferente')}>Está diferente</Button></Inline>
            </Stack>
          )}
          {passo && espera && (
            <Stack gap={2} align="stretch" className="rounded-md border border-border p-3">
              <Label htmlFor="auto-motivo">{passo === 'diferente' ? 'O que estava diferente' : 'Por que cancelar'}</Label>
              <Input id="auto-motivo" maxLength={200} value={motivo} onChange={(e) => setMotivo(e.target.value)} />
              <p className="text-xs text-muted-foreground">O pedido é cancelado e as peças voltam a vender. Se o cliente quiser levar, passe de novo com ele.</p>
              <Inline gap={2}><Button variant="destructive" disabled={ocupado || motivo.trim().length < 3} onClick={() => (passo === 'diferente' ? mudar('conferir', { certo: false, motivo }) : mudar('cancelar', { motivo }))}>Cancelar o pedido</Button><Button variant="ghost" onClick={() => setPasso(null)}>Voltar</Button></Inline>
            </Stack>
          )}
          {espera && !p.conferir && !passo && (qr ? (
            <Stack gap={2} align="center"><QRCode value={qr} size={200} aria-label="QR code do Pix" /><p role="status" className="text-sm font-medium">Esperando o banco confirmar…</p><Button variant="outline" size="sm" onClick={() => setQr(null)}>Receber de outro jeito</Button></Stack>
          ) : (
            <Stack gap={2} align="start">
              <span className="text-sm font-medium">Receber {brl(p.total)} em</span>
              <Inline gap={2} wrap>{Object.entries(formas).map(([k, nome]) => <Button key={k} disabled={ocupado} onClick={() => void receber(k)}>{nome}</Button>)}<Button variant="ghost" onClick={() => setPasso('cancelar')}>Cancelar o pedido</Button></Inline>
            </Stack>
          ))}
          {p.situacao === 'pago' && <p className="text-sm">Tire o alarme das peças e entregue o cupom.</p>}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
