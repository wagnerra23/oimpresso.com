// SellReturn/Presente — Troca de presente (/vendas/troca-de-presente). Chave `cupom_de_presente` (UC-VLOJ-215 a 219).
// Três passos numa tela: ler o cupom, escolher a peça, dizer quem trouxe. O vale vai para quem trouxe.
// Esta tela NÃO mostra quem comprou, o preço das peças nem o total da venda: o servidor nem manda. Só o crédito.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline, Stack } from '@/Components/layout';
import CustomerSearchAutocomplete, { type CustomerSearchResult } from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import { enviarJson } from '@/Lib/enviarJson';

interface Peca { linha: number; nome: string; tamanho: string | null; sku: string; quantidade: number; podem_voltar: number }
interface Achada { venda: { id: number; numero: string; data: string }; pecas: Peca[] }
interface Feita { numero: string; credito: number; cliente: string }

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string) => iso.split('-').reverse().join('/');
const primeiro = (erros: Record<string, string>) => Object.values(erros)[0] ?? '';

export default function TrocaDePresente({ codigo: inicial = '' }: { codigo?: string }) {
  const [codigo, setCodigo] = useState(inicial);
  const [achada, setAchada] = useState<Achada | null>(null);
  const [volta, setVolta] = useState<Record<number, number>>({});
  const [credito, setCredito] = useState<number | null>(null);
  const [cliente, setCliente] = useState<CustomerSearchResult | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const [feita, setFeita] = useState<Feita | null>(null);
  const campo = useRef<HTMLInputElement>(null);

  const escolhidas = Object.entries(volta).filter(([, q]) => q > 0).map(([linha, quantidade]) => ({ linha: Number(linha), quantidade }));
  const pedido = JSON.stringify(escolhidas);

  async function procurar() {
    if (!codigo.trim() || ocupado) return;
    setOcupado(true); setErro(''); setAchada(null); setVolta({}); setCredito(null); setFeita(null);
    const r = await enviarJson<Achada>('/vendas/troca-de-presente/achar', { codigo: codigo.trim() });
    setOcupado(false);
    if (r.ok) setAchada(r.dados); else setErro(primeiro(r.erros));
  }

  // O crédito é do servidor: o que foi pago pelas peças escolhidas.
  useEffect(() => {
    setCredito(null);
    if (!achada || pedido === '[]') return;
    let vivo = true;
    const espera = setTimeout(() => {
      void enviarJson<{ credito: number }>(`/vendas/troca-de-presente/${achada.venda.id}/credito`, { pecas: JSON.parse(pedido) }).then((r) => {
        if (!vivo) return;
        if (r.ok) { setCredito(r.dados.credito); setErro(''); } else setErro(primeiro(r.erros));
      });
    }, 200);
    return () => { vivo = false; clearTimeout(espera); };
  }, [achada, pedido]);

  async function trocar() {
    if (!achada || !cliente || escolhidas.length === 0 || ocupado) return;
    setOcupado(true); setErro('');
    const r = await enviarJson<Feita>(`/vendas/troca-de-presente/${achada.venda.id}`, { pecas: escolhidas, contact_id: cliente.id });
    setOcupado(false);
    if (r.ok) { setFeita(r.dados); setAchada(null); setCliente(null); setCodigo(''); } else setErro(primeiro(r.erros));
  }

  const recomecar = () => { setFeita(null); setErro(''); campo.current?.focus(); };

  return (
    <>
      <Head title="Troca de presente" />
      <PageHeader title="Troca de presente" subtitle="Leia o cupom, escolha a peça e dê o vale a quem trouxe o presente." />
      <Stack gap={4} align="stretch" className="max-w-3xl px-4 py-6 md:px-6">
        {feita && (
          <Card data-testid="troca-feita">
            <CardHeader><CardTitle className="text-base">Troca feita: {feita.numero}</CardTitle></CardHeader>
            <CardContent>
              <Stack gap={3} align="start">
                <p role="status" className="text-lg">{feita.cliente} tem {brl(feita.credito)} de vale para usar na loja.</p>
                <p className="text-sm text-muted-foreground">Na venda nova, escolha esta cliente: o vale é abatido sozinho.</p>
                <Button variant="outline" onClick={recomecar}>Outra troca</Button>
              </Stack>
            </CardContent>
          </Card>
        )}

        <Card>
          <CardHeader><CardTitle className="text-base">1. Cupom de presente</CardTitle></CardHeader>
          <CardContent>
            <form onSubmit={(e) => { e.preventDefault(); void procurar(); }}>
              <Stack gap={1} align="stretch">
                <Label htmlFor="codigo">Código de barras ou número da venda</Label>
                <Inline gap={2} wrap>
                  <Input ref={campo} id="codigo" className="max-w-xs" autoFocus autoComplete="off" value={codigo} onChange={(e) => setCodigo(e.target.value)} />
                  <Button type="submit" disabled={!codigo.trim() || ocupado}>Procurar</Button>
                </Inline>
              </Stack>
            </form>
          </CardContent>
        </Card>

        {achada && (
          <>
            <Card>
              <CardHeader><CardTitle className="text-base">2. O que está voltando</CardTitle></CardHeader>
              <CardContent>
                <p className="mb-2 text-sm text-muted-foreground">Venda {achada.venda.numero}, de {dia(achada.venda.data)}</p>
                <ul className="divide-y divide-border">
                  {achada.pecas.map((p) => (
                    <li key={p.linha} className="py-3">
                      <Inline gap={3} justify="between" wrap>
                        <Stack gap={0} align="start">
                          <span className="font-medium">{p.nome}{p.tamanho ? ` · ${p.tamanho}` : ''}</span>
                          <span className="text-xs text-muted-foreground">
                            {p.sku} · {p.podem_voltar > 0 ? `${p.podem_voltar.toLocaleString('pt-BR')} de ${p.quantidade.toLocaleString('pt-BR')} podem voltar` : 'já voltou'}
                          </span>
                        </Stack>
                        <NumericInputPtBR
                          aria-label={`Quantas de ${p.nome}${p.tamanho ? ` ${p.tamanho}` : ''} voltam`} className="w-24" precision={0} disabled={p.podem_voltar <= 0}
                          value={volta[p.linha] ?? 0} onChange={(n) => setVolta({ ...volta, [p.linha]: Math.min(Math.max(n, 0), p.podem_voltar) })}
                        />
                      </Inline>
                    </li>
                  ))}
                </ul>
              </CardContent>
            </Card>

            <Card>
              <CardHeader><CardTitle className="text-base">3. Quem trouxe o presente</CardTitle></CardHeader>
              <CardContent>
                <Stack gap={3} align="stretch">
                  <CustomerSearchAutocomplete defaultName="Busque ou cadastre" onSelect={setCliente} onClear={() => setCliente(null)} />
                  <Inline gap={3} justify="between" wrap>
                    <p className="text-lg" role="status">{credito === null ? 'Escolha a peça para ver o vale.' : `Vale de ${brl(credito)}`}</p>
                    <Button disabled={ocupado || !cliente || credito === null || credito <= 0} onClick={() => void trocar()}>
                      {ocupado ? 'Registrando…' : 'Receber a peça e dar o vale'}
                    </Button>
                  </Inline>
                </Stack>
              </CardContent>
            </Card>
          </>
        )}
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      </Stack>
    </>
  );
}

TrocaDePresente.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
