// Loja/Separacao — Separação (/loja/separacao). Chaves `peca_de_outra_loja` e `pedido_do_site_na_loja` (UC-VLOJ-408 a 419).
// O que esta loja separa e entrega: peça vendida ou reservada por outra loja e pedido do site.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { linkWhatsApp } from '@/Lib/whatsapp';
import { dia, primeiroErro, qtd } from '../_shared/texto';
import ReservarPeca from './_components/ReservarPeca';

interface Item { variation_id: number; product_id?: number; produto: string; grade: string; sku: string; quantidade: number }
export interface Separacao {
  id: number; origem: 'venda' | 'reserva' | 'site'; situacao: 'separar' | 'pronta' | 'entregue'; modo: 'retirada' | 'entrega'; venda: string | null; cliente: string | null;
  celular: string | null; endereco: string | null; loja_sai: string; loja_vendeu: string; minha: boolean; prazo: string | null; vencida: boolean; problema: string | null;
  devolvida: boolean; criada_em: string; recebido_por: string | null; contact_id: number | null; itens: Item[]; aviso: string;
}
export interface Pedido {
  id: number; numero: string; data: string; cliente: string | null; canal: string; frete: string | null; endereco: string | null; modo: 'retirada' | 'entrega'; itens: Item[];
  lojas: { id: number; nome: string; tem_tudo: boolean; sobra: number }[];
}
export interface SeparacaoProps { fila: Separacao[]; pedidos: Pedido[] | null; lojas: Record<string, string>; minhasLojas: number[]; reserva: boolean }

const ORIGEM = { venda: 'Venda', reserva: 'Reserva', site: 'Pedido do site' } as const;
const pecas = (itens: Item[]) => itens.map((i) => `${qtd(i.quantidade)} ${i.produto} ${i.grade}`.trim()).join(', ');

/** Endereço da venda já com a cliente e a peça da reserva. */
export function venderReserva(s: Separacao): string {
  const i = s.itens[0];
  return `/sells/create?contact_id=${s.contact_id ?? ''}&product_id=${i?.product_id ?? ''}&variation_id=${i?.variation_id ?? ''}&qty=${i?.quantidade ?? 1}&origem=loja_separacao:${s.id}`;
}

export default function SeparacaoIndex({ fila, pedidos, lojas, minhasLojas, reserva }: SeparacaoProps) {
  const [erro, setErro] = useState('');
  const [reservando, setReservando] = useState(false);
  const [pergunta, setPergunta] = useState<{ s: Separacao; acao: 'entregar' | 'nao-achei' | 'trocar-loja' } | null>(null);
  const [texto, setTexto] = useState('');
  const [escolhas, setEscolhas] = useState<Record<number, { loja: string; modo: 'retirada' | 'entrega' }>>({});
  const [ocupado, setOcupado] = useState(false);
  const recarregar = () => router.reload({ only: ['fila', 'pedidos'] });

  async function enviar(url: string, corpo: Record<string, unknown>) {
    setOcupado(true); setErro('');
    const r = await enviarJson(url, corpo);
    setOcupado(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); if (!pergunta) recarregar(); return; }
    setPergunta(null); recarregar();
  }
  const mover = (s: Separacao, acao: string, corpo: Record<string, unknown> = {}) => enviar(`/loja/separacao/${s.id}/${acao}`, corpo);
  const perguntar = (s: Separacao, acao: 'entregar' | 'nao-achei' | 'trocar-loja') => { setErro(''); setTexto(acao === 'entregar' && s.modo === 'retirada' ? s.cliente ?? '' : ''); setPergunta({ s, acao }); };

  const cartao = (s: Separacao) => (
    <li key={s.id} className="py-3">
      <Stack gap={2} align="stretch">
        <Inline gap={2} wrap>
          <span className="font-medium">{pecas(s.itens)}</span>
          <Badge variant="neutral">{ORIGEM[s.origem]}{s.venda ? ` ${s.venda}` : ''}</Badge>
          {s.vencida && <Badge variant="warning">Prazo vencido</Badge>}
          {s.devolvida && <Badge variant="warning">Cliente devolveu: não entregue</Badge>}
        </Inline>
        <span className="text-xs text-muted-foreground">
          {s.itens.map((i) => i.sku).join(', ')}. {s.cliente ?? 'Sem cliente'}{s.minha ? `, atendida por ${s.loja_vendeu}` : `, sai de ${s.loja_sai}`}.{' '}
          {s.modo === 'entrega' ? `Entregar em ${s.endereco ?? 'endereço não informado'}` : `Retira em ${s.loja_sai}`}{s.prazo ? `, guardar até ${dia(s.prazo)}` : ''}.
        </span>
        {s.problema && <p role="alert" className="text-sm text-destructive">{s.loja_sai}: {s.problema}</p>}
        {s.situacao === 'entregue'
          ? <span className="text-xs text-muted-foreground">Entregue{s.recebido_por ? ` a ${s.recebido_por}` : ''}</span>
          : (
            <Inline gap={2} wrap>
              {s.minha && s.situacao === 'separar' && !s.devolvida && <Button size="sm" disabled={ocupado} onClick={() => void mover(s, 'pronta')}>Separei</Button>}
              {s.situacao === 'pronta' && (
                <>
                  {s.minha && s.origem !== 'reserva' && !s.devolvida && <Button size="sm" onClick={() => perguntar(s, 'entregar')}>Entregar</Button>}
                  <Button size="sm" variant="outline" asChild><a href={linkWhatsApp(s.celular, s.aviso)} target="_blank" rel="noopener noreferrer">Avisar pelo WhatsApp</a></Button>
                </>
              )}
              {s.origem === 'reserva' && <Button size="sm" variant="outline" onClick={() => router.visit(venderReserva(s))}>Vender</Button>}
              {s.minha && !s.problema && <Button size="sm" variant="ghost" onClick={() => perguntar(s, 'nao-achei')}>Não achei a peça</Button>}
              {!s.devolvida && <Button size="sm" variant="ghost" onClick={() => perguntar(s, 'trocar-loja')}>Trocar a loja</Button>}
              {(s.origem !== 'venda' || s.devolvida) && <Button size="sm" variant="ghost" disabled={ocupado} onClick={() => void mover(s, 'cancelar')}>{s.origem === 'reserva' ? 'Cancelar reserva' : 'Tirar da fila'}</Button>}
            </Inline>
          )}
      </Stack>
    </li>
  );
  const grupos: [string, Separacao[]][] = [
    ['Para separar', fila.filter((s) => s.minha && s.situacao === 'separar')],
    ['Prontas para entregar', fila.filter((s) => s.minha && s.situacao === 'pronta')],
    ['Vendidas ou reservadas aqui, saindo de outra loja', fila.filter((s) => !s.minha && s.situacao !== 'entregue')],
    ['Entregues nos últimos 7 dias', fila.filter((s) => s.situacao === 'entregue')],
  ];

  return (
    <>
      <Head title="Separação" />
      <PageHeader title="Separação" subtitle="Peças para separar e entregar nesta loja, e o que você vendeu e sai de outra."
        actions={reserva && <Button onClick={() => setReservando(true)}>Reservar em outra loja</Button>} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {erro && !pergunta && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        {pedidos && pedidos.length > 0 && (
          <Card>
            <CardHeader><CardTitle className="text-base">Pedidos do site sem loja</CardTitle></CardHeader>
            <CardContent>
              <ul className="divide-y divide-border">
                {pedidos.map((v) => {
                  const e = escolhas[v.id] ?? { loja: v.lojas[0]?.tem_tudo ? String(v.lojas[0].id) : '', modo: v.modo };
                  return (
                    <li key={v.id} className="py-3">
                      <Stack gap={2} align="stretch">
                        <span className="font-medium">{pecas(v.itens)}</span>
                        <span className="text-xs text-muted-foreground">{v.canal}, pedido {v.numero}, {dia(v.data)}, {v.cliente ?? 'sem cliente'}{v.frete ? `, ${v.frete}` : ''}</span>
                        {!v.lojas.some((l) => l.tem_tudo) && <p role="alert" className="text-sm text-destructive">Nenhuma loja tem todas as peças deste pedido.</p>}
                        <Inline gap={2} wrap>
                          <Select value={e.loja} onValueChange={(loja) => setEscolhas({ ...escolhas, [v.id]: { ...e, loja } })}>
                            <SelectTrigger size="sm" aria-label={`Loja do pedido ${v.numero}`}><SelectValue placeholder="Escolha a loja" /></SelectTrigger>
                            <SelectContent>{v.lojas.filter((l) => l.tem_tudo).map((l, i) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}{i === 0 ? ' (sugerida)' : ''}, ficam {qtd(l.sobra)}</SelectItem>)}</SelectContent>
                          </Select>
                          <Select value={e.modo} onValueChange={(m) => setEscolhas({ ...escolhas, [v.id]: { ...e, modo: m as 'retirada' | 'entrega' } })}>
                            <SelectTrigger size="sm" aria-label={`Entrega do pedido ${v.numero}`}><SelectValue /></SelectTrigger>
                            <SelectContent><SelectItem value="retirada">Cliente retira</SelectItem><SelectItem value="entrega">A loja envia</SelectItem></SelectContent>
                          </Select>
                          <Button size="sm" disabled={ocupado || !e.loja} aria-label={`Mandar o pedido ${v.numero} para a loja`} onClick={() => void enviar(`/loja/separacao/pedidos/${v.id}`, { loja: Number(e.loja), modo: e.modo })}>Mandar para a loja</Button>
                        </Inline>
                      </Stack>
                    </li>
                  );
                })}
              </ul>
            </CardContent>
          </Card>
        )}
        {fila.length === 0
          ? <EmptyState icon="package" title="Nada para separar" description={reserva ? 'A venda com saída de outra loja e a reserva aparecem aqui.' : 'O pedido do site aparece aqui depois que você escolhe a loja.'} />
          : grupos.filter(([, l]) => l.length > 0).map(([titulo, l]) => (
            <Card key={titulo}>
              <CardHeader><CardTitle className="text-base">{titulo} ({l.length})</CardTitle></CardHeader>
              <CardContent><ul className="divide-y divide-border">{l.map(cartao)}</ul></CardContent>
            </Card>
          ))}
      </Stack>

      {reservando && <ReservarPeca lojas={lojas} minhasLojas={minhasLojas} onFechar={() => setReservando(false)} onReservou={() => { setReservando(false); recarregar(); }} />}

      <Sheet open={pergunta !== null} onOpenChange={(a) => { if (!a) setPergunta(null); }}>
        <SheetContent side="right" className="w-full sm:max-w-md">
          <SheetHeader>
            <SheetTitle>{pergunta?.acao === 'entregar' ? 'Quem recebeu?' : pergunta?.acao === 'nao-achei' ? 'O que houve com a peça?' : 'Sair de qual loja?'}</SheetTitle>
            <SheetDescription>{pergunta ? pecas(pergunta.s.itens) : ''}</SheetDescription>
          </SheetHeader>
          <Stack gap={2} align="stretch" className="px-4">
            {pergunta?.acao === 'trocar-loja'
              ? (
                <Select value={texto} onValueChange={setTexto}>
                  <SelectTrigger aria-label="Loja"><SelectValue placeholder="Escolha a loja" /></SelectTrigger>
                  <SelectContent>{Object.entries(lojas).filter(([, nome]) => nome !== pergunta.s.loja_sai).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}</SelectContent>
                </Select>
              )
              : (
                <>
                  <Label htmlFor="separacao-texto">{pergunta?.acao === 'entregar' ? 'Nome de quem recebeu ou da transportadora' : 'Conte em uma linha'}</Label>
                  <Input id="separacao-texto" maxLength={120} value={texto} onChange={(e) => setTexto(e.target.value)} />
                </>
              )}
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          </Stack>
          <SheetFooter>
            <Button variant="outline" onClick={() => setPergunta(null)}>Voltar</Button>
            <Button disabled={ocupado || !texto.trim()}
              onClick={() => pergunta && void mover(pergunta.s, pergunta.acao, pergunta.acao === 'entregar' ? { recebido_por: texto.trim() } : pergunta.acao === 'nao-achei' ? { problema: texto.trim() } : { loja: Number(texto) })}>
              Gravar
            </Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}

SeparacaoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
