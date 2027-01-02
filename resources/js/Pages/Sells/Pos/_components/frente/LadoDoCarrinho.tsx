// O lado esquerdo da frente de caixa: cliente, peças, ações, total e as formas de receber.
import { ArrowLeft, Minus, Pause, Percent, Plus, Repeat, ScrollText, ShoppingCart, Trash2, User, X } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { cn } from '@/Lib/utils';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import { deCentavos, FORMAS_DO_CAIXA, quantas, type Acao, type Cliente, type Conta, type Forma, type Item } from './carrinho';
import { Foto } from './Janela';
import { brl } from '../pos';

interface Props {
  visivel: boolean; cliente: Cliente; itens: Item[]; conta: Conta; credito: number; usarCredito: boolean; restante: number; campanhas: ReactNode; vendedora: ReactNode; divida: number;
  formas: Forma[]; formaAberta: Forma | null; ocupado: boolean; ultimo: number | null; suspensas: number; erros: Record<number, string>;
  pode: { desconto: boolean; trocar: boolean; receber: boolean };
  onVoltar: () => void; onCliente: () => void; onReceberDivida: () => void; onUsarCredito: () => void; onItem: (i: number) => void; onQuantidade: (i: number, q: number) => void;
  onAcao: (a: Acao) => void; onForma: (f: Forma) => void; onConcluirSemReceber: () => void; onSuspensas: () => void;
}

export default function LadoDoCarrinho(p: Props) {
  const vazio = p.itens.length === 0;
  const recebendo = p.formaAberta !== null;
  const lista = useRef<HTMLUListElement>(null);
  useEffect(() => {
    if (p.ultimo !== null) lista.current?.querySelector(`[data-variacao="${p.ultimo}"]`)?.scrollIntoView?.({ block: 'nearest' });
  }, [p.ultimo, p.itens]);
  const acoes = [
    { id: 'desconto', nome: 'Desconto', Icone: Percent, desligada: vazio || !p.pode.desconto },
    { id: 'troca', nome: 'Troca', Icone: Repeat, desligada: !p.pode.trocar },
    { id: 'suspender', nome: 'Suspender', Icone: Pause, desligada: vazio },
    { id: 'orcamento', nome: 'Orçamento', Icone: ScrollText, desligada: vazio },
    { id: 'cancelar', nome: 'Cancelar', Icone: X, desligada: vazio },
  ] as const;
  const formas = FORMAS_DO_CAIXA.filter((f) => p.formas.includes(f.id));

  return (
    <Stack gap={0} asChild><section aria-label="Carrinho" className={cn('min-h-0 border-r border-border bg-card', p.visivel ? 'flex-1 lg:flex-initial' : 'max-lg:hidden')}>
      <Stack gap={0} inert={recebendo} className={cn('min-h-0 flex-1', recebendo && 'opacity-70')}>
        <Inline gap={2} className="border-b border-border px-4 py-3">
          <Button type="button" variant="ghost" size="icon" className="size-11 lg:hidden" aria-label="Voltar aos produtos" onClick={p.onVoltar}><ArrowLeft /></Button>
          <Button type="button" variant="outline" className="h-11 min-w-0 flex-1 justify-start gap-2.5" onClick={p.onCliente}>
            <User /><span className="min-w-0 flex-1 truncate text-left">{p.cliente.nome}</span><kbd aria-hidden="true" className="hidden text-xs text-muted-foreground lg:inline">F4</kbd>
          </Button>
          {p.vendedora}
        </Inline>
        {(p.divida > 0 || p.cliente.credito > 0 || p.cliente.aviso) && (
          <Stack gap={1} align="stretch" className="border-b border-border bg-muted px-4 py-2 text-sm">
            {p.cliente.aviso && <p className="text-warning-fg">{p.cliente.aviso}</p>}
            {p.divida > 0 && (
              <Inline gap={2} justify="between">
                <span>Deve <strong className="font-semibold text-destructive">{brl.format(p.divida)}</strong></span>
                {p.pode.receber && <Button type="button" variant="outline" size="sm" className="h-9" onClick={p.onReceberDivida}>Receber</Button>}
              </Inline>
            )}
            {p.cliente.credito > 0 && (
              <Inline gap={2} justify="between">
                <span>Tem <strong className="font-semibold text-success-fg">{brl.format(p.cliente.credito)}</strong> de crédito</span>
                <Button type="button" variant="outline" size="sm" className="h-9" onClick={p.onUsarCredito}>{p.usarCredito ? 'Não usar' : 'Usar'}</Button>
              </Inline>
            )}
          </Stack>
        )}
        {vazio ? (
          <Stack gap={2} align="center" justify="center" className="flex-1 p-6 text-center text-muted-foreground">
            <ShoppingCart className="size-10" strokeWidth={1.25} />
            <strong className="text-base font-semibold text-foreground">Nenhuma peça ainda</strong>
            <span>Bipe o código ou toque num produto.</span>
            {p.suspensas > 0 && (
              <Button type="button" variant="outline" className="mt-2 h-11 text-foreground" onClick={p.onSuspensas}>
                {p.suspensas === 1 ? 'Retomar a venda suspensa' : `Retomar uma das ${p.suspensas} suspensas`}
              </Button>
            )}
          </Stack>
        ) : (
          <ul ref={lista} className="min-h-0 flex-1 overflow-y-auto">
            {p.itens.map((i, n) => (
              <Grid key={i.variation_id} className="grid-cols-[minmax(0,1fr)_auto_5.25rem] items-center gap-2.5 sm:grid-cols-[2.5rem_minmax(0,1fr)_auto_5.25rem]" asChild><li
                data-variacao={i.variation_id}
                className={cn('border-b border-border px-4 py-2.5', p.erros[i.variation_id] && 'bg-destructive-soft')}
              >
                <Foto src={i.foto} className="hidden size-10 rounded-md sm:block" />
                <button type="button" className="min-h-11 min-w-0 rounded-md text-left hover:text-primary" aria-label={`${i.nome}${i.variacao ? `, ${i.variacao}` : ''}: desconto ou tirar`} onClick={() => p.onItem(n)}>
                  <strong className="line-clamp-2 leading-snug font-medium">{i.nome}</strong>
                  <small className="block truncate text-xs text-muted-foreground">
                    {i.variacao && `${i.variacao} · `}{brl.format(i.preco)}{i.desconto > 0 && <span className="text-success-fg"> −{i.desconto.toLocaleString('pt-BR')}%</span>}
                  </small>
                  {p.erros[i.variation_id] && <small role="alert" className="block text-xs text-destructive">{p.erros[i.variation_id]}</small>}
                </button>
                <Inline gap={0} className="rounded-lg border border-border">
                  <Button type="button" variant="ghost" size="icon" className="size-9" aria-label={i.quantidade > 1 ? `Tirar uma de ${i.nome}` : `Tirar ${i.nome} do carrinho`} onClick={() => p.onQuantidade(n, i.quantidade > 1 ? i.quantidade - 1 : 0)}>
                    {i.quantidade > 1 ? <Minus /> : <Trash2 />}
                  </Button>
                  <Quantidade nome={i.nome} valor={i.quantidade} onMudar={(q) => p.onQuantidade(n, q)} />
                  <Button type="button" variant="ghost" size="icon" className="size-9" aria-label={`Pôr mais uma de ${i.nome}`} onClick={() => p.onQuantidade(n, i.quantidade + 1)}><Plus /></Button>
                </Inline>
                <span className="text-right font-semibold whitespace-nowrap tabular-nums">{deCentavos(p.conta.linhas[n] ?? 0)}</span>
              </li></Grid>
            ))}
          </ul>
        )}
        <Grid cols={5} className="gap-1.5 border-t border-border px-4 pt-2.5">
          {acoes.map(({ id, nome, Icone, desligada }) => (
            <Button
              key={id} type="button" variant="ghost" disabled={desligada || p.ocupado} onClick={() => p.onAcao(id)}
              className={cn('h-13 flex-col gap-1 bg-muted px-0 text-xs font-medium', id === 'cancelar' && 'hover:bg-destructive-soft hover:text-destructive-fg')}
            ><Icone />{nome}</Button>
          ))}
        </Grid>
      </Stack>
      <Stack gap={3} align="stretch" className="px-4 pt-3 pb-3.5">
        {(p.conta.desconto > 0 || p.credito > 0) && (
          <Stack gap={0} align="stretch" className="text-sm text-muted-foreground tabular-nums">
            <Inline justify="between"><span>Soma das peças</span><span>{deCentavos(p.conta.soma)}</span></Inline>
            {p.campanhas}
            {p.credito > 0 && <Inline justify="between" className="text-success-fg"><span>Crédito do cliente</span><span>−{deCentavos(p.credito)}</span></Inline>}
          </Stack>
        )}
        <Inline justify="between" align="end">
          <span><span className="block text-base font-semibold">{p.credito > 0 ? 'Falta receber' : 'Total'}</span><small className="text-sm text-muted-foreground">{vazio ? '' : quantas(p.conta.pecas)}</small></span>
          <strong data-testid="total" className="text-4xl leading-none font-bold tracking-tight tabular-nums sm:text-5xl">{deCentavos(p.restante)}</strong>
        </Inline>
        {!vazio && (p.restante === 0 || !p.pode.receber) ? (
          <Button type="button" className="h-16 text-base" disabled={p.ocupado} onClick={p.onConcluirSemReceber}>{p.restante === 0 ? 'Concluir venda' : 'Concluir e receber depois'}</Button>
        ) : (
          <Grid cols={6} gap={2} className="sm:grid-cols-5" role="group" aria-label="Receber">
            {formas.map((f, n) => {
              const ativa = recebendo ? p.formaAberta === f.id : n === 0;
              return (
                <Button
                  key={f.id} type="button" variant={ativa ? 'default' : 'outline'} aria-pressed={recebendo ? ativa : undefined} disabled={vazio || p.ocupado}
                  className={cn('h-13 flex-col gap-0.5 px-0 font-semibold sm:col-span-1 sm:h-16', n > 2 ? 'col-span-3' : 'col-span-2')} onClick={() => p.onForma(f.id)}
                >{f.nome}<small aria-hidden="true" className="hidden text-xs font-normal lg:block">{f.tecla}</small></Button>
              );
            })}
          </Grid>
        )}
      </Stack>
    </section></Stack>
  );
}

/** Aceita "1,5" (peça por metro ou quilo). Só vale ao sair do campo ou no Enter. */
function Quantidade({ nome, valor, onMudar }: { nome: string; valor: number; onMudar: (q: number) => void }) {
  const texto = valor.toLocaleString('pt-BR', { useGrouping: false });
  const aplica = (e: HTMLInputElement) => {
    const n = Math.round(parseDecimalPtBR(e.value) * 1000) / 1000;
    e.value = texto;
    if (Number.isFinite(n) && n !== valor) onMudar(Math.max(0, n));
  };
  return (
    <Input variant="shadcn"
      key={valor} data-quantidade inputMode="decimal" aria-label={`Quantidade de ${nome}`} defaultValue={texto}
      className="h-9 w-10 border-0 bg-transparent px-0 text-center text-base font-semibold shadow-none md:text-base" onFocus={(e) => e.currentTarget.select()}
      onBlur={(e) => aplica(e.currentTarget)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); e.currentTarget.blur(); } }}
    />
  );
}
