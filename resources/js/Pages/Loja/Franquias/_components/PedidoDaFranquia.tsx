// O pedido aberto e o próximo passo: a rede aprova, separa e manda; o franqueado acompanha.
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { EscolhaDoFiltro } from '../../_shared/Filtros';
import { brl, primeiroErro, qtd } from '../../_shared/texto';
import { CONTA, quantidadesDoPasso, type Franqueado, type PedidoAberto } from './franquia';

interface Props { pedido: PedidoAberto; franqueado?: Franqueado; rede: boolean; podePedir: boolean; lojas: Record<string, string>; situacoes: Record<string, string>; hoje: string; onFechar: () => void; onMudou: () => void }

export default function PedidoDaFranquia({ pedido: p, franqueado, rede, podePedir, lojas, situacoes, hoje, onFechar, onMudou }: Props) {
  const passo = rede && p.situacao === 'enviado' ? 'aprovar' : rede && p.situacao === 'aprovado' ? 'separar' : null;
  const daRede = Object.entries(lojas).filter(([id]) => !franqueado?.lojas.some((l) => String(l.id) === id)).map(([id, nome]) => ({ id, nome }));
  const [origem, setOrigem] = useState<string | null>(daRede.length === 1 ? daRede[0]!.id : null);
  const [quantas, setQuantas] = useState<Record<number, number>>(() => (passo ? quantidadesDoPasso(p.itens, passo, daRede.length === 1 ? daRede[0]!.id : null) : {}));
  const [cobrar, setCobrar] = useState(p.de_fora);
  const [vencimento, setVencimento] = useState(hoje);
  const [recusando, setRecusando] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const aberto = ['enviado', 'aprovado', 'separado'].includes(p.situacao);

  async function mandar(acao: string, corpo: Record<string, unknown> = {}) {
    setOcupado(true);
    const r = await enviarJson(`/loja/franquias/pedidos/${p.id}/${acao}`, corpo);
    setOcupado(false);
    setErro(r.ok ? '' : primeiroErro(r.erros));
    if (r.ok) onMudou();
  }
  const itens = p.itens.map((i) => ({ id: i.id, quantidade: quantas[i.id] ?? 0 }));

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <SheetHeader><SheetTitle>Pedido {p.id}{franqueado ? ` · ${franqueado.nome}` : ''}</SheetTitle><SheetDescription>{p.observacao ?? 'Sem observação.'}</SheetDescription></SheetHeader>
        <Stack gap={4} align="stretch" className="px-4 pb-6">
          <Inline gap={2} wrap>
            <Badge variant={p.situacao === 'concluido' ? 'success' : p.situacao === 'recusado' ? 'danger' : 'neutral'}>{situacoes[p.situacao] ?? p.situacao}</Badge>
            {p.conta && <Badge variant="neutral">Mercadoria: {(CONTA[p.conta] ?? p.conta).toLowerCase()}</Badge>}
            {p.venda_id && <Link href={`/sells/${p.venda_id}`} className="text-sm underline">Ver a venda</Link>}
            {p.transferencia_id && <Link href="/stock-transfers" className="text-sm underline">Ver em Transferências</Link>}
          </Inline>
          {p.motivo && <p className="text-sm">Motivo: {p.motivo}</p>}
          {passo === 'separar' && <EscolhaDoFiltro rotulo="Sai da loja" valor={origem} opcoes={daRede} mudar={(v) => { setOrigem(v); setQuantas(quantidadesDoPasso(p.itens, 'separar', v)); }} />}
          <ul className="divide-y divide-border">
            {p.itens.map((i) => (
              <li key={i.id} className="py-2"><Inline gap={2} justify="between" wrap>
                <Stack gap={0} align="start"><span className="text-sm">{i.nome} <span className="text-muted-foreground">({i.sku})</span></span>
                  <span className="text-xs text-muted-foreground">pediu {qtd(i.pedida)}{i.aprovada !== null ? `, aprovado ${qtd(i.aprovada)}` : ''}{i.separada !== null ? `, separado ${qtd(i.separada)}` : ''}, {brl(i.preco)} cada{passo === 'separar' && origem ? `, a loja tem ${qtd(i.saldos[origem] ?? 0)}` : ''}</span></Stack>
                {passo && <NumericInputPtBR aria-label={`${passo === 'aprovar' ? 'Aprovar' : 'Separar'} ${i.nome}`} className="w-20!" precision={0} value={quantas[i.id] ?? 0} onChange={(q) => setQuantas({ ...quantas, [i.id]: q })} />}
              </Inline></li>
            ))}
          </ul>
          <strong className="text-sm">Total {brl(passo ? p.itens.reduce((s, i) => s + Math.round((quantas[i.id] ?? 0) * i.preco * 100), 0) / 100 : p.total)}</strong>
          {rede && p.situacao === 'separado' && (
            <Stack gap={2} align="start" className="rounded-md border border-border p-3">
              <p className="text-sm">{p.de_fora ? 'Vira uma venda a prazo para o franqueado.' : 'Vira uma transferência para a loja dele.'}</p>
              {!p.de_fora && <Inline gap={2}><Button size="sm" variant={cobrar ? 'default' : 'outline'} aria-pressed={cobrar} onClick={() => setCobrar(!cobrar)}>Cobrar a mercadoria ({brl(p.total)})</Button></Inline>}
              {cobrar && <Stack gap={1}><Label htmlFor="fr-venc">Vence em</Label><Input id="fr-venc" type="date" min={hoje} value={vencimento} onChange={(e) => setVencimento(e.target.value)} /></Stack>}
            </Stack>
          )}
          {recusando && <Stack gap={2} align="stretch"><Label htmlFor="fr-mot">Por que recusar</Label><Input id="fr-mot" maxLength={200} value={motivo} onChange={(e) => setMotivo(e.target.value)} /><Inline gap={2}><Button variant="destructive" size="sm" disabled={ocupado || motivo.trim().length < 3} onClick={() => void mandar('encerrar', { motivo })}>Recusar o pedido</Button><Button variant="ghost" size="sm" onClick={() => setRecusando(false)}>Voltar</Button></Inline></Stack>}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          {!recusando && (
            <Inline gap={2} wrap>
              {passo === 'aprovar' && <Button disabled={ocupado} onClick={() => void mandar('aprovar', { itens })}>Aprovar</Button>}
              {passo === 'separar' && <Button disabled={ocupado || !origem} onClick={() => void mandar('separar', { origem_id: Number(origem), itens })}>Peças separadas</Button>}
              {rede && p.situacao === 'separado' && <Button disabled={ocupado || (cobrar && !vencimento)} onClick={() => void mandar('concluir', { vencimento: cobrar ? vencimento : null })}>{p.de_fora ? 'Fazer a venda e mandar' : 'Mandar para a loja dele'}</Button>}
              {rede && aberto && <Button variant="outline" onClick={() => setRecusando(true)}>Recusar</Button>}
              {!rede && podePedir && p.situacao === 'enviado' && <Button variant="outline" disabled={ocupado} onClick={() => void mandar('encerrar')}>Cancelar o pedido</Button>}
            </Inline>
          )}
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
