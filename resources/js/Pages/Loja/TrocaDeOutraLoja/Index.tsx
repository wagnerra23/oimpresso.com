// Loja/TrocaDeOutraLoja — Troca de outra loja (/loja/troca-de-outra-loja). Chave `troca_de_outra_loja` (UC-VLOJ-405 a 407).
// Acha a venda pelo número do papel e abre a tela de devolução de sempre.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { dia, primeiroErro } from '../_shared/texto';

interface Venda { id: number; numero: string; data: string; loja: string }

export default function TrocaDeOutraLoja() {
  const [numero, setNumero] = useState('');
  const [vendas, setVendas] = useState<Venda[]>([]);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);

  async function achar() {
    setOcupado(true); setErro(''); setVendas([]);
    const r = await enviarJson<{ vendas: Venda[] }>('/loja/troca-de-outra-loja', { numero: numero.trim() });
    setOcupado(false);
    if (!r.ok) setErro(primeiroErro(r.erros));
    else setVendas(r.dados.vendas);
  }

  return (
    <>
      <Head title="Troca de outra loja" />
      <PageHeader title="Troca de outra loja" subtitle="A cliente comprou em outra loja da rede e quer trocar aqui. A peça entra no estoque da sua loja." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Card>
          <CardContent className="py-4">
            <form onSubmit={(e) => { e.preventDefault(); if (numero.trim() && !ocupado) void achar(); }}>
              <Stack gap={1} align="stretch">
                <Label htmlFor="troca-numero">Número da venda, como está no cupom ou na nota</Label>
                <Inline gap={2} wrap>
                  <Input id="troca-numero" className="max-w-xs" autoComplete="off" autoFocus maxLength={60} value={numero} onChange={(e) => setNumero(e.target.value)} />
                  <Button type="submit" disabled={!numero.trim() || ocupado}>{ocupado ? 'Procurando…' : 'Procurar'}</Button>
                </Inline>
              </Stack>
            </form>
            {erro && <p role="alert" className="mt-3 text-sm text-destructive">{erro}</p>}
          </CardContent>
        </Card>
        {vendas.length > 0 && (
          <Card>
            <CardContent className="py-2">
              <ul className="divide-y divide-border">
                {vendas.map((v) => (
                  <li key={v.id} className="py-3">
                    <Inline gap={3} justify="between" wrap>
                      <Stack gap={0} align="start">
                        <span className="font-medium">Venda {v.numero}</span>
                        <span className="text-xs text-muted-foreground">{v.loja}, {dia(v.data)}</span>
                      </Stack>
                      <Button aria-label={`Receber a troca da venda ${v.numero} de ${v.loja}`} onClick={() => router.visit(`/vendas/devolucoes/venda/${v.id}`)}>Receber a troca</Button>
                    </Inline>
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        )}
      </Stack>
    </>
  );
}

TrocaDeOutraLoja.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
