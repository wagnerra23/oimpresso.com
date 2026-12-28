// Loja/DevolucaoPeloCorreio — Devolução pelo correio (/loja/devolucao-pelo-correio). Chave `devolucao_pelo_correio` (UC-VLOJ-440 a 443).
// Autoriza com código e prazo, acompanha o pacote e recebe contando as peças.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { linkWhatsApp } from '@/Lib/whatsapp';
import { brl, dia, primeiroErro, qtd } from '../_shared/texto';

interface Devolucao {
  id: number; codigo: string; venda: string; cliente: string | null; celular: string | null; loja: string; situacao: 'autorizada' | 'postada' | 'recebida' | 'cancelada';
  postar_ate: string; atrasada: boolean; rastreio: string | null; recebo: boolean; reembolso_pendente: boolean; valor: number; aviso: string;
  pecas: { linha: number; nome: string; quantidade: number }[];
}
interface Compra { id: number; numero: string; data: string; cliente: string | null; pecas: { linha: number; nome: string; podem_voltar: number }[] }
export interface DevolucaoPeloCorreioProps { lista: Devolucao[]; lojas: Record<string, string>; motivos: Record<string, string>; prazo: string }

const URL = '/loja/devolucao-pelo-correio';
const SITUACAO = { autorizada: ['neutral', 'Esperando postar'], postada: ['neutral', 'A caminho'], recebida: ['success', 'Recebida'], cancelada: ['neutral', 'Cancelada'] } as const;

export default function DevolucaoPeloCorreio({ lista, lojas, motivos, prazo }: DevolucaoPeloCorreioProps) {
  const primeira = Object.keys(lojas)[0] ?? '';
  const [numero, setNumero] = useState('');
  const [compra, setCompra] = useState<Compra | null>(null);
  const [form, setForm] = useState({ motivo: 'desistencia', loja: primeira, postar_ate: prazo });
  const [contagem, setContagem] = useState<Record<number, number>>({});
  const [recebendo, setRecebendo] = useState<Devolucao | null>(null);
  const [acerto, setAcerto] = useState('');
  const [postando, setPostando] = useState<Devolucao | null>(null);
  const [rastreio, setRastreio] = useState('');
  const [erro, setErro] = useState('');
  const [aviso, setAviso] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const aberto = compra !== null || recebendo !== null || postando !== null;

  async function enviar<T>(url: string, corpo: Record<string, unknown>, pronto: (d: T) => void) {
    setOcupado(true); setErro('');
    const r = await enviarJson<T>(url, corpo);
    setOcupado(false);
    if (r.ok) pronto(r.dados);
    else setErro(primeiroErro(r.erros));
  }
  const fechar = (texto: string) => { setCompra(null); setRecebendo(null); setPostando(null); setNumero(''); setAviso(texto); router.reload({ only: ['lista'] }); };
  const pecas = () => Object.entries(contagem).map(([linha, quantidade]) => ({ linha: Number(linha), quantidade }));
  const total = Object.values(contagem).reduce((s, q) => s + q, 0);
  const contar = (linha: number, nome: string, max: number) => (
    <Inline key={linha} gap={3} justify="between">
      <Label htmlFor={`peca-${linha}`} className="min-w-0 flex-1">{nome}<span className="block text-xs text-muted-foreground">até {qtd(max)}</span></Label>
      <NumericInputPtBR id={`peca-${linha}`} className="w-20!" precision={0} value={contagem[linha] ?? 0} onChange={(q) => setContagem({ ...contagem, [linha]: q })} />
    </Inline>
  );

  return (
    <>
      <Head title="Devolução pelo correio" />
      <PageHeader title="Devolução pelo correio" subtitle="Do que foi comprado no site. O estoque e o valor só mudam quando o pacote chega e é contado." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {aviso && <p role="status" className="text-sm">{aviso}</p>}
        {erro && !aberto && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        <Card>
          <CardContent className="py-4">
            <form onSubmit={(e) => {
              e.preventDefault(); setAviso('');
              if (numero.trim()) void enviar<{ compra: Compra }>(`${URL}/achar`, { numero: numero.trim() }, (d) => { setContagem({}); setForm({ motivo: 'desistencia', loja: primeira, postar_ate: prazo }); setCompra(d.compra); });
            }}>
              <Stack gap={1} align="stretch">
                <Label htmlFor="correio-numero">Autorizar uma devolução: número do pedido do site ou da venda</Label>
                <Inline gap={2} wrap>
                  <Input id="correio-numero" className="max-w-xs" autoComplete="off" value={numero} onChange={(e) => setNumero(e.target.value)} />
                  <Button type="submit" disabled={ocupado || !numero.trim()}>Procurar</Button>
                </Inline>
              </Stack>
            </form>
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle className="text-base">Autorizações</CardTitle></CardHeader>
          <CardContent>
            {lista.length === 0 ? <EmptyState icon="package" title="Nenhuma devolução pelo correio" description="Procure o pedido do site para autorizar a primeira." /> : (
              <ul className="divide-y divide-border">
                {lista.map((d) => (
                  <li key={d.id} className="py-3">
                    <Stack gap={2} align="stretch">
                      <Inline gap={2} wrap>
                        <span className="font-mono font-medium">{d.codigo}</span>
                        <Badge variant={d.atrasada ? 'warning' : SITUACAO[d.situacao][0]}>{d.atrasada ? 'Passou do prazo' : SITUACAO[d.situacao][1]}</Badge>
                        {d.reembolso_pendente && <Badge variant="warning">Reembolsar {brl(d.valor)} no canal</Badge>}
                      </Inline>
                      <span className="text-xs text-muted-foreground">
                        Venda {d.venda}, {d.cliente ?? 'sem cliente'}. {d.pecas.map((p) => `${qtd(p.quantidade)} ${p.nome}`).join(', ')}. Volta para {d.loja}.{' '}
                        {d.rastreio ? `Rastreio ${d.rastreio}` : `Postar até ${dia(d.postar_ate)}`}
                      </span>
                      {(d.situacao === 'autorizada' || d.situacao === 'postada') && (
                        <Inline gap={2} wrap>
                          {d.recebo && <Button size="sm" aria-label={`Receber ${d.codigo}`} onClick={() => { setErro(''); setAcerto(''); setContagem(Object.fromEntries(d.pecas.map((p) => [p.linha, 0]))); setRecebendo(d); }}>O pacote chegou</Button>}
                          <Button size="sm" variant="outline" aria-label={`Rastreio de ${d.codigo}`} onClick={() => { setErro(''); setRastreio(d.rastreio ?? ''); setPostando(d); }}>Anotar rastreio</Button>
                          <Button size="sm" variant="outline" asChild><a href={linkWhatsApp(d.celular, d.aviso)} target="_blank" rel="noopener noreferrer">Mandar instruções</a></Button>
                          <Button size="sm" variant="ghost" disabled={ocupado} aria-label={`Cancelar ${d.codigo}`} onClick={() => void enviar(`${URL}/${d.id}/cancelar`, {}, () => fechar('Autorização cancelada.'))}>Cancelar</Button>
                        </Inline>
                      )}
                      {d.reembolso_pendente && d.recebo && <Inline><Button size="sm" variant="outline" disabled={ocupado} onClick={() => void enviar(`${URL}/${d.id}/reembolsada`, {}, () => fechar('Reembolso anotado. Dê baixa na parcela no Financeiro.'))}>Já reembolsei no canal</Button></Inline>}
                    </Stack>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      </Stack>

      <Sheet open={aberto} onOpenChange={(a) => { if (!a) { setCompra(null); setRecebendo(null); setPostando(null); setErro(''); } }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>{compra ? `Autorizar a volta da venda ${compra.numero}` : recebendo ? `Contar o pacote ${recebendo.codigo}` : `Rastreio de ${postando?.codigo ?? ''}`}</SheetTitle>
            <SheetDescription>{compra ? `${compra.cliente ?? 'Sem cliente'}, comprou em ${dia(compra.data)}` : recebendo ? 'Conte o que veio de verdade. Se veio menos, vale o que chegou.' : 'O código que a cliente recebeu ao postar.'}</SheetDescription>
          </SheetHeader>
          <Stack gap={3} align="stretch" className="px-4">
            {compra && (
              <>
                {compra.pecas.filter((p) => p.podem_voltar > 0).map((p) => contar(p.linha, p.nome, p.podem_voltar))}
                {compra.pecas.every((p) => p.podem_voltar <= 0) && <p role="alert" className="text-sm">Todas as peças desta compra já voltaram ou estão a caminho.</p>}
                <Stack gap={1} align="stretch">
                  <Label htmlFor="correio-motivo">Motivo</Label>
                  <Select value={form.motivo} onValueChange={(motivo) => setForm({ ...form, motivo })}>
                    <SelectTrigger id="correio-motivo"><SelectValue /></SelectTrigger>
                    <SelectContent>{Object.entries(motivos).map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1} align="stretch">
                  <Label htmlFor="correio-loja">Loja que recebe</Label>
                  <Select value={form.loja} onValueChange={(loja) => setForm({ ...form, loja })}>
                    <SelectTrigger id="correio-loja"><SelectValue /></SelectTrigger>
                    <SelectContent>{Object.entries(lojas).map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1} align="stretch"><Label htmlFor="correio-prazo">Postar até</Label><Input id="correio-prazo" type="date" value={form.postar_ate} onChange={(e) => setForm({ ...form, postar_ate: e.target.value })} /></Stack>
              </>
            )}
            {recebendo && (
              <>
                {recebendo.pecas.map((p) => contar(p.linha, p.nome, p.quantidade))}
                <Stack gap={1} align="stretch">
                  <Label htmlFor="correio-acerto">Como acertar o valor</Label>
                  <Select value={acerto} onValueChange={setAcerto}>
                    <SelectTrigger id="correio-acerto"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent><SelectItem value="reembolso">Devolver o dinheiro no site ou marketplace</SelectItem><SelectItem value="vale">Vale para outra compra</SelectItem></SelectContent>
                  </Select>
                  {acerto === 'reembolso' && <p className="text-xs text-muted-foreground">O sistema não devolve o dinheiro no canal: faça lá. Fica uma parcela a pagar no Financeiro para dar baixa.</p>}
                </Stack>
              </>
            )}
            {postando && <Stack gap={1} align="stretch"><Label htmlFor="correio-rastreio">Código de rastreio</Label><Input id="correio-rastreio" maxLength={40} value={rastreio} onChange={(e) => setRastreio(e.target.value)} /></Stack>}
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          </Stack>
          <SheetFooter>
            {compra && <Button disabled={ocupado || total <= 0 || !form.loja || !form.postar_ate} onClick={() => void enviar<{ codigo: string }>(URL, { ...form, loja: Number(form.loja), venda: compra.id, pecas: pecas() }, (d) => fechar(`Autorizada. Código ${d.codigo}: use "Mandar instruções" para avisar a cliente.`))}>Autorizar</Button>}
            {recebendo && <Button disabled={ocupado || total <= 0 || !acerto} onClick={() => void enviar(`${URL}/${recebendo.id}/receber`, { acerto, pecas: pecas() }, () => fechar('Peças no estoque e valor acertado.'))}>Receber no estoque</Button>}
            {postando && <Button disabled={ocupado || !rastreio.trim()} onClick={() => void enviar(`${URL}/${postando.id}/postada`, { rastreio: rastreio.trim() }, () => fechar('Rastreio anotado.'))}>Gravar</Button>}
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}

DevolucaoPeloCorreio.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
