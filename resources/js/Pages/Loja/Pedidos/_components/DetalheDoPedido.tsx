// O pedido aberto: peças, conta, mensagem da etapa e o próximo passo (separar, entregar, concluir, cancelar, desfazer).
import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import MensagemPronta from '../../_shared/MensagemPronta';
import { brl, dia, primeiro, type PedidoAberto } from './pedido';

interface Props {
  pedido: PedidoAberto | null; formas: Record<string, string>; formasDoSinal: Record<string, string>; hoje: string; permissoes: { criar: boolean; dinheiro: boolean };
  onFechar: () => void; onMudou: () => void;
}
type Passo = 'concluir' | 'cancelar' | 'desfazer' | 'sinal' | null;
const DESTINO: Record<string, string> = { venda: 'abatido na venda', credito: 'ficou de crédito do cliente', devolvido: 'devolvido ao cliente', retido: 'ficou com a loja' };

export default function DetalheDoPedido({ pedido: p, formas, formasDoSinal, hoje, permissoes, onFechar, onMudou }: Props) {
  const [passo, setPasso] = useState<Passo>(null);
  const [forma, setForma] = useState('pix');
  const [vencimento, setVencimento] = useState(hoje);
  const [destino, setDestino] = useState('credito');
  const [formaDoSinal, setFormaDoSinal] = useState(Object.keys(formasDoSinal)[0] ?? 'pix');
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  useEffect(() => { setPasso(null); setErro(''); setMotivo(''); setDestino('credito'); setForma(p?.forma_combinada_codigo ?? 'pix'); }, [p?.id, p?.etapa, p?.forma_combinada_codigo]);

  async function fazer(acao: string, corpo: Record<string, unknown> = {}) {
    if (!p || ocupado) return;
    setOcupado(true);
    const r = await enviarJson(`/loja/pedidos/${p.id}/${acao}`, corpo);
    setOcupado(false);
    setErro(r.ok ? '' : primeiro(r.erros));
    if (r.ok) onMudou();
  }
  const escolha = (id: string, rotulo: string, valor: string, set: (v: string) => void, itens: [string, string][]) => (
    <Stack gap={1} align="stretch">
      <Label htmlFor={id}>{rotulo}</Label>
      <Select value={valor} onValueChange={set}><SelectTrigger id={id}><SelectValue /></SelectTrigger><SelectContent>{itens.map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent></Select>
    </Stack>
  );
  const destinos: [string, string][] = [['credito', 'Fica de crédito do cliente'], ...(permissoes.dinheiro ? [['devolvido', 'Devolver ao cliente'], ['retido', 'Fica com a loja']] as [string, string][] : [])];
  const corpoDoSinal = { destino, forma: destino === 'devolvido' ? formaDoSinal : null };
  const aberto = p !== null && ['reservado', 'separado'].includes(p.etapa);
  const decidirSinal = p !== null && ['cancelado', 'vencido'].includes(p.etapa) && p.sinal > 0 && p.sinal_destino === 'credito' && permissoes.dinheiro;

  return (
    <Sheet open={p !== null} onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        {p && (
          <>
            <SheetHeader>
              <SheetTitle>{p.numero} · {p.cliente}</SheetTitle>
              <SheetDescription>{p.origem}, em {dia(p.reservado_em)}{p.ate ? ` · guardado até ${dia(p.ate)}` : ''}</SheetDescription>
            </SheetHeader>
            <Stack gap={4} align="stretch" className="px-4 pb-6">
              <Inline gap={2} wrap><Badge variant={p.vencido ? 'danger' : 'neutral'}>{p.vencido ? 'Prazo vencido' : p.etapa_nome}</Badge>{p.venda && <Link href={`/sells/${p.venda.id}`} className="text-sm underline">Venda {p.venda.numero}{p.venda.paga ? ' (paga)' : ' (a receber)'}</Link>}</Inline>
              <ul className="divide-y divide-border text-sm">
                {p.itens.map((i) => <li key={i.sku} className="py-2"><Inline gap={2} justify="between"><span>{i.quantidade} x {i.nome}</span><span>{brl(i.quantidade * i.preco)}</span></Inline></li>)}
                {p.frete > 0 && <li className="py-2"><Inline gap={2} justify="between"><span>Entrega</span><span>{brl(p.frete)}</span></Inline></li>}
              </ul>
              <Stack gap={0} align="start" className="text-sm">
                <strong>Total {brl(p.total)}</strong>
                {p.sinal > 0 && <span>Sinal {brl(p.sinal)} em {p.sinal_forma}{p.sinal_destino ? `, ${DESTINO[p.sinal_destino] ?? ''}` : ''}</span>}
                {aberto && p.sinal > 0 && <span>Falta {brl(p.falta)}</span>}
                {p.forma_combinada && aberto && <span className="text-muted-foreground">Combinou pagar em {p.forma_combinada}</span>}
                {p.entrega && <span className="text-muted-foreground">Entregar em {p.endereco}</span>}
                {p.observacao && <span className="text-muted-foreground">{p.observacao}</span>}
              </Stack>
              <MensagemPronta texto={p.mensagem} celular={p.celular} />

              {passo === 'concluir' && (
                <Stack gap={3} align="stretch" className="rounded-md border border-border p-3">
                  {escolha('con-forma', p.falta > 0 ? `Receber ${brl(p.falta)} em` : 'O sinal já cobre tudo', forma, setForma, Object.entries(formas))}
                  {['prazo', 'credito'].includes(forma) && <Stack gap={1} align="stretch"><Label htmlFor="con-venc">Vencimento do que faltar</Label><Input id="con-venc" type="date" min={hoje} value={vencimento} onChange={(e) => setVencimento(e.target.value)} /></Stack>}
                  <Button type="button" disabled={ocupado} onClick={() => void fazer('concluir', { forma, vencimento: ['prazo', 'credito'].includes(forma) ? vencimento : null })}>{p.entrega ? 'Fazer a venda e mandar entregar' : 'Fazer a venda e entregar'}</Button>
                </Stack>
              )}
              {(passo === 'cancelar' || passo === 'sinal') && (
                <Stack gap={3} align="stretch" className="rounded-md border border-border p-3">
                  {p.sinal > 0 ? escolha('can-dest', `O que fazer com o sinal de ${brl(p.sinal)}`, destino, setDestino, passo === 'sinal' ? destinos.slice(1) : destinos) : <p className="text-sm">As peças voltam a vender.</p>}
                  {p.sinal > 0 && destino === 'devolvido' && escolha('can-forma', 'Devolvido em', formaDoSinal, setFormaDoSinal, Object.entries(formasDoSinal))}
                  <Button type="button" variant="destructive" disabled={ocupado || (passo === 'sinal' && destino === 'credito')} onClick={() => void fazer(passo, corpoDoSinal)}>{passo === 'sinal' ? 'Confirmar' : 'Cancelar e soltar as peças'}</Button>
                </Stack>
              )}
              {passo === 'desfazer' && (
                <Stack gap={3} align="stretch" className="rounded-md border border-border p-3">
                  <Label htmlFor="des-motivo">Por que desfazer a venda</Label>
                  <Input id="des-motivo" value={motivo} onChange={(e) => setMotivo(e.target.value)} />
                  <Button type="button" variant="destructive" disabled={ocupado || motivo.trim().length < 3} onClick={() => void fazer('desfazer', { motivo })}>Desfazer a venda e voltar a reservar</Button>
                </Stack>
              )}
              {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}

              <Inline gap={2} wrap>
                {permissoes.criar && p.etapa === 'reservado' && <Button type="button" variant="outline" disabled={ocupado} onClick={() => void fazer('separar')}>Marcar como separado</Button>}
                {permissoes.criar && aberto && <Button type="button" onClick={() => setPasso('concluir')}>{p.entrega ? 'Saiu para entrega' : 'Cliente buscou'}</Button>}
                {permissoes.criar && p.etapa === 'saiu' && <Button type="button" disabled={ocupado} onClick={() => void fazer('entregue')}>Foi entregue</Button>}
                <Button asChild variant="outline"><a href={`/loja/pedidos/${p.id}/comprovante`} target="_blank" rel="noopener noreferrer">Imprimir</a></Button>
                {permissoes.criar && aberto && <Button type="button" variant="outline" onClick={() => setPasso('cancelar')}>Cancelar</Button>}
                {permissoes.dinheiro && ['saiu', 'entregue'].includes(p.etapa) && <Button type="button" variant="outline" onClick={() => setPasso('desfazer')}>Desfazer a venda</Button>}
                {decidirSinal && <Button type="button" variant="outline" onClick={() => { setDestino('devolvido'); setPasso('sinal'); }}>Decidir o sinal</Button>}
              </Inline>
            </Stack>
          </>
        )}
      </SheetContent>
    </Sheet>
  );
}
