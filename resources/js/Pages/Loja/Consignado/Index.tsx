// @memcofre
//   tela: /loja/consignados
//   casos: ./Index.casos.md · charter: ./Index.charter.md
//   permissao: purchase.create · devolver: purchase.update
//   liga por empresa: chave `consignado_do_fornecedor` (RegrasDaLoja)
import { useState, type ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import SupplierCombobox, { type PickedSupplier } from '@/Pages/Purchase/_components/SupplierCombobox';
import type { Pack } from '@/Pages/Purchase/_components/packs';
import { EscolherPecas } from '../_shared/EscolherPecas';
import type { PecaEscolhida } from '../_shared/pecasEscolhidas';
import { Acerto, type Consignado, type ConsignadoAberto } from './_components/Acerto';

export interface ConsignadoProps { consignados: Consignado[]; aberto: ConsignadoAberto | null; lojas: { id: number; nome: string }[]; packs: Pack[]; podeDevolver: boolean }
interface Form { fornecedor: PickedSupplier | null; loja: string; ate: string; observacao: string; pecas: PecaEscolhida[] }

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (v: number) => v.toLocaleString('pt-BR');
const dia = (iso: string) => iso.split('-').reverse().join('/');

export default function ConsignadoIndex({ consignados, aberto, lojas, packs, podeDevolver }: ConsignadoProps) {
  const vazio: Form = { fornecedor: null, loja: lojas.length === 1 ? String(lojas[0]?.id) : '', ate: '', observacao: '', pecas: [] };
  const [form, setForm] = useState<Form | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const pecas = (form?.pecas ?? []).filter((p) => p.quantidade > 0);

  async function receber() {
    if (!form) return;
    setOcupado(true);
    const r = await enviarJson<{ id: number }>('/loja/consignados', {
      contact_id: form.fornecedor?.id, location_id: Number(form.loja), acertar_ate: form.ate || null, observacao: form.observacao.trim() || null,
      pecas: pecas.map(({ variation_id, quantidade, custo }) => ({ variation_id, quantidade, custo })),
    });
    setOcupado(false);
    if (!r.ok) { setErro(Object.values(r.erros)[0] ?? ''); return; }
    setForm(null);
    router.get('/loja/consignados', { ver: r.dados.id });
  }

  return (
    <>
      <Head title="Consignado do fornecedor" />
      <PageHeader title="Consignado do fornecedor" subtitle="A mercadoria entra sem dívida: você paga o que vendeu e devolve o resto." actions={<Button onClick={() => { setErro(''); setForm(vazio); }}>Receber consignado</Button>} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {aberto ? <Acerto key={aberto.id} c={aberto} podeDevolver={podeDevolver} /> : consignados.length === 0
          ? <EmptyState icon="handshake" title="Nenhum consignado" description="Quando o fornecedor deixar mercadoria para você pagar só o que vender, receba por aqui." />
          : (
            <ul className="divide-y divide-border rounded-lg border px-3">
              {consignados.map((c) => (
                <li key={c.id} className="py-3">
                  <Inline wrap justify="between" gap={3}>
                    <Stack gap={0} align="start">
                      <Inline gap={2} wrap><Text size="sm" weight="medium">{c.fornecedor}</Text><Badge variant={c.encerrado ? 'neutral' : 'info'}>{c.encerrado ? 'Encerrado' : 'Aberto'}</Badge></Inline>
                      <Text size="xs" tone="muted">{c.ref} · {c.loja} · recebido em {dia(c.data)}{c.acertar_ate && !c.encerrado ? ` · acertar até ${dia(c.acertar_ate)}` : ''}</Text>
                    </Stack>
                    <Inline gap={3} wrap>
                      <Text size="sm" numeric="tabular">vendeu {num(c.vendeu)} de {num(c.recebeu)} · na loja {num(c.em_loja)} · a pagar {brl(c.a_pagar)}</Text>
                      <Button size="sm" variant="outline" aria-label={`Abrir o consignado ${c.ref}`} onClick={() => router.get('/loja/consignados', { ver: c.id })}>Abrir</Button>
                    </Inline>
                  </Inline>
                </li>
              ))}
            </ul>
          )}
      </Stack>

      <Sheet open={form !== null} onOpenChange={(a) => { if (!a) setForm(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-2xl">
          <SheetHeader><SheetTitle>Receber consignado</SheetTitle><SheetDescription>As peças entram no estoque da loja. Nada vai para as contas a pagar até o acerto.</SheetDescription></SheetHeader>
          {form && (
            <Stack gap={3} align="stretch" className="px-4">
              <Stack gap={1} align="stretch"><Label htmlFor="contact_id">Fornecedor</Label><SupplierCombobox value={form.fornecedor} onChange={(fornecedor) => setForm({ ...form, fornecedor })} /></Stack>
              <Stack gap={1} align="stretch">
                <Label htmlFor="cons-loja">Loja que recebe</Label>
                <Select value={form.loja} onValueChange={(loja) => setForm({ ...form, loja })}>
                  <SelectTrigger id="cons-loja"><SelectValue placeholder="Escolha a loja" /></SelectTrigger>
                  <SelectContent>{lojas.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}</SelectItem>)}</SelectContent>
                </Select>
              </Stack>
              <Stack gap={1} align="stretch"><Label htmlFor="cons-ate">Acertar até (opcional)</Label><Input id="cons-ate" type="date" value={form.ate} onChange={(e) => setForm({ ...form, ate: e.target.value })} /></Stack>
              <Stack gap={1} align="stretch"><Label>Peças</Label><EscolherPecas pecas={form.pecas} onChange={(p) => setForm((f) => f && { ...f, pecas: p })} loja={form.loja ? Number(form.loja) : null} packs={packs} /></Stack>
              <Stack gap={1} align="stretch"><Label htmlFor="cons-obs">Observação (opcional)</Label><Input id="cons-obs" maxLength={500} value={form.observacao} onChange={(e) => setForm({ ...form, observacao: e.target.value })} /></Stack>
              {erro && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setForm(null)}>Voltar</Button>
            <Button disabled={ocupado || !form?.fornecedor || !form.loja || pecas.length === 0} onClick={() => { void receber(); }}>{ocupado ? 'Gravando…' : `Receber ${num(pecas.reduce((s, p) => s + p.quantidade, 0))} peças sem dívida`}</Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}

ConsignadoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
