// Loja/Salao — Repor o salão (/loja/salao). Chave `reposicao_do_salao` (UC-VLOJ-445 a 447).
// O que está no depósito da loja e falta no salão, tamanho por tamanho.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { primeiroErro, qtd } from '../_shared/texto';

interface Peca { variation_id: number; nome: string; sku: string; vendeu: number; saldo: number; salao: number; deposito: number; ideal: number; repor: number }
export interface SalaoProps { loja: number; lojas: Record<string, string>; busca: string; todas: boolean; ideal: number; pecas: Peca[]; faltam: number }

export default function Salao({ loja, lojas, busca, todas, ideal, pecas, faltam }: SalaoProps) {
  const [q, setQ] = useState(busca);
  const [contando, setContando] = useState<{ peca: Peca; no_salao: number; ideal: number } | null>(null);
  const [erro, setErro] = useState<{ id: number; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const ir = (dados: Record<string, string>) => router.get('/loja/salao', { loja: String(loja), ...(q.trim() ? { q: q.trim() } : {}), ...(todas ? { todas: '1' } : {}), ...dados }, { preserveScroll: true });

  async function enviar(p: Peca, acao: string, corpo: Record<string, unknown>) {
    setOcupado(true); setErro(null);
    const r = await enviarJson(`/loja/salao/${p.variation_id}/${acao}`, { loja, ...corpo });
    setOcupado(false);
    if (!r.ok) { setErro({ id: p.variation_id, texto: primeiroErro(r.erros) }); return; }
    setContando(null); router.reload({ only: ['pecas', 'faltam'] });
  }

  return (
    <>
      <Head title="Repor o salão" />
      <PageHeader title="Repor o salão" subtitle={`O que está no depósito e falta exposto. Ideal: ${ideal} de cada tamanho, ou o que você marcar na peça.`}
        actions={Object.keys(lojas).length > 1 && (
          <Select value={String(loja)} onValueChange={(v) => ir({ loja: v })}>
            <SelectTrigger aria-label="Loja"><SelectValue /></SelectTrigger>
            <SelectContent>{Object.entries(lojas).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}</SelectContent>
          </Select>
        )} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Inline gap={2} wrap>
          <form onSubmit={(e) => { e.preventDefault(); ir(q.trim() ? {} : { q: '' }); }}><Input type="search" aria-label="Procurar peça" placeholder="Nome ou código" value={q} onChange={(e) => setQ(e.target.value)} /></form>
          <Button variant="outline" size="sm" onClick={() => ir({ todas: todas ? '0' : '1' })}>{todas ? 'Só o que falta repor' : 'Ver todas as peças'}</Button>
        </Inline>
        <Card>
          <CardContent className="py-2">
            {pecas.length === 0
              ? <EmptyState icon="shirt" title={todas ? 'Nenhuma peça com estoque' : 'Salão completo'} description={todas ? 'Mude a loja ou a busca.' : 'Nada do depósito está faltando no salão.'} />
              : (
                <ul className="divide-y divide-border">
                  {pecas.map((p) => (
                    <li key={p.variation_id} className="py-3">
                      <Inline gap={3} justify="between" wrap>
                        <Stack gap={0} align="start">
                          <Inline gap={2} wrap><span className="font-medium">{p.nome}</span>{p.salao <= 0 && <Badge variant="warning">Nenhuma no salão</Badge>}</Inline>
                          <span className="text-xs text-muted-foreground">{p.sku}. Salão {qtd(p.salao)}, depósito {qtd(p.deposito)}, vendeu {qtd(p.vendeu)} em 30 dias</span>
                          {erro?.id === p.variation_id && !contando && <p role="alert" className="text-sm text-destructive">{erro.texto}</p>}
                        </Stack>
                        <Inline gap={2}>
                          {p.repor > 0 && <Button size="sm" disabled={ocupado} aria-label={`Levei ${qtd(p.repor)} de ${p.nome}`} onClick={() => void enviar(p, 'levar', { quantidade: p.repor })}>Levei {qtd(p.repor)}</Button>}
                          <Button size="sm" variant="outline" aria-label={`Contar ${p.nome} no salão`} onClick={() => { setErro(null); setContando({ peca: p, no_salao: p.salao, ideal: p.ideal }); }}>Contar</Button>
                        </Inline>
                      </Inline>
                    </li>
                  ))}
                </ul>
              )}
            {faltam > 0 && <p className="py-2 text-xs text-muted-foreground">Mais {faltam} peças. Resolva estas ou procure pelo nome.</p>}
          </CardContent>
        </Card>
      </Stack>

      <Sheet open={contando !== null} onOpenChange={(a) => { if (!a) setContando(null); }}>
        <SheetContent side="right" className="w-full sm:max-w-md">
          <SheetHeader>
            <SheetTitle>{contando?.peca.nome}</SheetTitle>
            <SheetDescription>{contando ? `A loja tem ${qtd(contando.peca.saldo)} ao todo. O que não está no salão conta como depósito.` : ''}</SheetDescription>
          </SheetHeader>
          {contando && (
            <Stack gap={3} align="stretch" className="px-4">
              <Stack gap={1} align="stretch"><Label htmlFor="salao-qtd">Quantas estão no salão agora</Label><NumericInputPtBR id="salao-qtd" precision={0} value={contando.no_salao} onChange={(n) => setContando({ ...contando, no_salao: n })} /></Stack>
              <Stack gap={1} align="stretch"><Label htmlFor="salao-ideal">Quantas quero expor deste tamanho</Label><NumericInputPtBR id="salao-ideal" precision={0} value={contando.ideal} onChange={(n) => setContando({ ...contando, ideal: n })} /></Stack>
              {erro && <p role="alert" className="text-sm text-destructive">{erro.texto}</p>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setContando(null)}>Voltar</Button>
            <Button disabled={ocupado} onClick={() => contando && void enviar(contando.peca, 'contar', { no_salao: contando.no_salao, ideal: contando.ideal === ideal ? null : contando.ideal })}>Gravar</Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}

Salao.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
