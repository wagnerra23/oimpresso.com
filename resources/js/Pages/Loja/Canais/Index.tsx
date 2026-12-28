// Loja/Canais — Estoque na internet (/loja/canais). Chaves `estoque_de_seguranca` e `saldo_no_mercado_livre` (UC-VLOJ-435 a 439).
// Quantas peças cada canal não vê, e os anúncios que recebem o saldo da loja.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import ProductSearchAutocomplete from '@/Pages/Sells/_components/ProductSearchAutocomplete';
import { primeiroErro } from '../_shared/texto';

interface Canal { canal: string; nome: string; local: string | null; guardar: number; todas_as_lojas: boolean }
interface Anuncio { id: number; item: string; produto: string; ligado: boolean; tamanhos: { sku: string; vai: number }[]; enviado: number | null; quando: string | null; erro: string | null }
export interface CanaisProps { canais: Canal[]; anuncios: Anuncio[] | null; contas: { id: number; nome: string; local: string | null; local_id: number | null; ativa: boolean }[] }

function CartaoDoCanal({ c }: { c: Canal }) {
  const [guardar, setGuardar] = useState(c.guardar);
  const [todas, setTodas] = useState(c.todas_as_lojas);
  const [msg, setMsg] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);

  async function salvar() {
    setOcupado(true);
    const r = await enviarJson<{ produtos: number }>(`/loja/canais/${c.canal}`, { guardar, todas_as_lojas: todas });
    setOcupado(false);
    setMsg(r.ok ? { ok: true, texto: `Salvo. O novo saldo de ${r.dados.produtos} produtos vai para o canal em alguns minutos.` } : { ok: false, texto: primeiroErro(r.erros) });
    if (r.ok) router.reload({ only: ['anuncios'] });
  }

  return (
    <Card>
      <CardHeader><CardTitle className="text-base">{c.nome}</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3} align="stretch">
          <p className="text-sm text-muted-foreground">{c.local ? `Vende o estoque de ${c.local}.` : 'Ainda sem conexão ou sem local de venda escolhido. O que salvar aqui vale quando conectar.'}</p>
          <Inline gap={2} wrap>
            <Label htmlFor={`guardar-${c.canal}`}>Guardar de cada tamanho</Label>
            <NumericInputPtBR id={`guardar-${c.canal}`} className="w-20!" precision={0} value={guardar} onChange={setGuardar} />
            <span className="text-sm">peças</span>
          </Inline>
          <p className="text-xs text-muted-foreground">Com 5 na loja, o canal vê {Math.max(0, 5 - guardar)}. As reservadas para clientes também saem da conta.</p>
          <Inline gap={2}>
            <Checkbox id={`todas-${c.canal}`} checked={todas} onCheckedChange={(v) => setTodas(v === true)} />
            <Label htmlFor={`todas-${c.canal}`}>Somar o estoque de todas as lojas</Label>
          </Inline>
          {msg && <p role={msg.ok ? 'status' : 'alert'} className={'text-sm ' + (msg.ok ? '' : 'text-destructive')}>{msg.texto}</p>}
          <Inline><Button size="sm" disabled={ocupado || guardar < 0} aria-label={`Salvar ${c.nome}`} onClick={() => void salvar()}>{ocupado ? 'Gravando…' : 'Salvar'}</Button></Inline>
        </Stack>
      </CardContent>
    </Card>
  );
}

export default function Canais({ canais, anuncios, contas }: CanaisProps) {
  const [item, setItem] = useState('');
  const [produto, setProduto] = useState<{ id: number; nome: string } | null>(null);
  const [msg, setMsg] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const conta = contas.find((c) => c.ativa) ?? contas[0];

  async function enviar(url: string, corpo: Record<string, unknown>, texto: string) {
    setOcupado(true); setMsg(null);
    const r = await enviarJson(url, corpo);
    setOcupado(false);
    setMsg(r.ok ? { ok: true, texto } : { ok: false, texto: primeiroErro(r.erros) });
    if (r.ok) { setItem(''); setProduto(null); router.reload({ only: ['anuncios'] }); }
  }

  return (
    <>
      <Head title="Estoque na internet" />
      <PageHeader title="Estoque na internet" subtitle="Quanto do estoque a loja virtual e o marketplace podem vender." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {canais.map((c) => <CartaoDoCanal key={c.canal} c={c} />)}
        {anuncios && (
          <Card>
            <CardHeader><CardTitle className="text-base">Anúncios do Mercado Livre</CardTitle></CardHeader>
            <CardContent>
              <Stack gap={4} align="stretch">
                {!conta && <p role="status" className="text-sm">Nenhuma conta conectada. <a className="text-primary underline" href="/marketplaces/pedidos">Conectar o Mercado Livre</a></p>}
                {conta && (!conta.ativa || !conta.local) && <p role="alert" className="text-sm text-destructive">A conta {conta.nome} {conta.ativa ? 'está sem local de venda' : 'precisa ser conectada de novo'}. <a className="underline" href="/marketplaces/pedidos">Resolver</a></p>}
                {conta?.local_id && (
                  <Stack gap={2} align="stretch">
                    <Label htmlFor="anuncio-item">Ligar um anúncio a um produto</Label>
                    <Input id="anuncio-item" className="max-w-xs" placeholder="MLB1234567890" value={item} onChange={(e) => setItem(e.target.value)} />
                    {produto
                      ? <Inline gap={2}><span className="text-sm">{produto.nome}</span><Button size="sm" variant="link" onClick={() => setProduto(null)}>Trocar</Button></Inline>
                      : <ProductSearchAutocomplete locationId={conta.local_id} onSelect={(p) => setProduto({ id: p.product_id, nome: p.name })} />}
                    <p className="text-xs text-muted-foreground">Em produto com tamanhos, cada variação do anúncio é achada pelo SKU. O anúncio continua o mesmo: só a quantidade muda.</p>
                    <Inline><Button size="sm" disabled={ocupado || !item.trim() || !produto} onClick={() => produto && void enviar('/loja/canais/anuncios', { conta: conta.id, item: item.trim(), product_id: produto.id }, 'Anúncio ligado. Confira as quantidades e use "Enviar agora".')}>Ligar</Button></Inline>
                  </Stack>
                )}
                {msg && <p role={msg.ok ? 'status' : 'alert'} className={'text-sm ' + (msg.ok ? '' : 'text-destructive')}>{msg.texto}</p>}
                {anuncios.length === 0
                  ? <EmptyState icon="package" title="Nenhum anúncio ligado" description="Ligue o anúncio ao produto para o saldo ir sozinho." />
                  : (
                    <ul className="divide-y divide-border">
                      {anuncios.map((a) => (
                        <li key={a.id} className="py-3">
                          <Inline gap={3} justify="between" wrap>
                            <Stack gap={0} align="start">
                              <Inline gap={2} wrap><span className="font-medium">{a.produto}</span><Badge variant={a.ligado ? (a.erro ? 'warning' : 'success') : 'neutral'}>{a.ligado ? (a.erro ? 'Com problema' : 'Ligado') : 'Desligado'}</Badge></Inline>
                              <span className="text-xs text-muted-foreground">{a.item}. {a.quando ? `Enviado ${a.enviado ?? 0} em ${a.quando.slice(8, 10)}/${a.quando.slice(5, 7)} ${a.quando.slice(11)}` : 'Ainda não enviado'}</span>
                              {a.ligado && <span className="text-xs">Vai agora: {a.tamanhos.map((t) => `${t.sku} ${t.vai}`).join(', ') || 'escolha o local de venda da conta'}</span>}
                              {a.erro && <span role="alert" className="text-sm text-destructive">{a.erro}</span>}
                            </Stack>
                            {a.ligado && (
                              <Inline gap={2}>
                                <Button size="sm" variant="outline" disabled={ocupado} aria-label={`Enviar o saldo de ${a.item}`} onClick={() => void enviar(`/loja/canais/anuncios/${a.id}/enviar`, {}, 'Envio pedido. O resultado aparece aqui em instantes.')}>Enviar agora</Button>
                                <Button size="sm" variant="ghost" disabled={ocupado} aria-label={`Desligar ${a.item}`} onClick={() => void enviar(`/loja/canais/anuncios/${a.id}/desligar`, {}, 'Desligado. O anúncio fica com a última quantidade enviada.')}>Desligar</Button>
                              </Inline>
                            )}
                          </Inline>
                        </li>
                      ))}
                    </ul>
                  )}
              </Stack>
            </CardContent>
          </Card>
        )}
      </Stack>
    </>
  );
}

Canais.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
