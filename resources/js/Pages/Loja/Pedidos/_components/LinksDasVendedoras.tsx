// Link do catálogo de cada vendedora (UC-VLOJ-560 e 561): o pedido que vem por ele já nasce com ela na comissão.
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { primeiro } from './pedido';

interface Dados { vendedoras: { id: number; nome: string; codigo: string | null }[]; catalogos: { id: number; nome: string; url: string }[]; comissao: boolean }

export default function LinksDasVendedoras({ onFechar }: { onFechar: () => void }) {
  const [d, setD] = useState<Dados | null>(null);
  const [loja, setLoja] = useState('');
  const [aviso, setAviso] = useState('');
  const [trocando, setTrocando] = useState<number | null>(null);
  useEffect(() => {
    fetch('/loja/pedidos/links', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error()))).then((j: Dados) => { setD(j); setLoja(String(j.catalogos[0]?.id ?? '')); })
      .catch(() => setAviso('Não deu para abrir os links. Tente de novo.'));
  }, []);
  const catalogo = d?.catalogos.find((c) => String(c.id) === loja);

  async function mudar(id: number, desligar: boolean) {
    const r = await enviarJson<{ codigo?: string }>(`/loja/pedidos/links/${id}${desligar ? '/desligar' : ''}`, {});
    setTrocando(null);
    if (!r.ok) { setAviso(primeiro(r.erros)); return; }
    setAviso(desligar ? 'Link desligado. Pedido por ele não conta mais para ela.' : 'Link pronto.');
    setD((a) => a && { ...a, vendedoras: a.vendedoras.map((v) => (v.id === id ? { ...v, codigo: r.dados.codigo ?? null } : v)) });
  }

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>Link da vendedora</SheetTitle>
          <SheetDescription>Cada uma divulga o catálogo pelo próprio link. O pedido que vier por ele fica com ela.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} align="stretch" className="px-4 pb-6">
          {d && !d.comissao && <p className="text-sm text-muted-foreground">A comissão por vendedora está desligada nas configurações da empresa. O pedido mostra a vendedora, mas a venda não entra na comissão.</p>}
          {d && d.catalogos.length > 1 && (
            <Stack gap={1} align="stretch">
              <Label htmlFor="link-loja">Catálogo da loja</Label>
              <Select value={loja} onValueChange={setLoja}>
                <SelectTrigger id="link-loja"><SelectValue /></SelectTrigger>
                <SelectContent>{d.catalogos.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>)}</SelectContent>
              </Select>
            </Stack>
          )}
          {aviso && <p role="status" className="text-sm text-muted-foreground">{aviso}</p>}
          {d && d.vendedoras.length === 0 && <p className="text-sm text-muted-foreground">Você não está na lista de vendedoras da empresa.</p>}
          <ul className="divide-y divide-border">
            {catalogo && d?.vendedoras.map((v) => {
              const url = v.codigo ? `${catalogo.url}?v=${v.codigo}` : '';
              return (
                <li key={v.id} className="py-3">
                  <Stack gap={2} align="stretch">
                    <span className="font-medium">{v.nome}</span>
                    {v.codigo === null ? <Button size="sm" variant="outline" className="self-start" aria-label={`Criar link de ${v.nome}`} onClick={() => void mudar(v.id, false)}>Criar link</Button> : (
                      <>
                        <Input readOnly aria-label={`Link de ${v.nome}`} value={url} onFocus={(e) => e.target.select()} />
                        <Inline gap={2} wrap>
                          <Button size="sm" aria-label={`Copiar link de ${v.nome}`} onClick={() => { void navigator.clipboard?.writeText(url).then(() => setAviso(`Link de ${v.nome} copiado.`)); }}>Copiar</Button>
                          {trocando === v.id
                            ? <><span className="text-sm">O link atual para de contar.</span><Button size="sm" variant="outline" onClick={() => void mudar(v.id, false)}>Trocar mesmo assim</Button><Button size="sm" variant="ghost" onClick={() => setTrocando(null)}>Voltar</Button></>
                            : <><Button size="sm" variant="outline" aria-label={`Trocar link de ${v.nome}`} onClick={() => setTrocando(v.id)}>Trocar</Button><Button size="sm" variant="ghost" aria-label={`Desligar link de ${v.nome}`} onClick={() => void mudar(v.id, true)}>Desligar</Button></>}
                        </Inline>
                      </>
                    )}
                  </Stack>
                </li>
              );
            })}
          </ul>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
