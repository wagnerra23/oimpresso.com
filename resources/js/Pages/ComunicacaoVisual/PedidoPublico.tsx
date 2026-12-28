// Rota PÚBLICA sem login — o cliente pede pela internet com o preço na hora (US-COMVIS-053)
// Charter: PedidoPublico.charter.md · Casos: PedidoPublico.casos.md
// O preço vem sempre do servidor; o pedido entra como rascunho e a gráfica confere antes de produzir (Tier 0, ADR 0093).
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Head } from '@inertiajs/react';
import { CheckCircle2, Plus, Trash2 } from 'lucide-react';

import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { medidaDigitada } from './_lib/campo';

interface Props { codigo: string; empresa: string; materiais: { id: number; nome: string }[] }
interface Linha { material: string; l: string; a: string; q: string }

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const n = medidaDigitada;
const metros = (v: string) => n(v).toLocaleString('pt-BR', { maximumFractionDigits: 3 });
const VAZIA: Linha = { material: '', l: '', a: '', q: '1' };
const A_PARTE = 'Este preço é da impressão. Acabamento (bainha, ilhós, corte), criação da arte, entrega e instalação são à parte: a gráfica combina com você antes de produzir.';
const completa = (i: Linha) => i.material !== '' && n(i.l) > 0 && n(i.a) > 0 && Number.isInteger(n(i.q)) && n(i.q) > 0;
const corpo = (itens: Linha[]) => itens.map((i) => ({ material_id: Number(i.material), largura_m: n(i.l), altura_m: n(i.a), quantidade: n(i.q) }));

async function mandar(url: string, dados: unknown): Promise<unknown> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(dados) });
  const data = await res.json().catch(() => null);
  if (!res.ok) throw new Error((data?.errors && (Object.values(data.errors)[0] as string[])[0]) || (res.status === 429 ? 'Muitas tentativas. Espere um minuto.' : data?.message) || 'Não deu certo agora. Tente de novo.');
  return data;
}

export default function PedidoPublico({ codigo, empresa, materiais }: Props) {
  const [itens, setItens] = useState<Linha[]>([{ ...VAZIA, material: materiais.length === 1 ? String(materiais[0]!.id) : '' }]);
  const [preco, setPreco] = useState<{ itens: number[]; total: number } | null>(null);
  const [quem, setQuem] = useState({ nome: '', telefone: '', recado: '', site: '' });
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [feito, setFeito] = useState<{ numero: string | null; total: number; itens: { nome: string; medida: string; valor: number }[] } | null>(null);
  const pedido = useRef(0);
  const prontos = itens.every(completa);
  const chave = JSON.stringify(corpo(itens));

  // O preço acompanha o que foi digitado; resposta de uma conta antiga é jogada fora.
  useEffect(() => {
    setPreco(null);
    if (!prontos) return;
    const este = ++pedido.current;
    const espera = setTimeout(() => {
      mandar(`/pedido-cv/${codigo}/preco`, { itens: JSON.parse(chave) })
        .then((r) => { if (este === pedido.current) { setPreco(r as { itens: number[]; total: number }); setErro(null); } })
        .catch((e: Error) => { if (este === pedido.current) setErro(e.message); });
    }, 500);
    return () => clearTimeout(espera);
  }, [chave, prontos, codigo]);

  function enviar(e: FormEvent) {
    e.preventDefault();
    if (!preco) return;
    setEnviando(true);
    setErro(null);
    mandar(`/pedido-cv/${codigo}`, { itens: corpo(itens), ...quem, total_visto: preco.total })
      .then((r) => setFeito({
        numero: (r as { numero: string | null }).numero, total: preco.total,
        itens: itens.map((i, k) => ({ nome: materiais.find((m) => String(m.id) === i.material)?.nome ?? '', medida: `${i.q} × ${metros(i.l)} × ${metros(i.a)} m`, valor: preco.itens[k] ?? 0 })),
      }))
      .catch((x: Error) => setErro(x.message))
      .finally(() => setEnviando(false));
  }
  const mudar = (i: number, x: Partial<Linha>) => setItens(itens.map((y, k) => (k === i ? { ...y, ...x } : y)));

  return (
    <Inline align="stretch" justify="center" gap={0} className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={`Pedir na ${empresa}`} />
      <main className="w-full max-w-xl space-y-4" data-contract="pedido-publico">
        <header className="text-center"><p className="text-sm text-muted-foreground">{empresa}</p><h1 className="text-xl font-bold">Faça o seu pedido</h1></header>
        {feito ? (
          <Stack gap={4} data-contract="feito">
            <Alert>
              <CheckCircle2 />
              <AlertTitle>Pedido recebido{feito.numero && `: ${feito.numero}`}</AlertTitle>
              <AlertDescription>A gráfica vai conferir e falar com você pelo telefone {quem.telefone} antes de produzir.</AlertDescription>
            </Alert>
            <section aria-label="O que você pediu" className="rounded-lg border bg-card p-5 shadow-sm">
              <ul className="divide-y text-sm">
                {feito.itens.map((i, k) => (
                  <Inline asChild key={k} justify="between" gap={4} className="py-2"><li><span><span className="font-medium">{i.nome}</span><br /><span className="text-muted-foreground">{i.medida}</span></span><span className="tabular-nums">{brl(i.valor)}</span></li></Inline>
                ))}
              </ul>
              <Inline justify="between" className="border-t pt-3"><span className="font-medium">Total</span><span className="text-xl font-bold tabular-nums">{brl(feito.total)}</span></Inline>
              <p className="mt-2 text-xs text-muted-foreground">{A_PARTE}</p>
            </section>
            <Button type="button" variant="outline" onClick={() => { setFeito(null); setItens([{ ...VAZIA, material: materiais.length === 1 ? String(materiais[0]!.id) : '' }]); setQuem({ ...quem, recado: '' }); }}>Fazer outro pedido</Button>
          </Stack>
        ) : (
          <Stack asChild gap={4}>
            <form onSubmit={enviar} className="rounded-lg border bg-card p-5 shadow-sm">
              {itens.map((i, k) => (
                <Stack key={k} gap={2} className={k > 0 ? 'border-t pt-4' : ''} data-contract="item">
                  <Inline gap={2} align="end">
                    <Stack gap={1} className="flex-1">
                      <Label htmlFor={`m${k}`}>Produto</Label>
                      <Select value={i.material} onValueChange={(material) => mudar(k, { material })}>
                        <SelectTrigger id={`m${k}`}><SelectValue placeholder="Escolha" /></SelectTrigger>
                        <SelectContent>{materiais.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.nome}</SelectItem>)}</SelectContent>
                      </Select>
                    </Stack>
                    {itens.length > 1 && <Button type="button" size="icon" variant="ghost" aria-label={`Tirar o item ${k + 1}`} onClick={() => setItens(itens.filter((_, x) => x !== k))}><Trash2 className="h-4 w-4" /></Button>}
                  </Inline>
                  <Grid cols={3} gap={2}>
                    <Stack gap={1}><Label htmlFor={`l${k}`}>Largura (m)</Label><Input id={`l${k}`} inputMode="decimal" value={i.l} onChange={(e) => mudar(k, { l: e.target.value })} required /></Stack>
                    <Stack gap={1}><Label htmlFor={`a${k}`}>Altura (m)</Label><Input id={`a${k}`} inputMode="decimal" value={i.a} onChange={(e) => mudar(k, { a: e.target.value })} required /></Stack>
                    <Stack gap={1}><Label htmlFor={`q${k}`}>Quantidade</Label><Input id={`q${k}`} inputMode="numeric" value={i.q} onChange={(e) => mudar(k, { q: e.target.value })} required /></Stack>
                  </Grid>
                  {preco && <p className="text-right text-sm tabular-nums">{brl(preco.itens[k] ?? 0)}</p>}
                </Stack>
              ))}
              {itens.length < 10 && <div><Button type="button" size="sm" variant="ghost" onClick={() => setItens([...itens, VAZIA])}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Outro item</Button></div>}
              <Inline justify="between" className="border-t pt-4" aria-live="polite">
                <span className="font-medium">Total</span>
                <span className="text-xl font-bold tabular-nums" data-contract="total">{preco ? brl(preco.total) : prontos ? 'Calculando…' : 'Preencha as medidas'}</span>
              </Inline>
              <p className="text-sm text-muted-foreground" data-contract="a-parte">{A_PARTE}</p>
              <Grid cols={2} gap={3}>
                <Stack gap={1}><Label htmlFor="nome">Seu nome</Label><Input id="nome" autoComplete="name" maxLength={120} value={quem.nome} onChange={(e) => setQuem({ ...quem, nome: e.target.value })} required /></Stack>
                <Stack gap={1}><Label htmlFor="tel">Telefone com DDD</Label><Input id="tel" type="tel" autoComplete="tel" maxLength={30} value={quem.telefone} onChange={(e) => setQuem({ ...quem, telefone: e.target.value })} required /></Stack>
              </Grid>
              <Stack gap={1}><Label htmlFor="recado">Recado (opcional)</Label><Textarea id="recado" rows={2} placeholder="Acabamento, prazo, se já tem a arte" maxLength={500} value={quem.recado} onChange={(e) => setQuem({ ...quem, recado: e.target.value })} /></Stack>
              <div className="sr-only" aria-hidden="true"><label>Site<input tabIndex={-1} autoComplete="off" value={quem.site} onChange={(e) => setQuem({ ...quem, site: e.target.value })} /></label></div>
              {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
              <Button type="submit" disabled={enviando || !preco}>{enviando ? 'Enviando…' : 'Enviar pedido'}</Button>
              <p className="text-xs text-muted-foreground">Seu nome e telefone vão só para {empresa}, para tratar deste pedido. Nada é cobrado agora.</p>
            </form>
          </Stack>
        )}
      </main>
    </Inline>
  );
}
