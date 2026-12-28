// Reservar a peça que está em outra loja (UC-VLOJ-410): acha a peça, vê onde tem, escolhe a loja, a cliente e o prazo.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import { primeiroErro, qtd } from '../../_shared/texto';

interface Peca { id: number; nome: string; sku: string }
interface LojaCom { id: number; nome: string; livre: number }
interface Props { lojas: Record<string, string>; minhasLojas: number[]; onFechar: () => void; onReservou: () => void }

const lerJson = <T,>(url: string): Promise<T> =>
  fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
    .then((r) => (r.ok ? (r.json() as Promise<T>) : Promise.reject(new Error(String(r.status)))));

export default function ReservarPeca({ lojas, minhasLojas, onFechar, onReservou }: Props) {
  const [termo, setTermo] = useState('');
  const [pecas, setPecas] = useState<Peca[] | null>(null);
  const [peca, setPeca] = useState<Peca | null>(null);
  const [onde, setOnde] = useState<LojaCom[] | null>(null);
  const [form, setForm] = useState({ loja_sai: '', loja: String(minhasLojas[0] ?? ''), quantidade: 1, prazo: '', contact_id: null as number | null, modo: 'retirada', endereco: '' });
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const falhou = () => setErro('Não deu para consultar. Tente de novo.');

  function procurar() {
    setErro('');
    void lerJson<Peca[]>(`/loja/separacao/pecas?term=${encodeURIComponent(termo.trim())}`).then(setPecas).catch(falhou);
  }
  function escolher(p: Peca) {
    setPeca(p); setOnde(null); setErro('');
    void lerJson<{ lojas: LojaCom[] }>(`/loja/separacao/lojas/${p.id}`)
      .then((j) => { setOnde(j.lojas); setForm((f) => ({ ...f, loja_sai: String(j.lojas[0]?.id ?? '') })); }).catch(falhou);
  }
  async function reservar() {
    if (!peca) return;
    setOcupado(true); setErro('');
    const r = await enviarJson('/loja/separacao/reservas', { ...form, variation_id: peca.id, loja_sai: Number(form.loja_sai), loja: Number(form.loja), endereco: form.endereco.trim() || null });
    setOcupado(false);
    if (r.ok) onReservou();
    else setErro(primeiroErro(r.erros));
  }

  return (
    <Sheet open onOpenChange={(a) => { if (!a) onFechar(); }}>
      <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>Reservar em outra loja</SheetTitle>
          <SheetDescription>A loja guarda a peça até o prazo. O estoque só baixa quando a venda for feita.</SheetDescription>
        </SheetHeader>
        <Stack gap={3} align="stretch" className="px-4">
          {!peca ? (
            <>
              <form onSubmit={(e) => { e.preventDefault(); if (termo.trim().length > 1) procurar(); }}>
                <Stack gap={1} align="stretch">
                  <Label htmlFor="reserva-peca">Peça</Label>
                  <Inline gap={2}>
                    <Input id="reserva-peca" placeholder="Nome ou código" value={termo} onChange={(e) => setTermo(e.target.value)} />
                    <Button type="submit" variant="outline" disabled={termo.trim().length < 2}>Procurar</Button>
                  </Inline>
                </Stack>
              </form>
              {pecas?.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma peça com esse nome ou código.</p>}
              <Stack gap={1} align="stretch">
                {pecas?.map((p) => <Button key={p.id} variant="ghost" className="justify-start" onClick={() => escolher(p)}>{p.nome} ({p.sku})</Button>)}
              </Stack>
            </>
          ) : (
            <>
              <Inline gap={2} justify="between"><span className="font-medium">{peca.nome}</span><Button variant="link" size="sm" onClick={() => setPeca(null)}>Trocar peça</Button></Inline>
              {onde?.length === 0 && <p role="alert" className="text-sm">Nenhuma loja tem esta peça livre.</p>}
              {onde && onde.length > 0 && (
                <>
                  <Stack gap={1} align="stretch">
                    <Label htmlFor="reserva-loja">Loja que guarda</Label>
                    <Select value={form.loja_sai} onValueChange={(v) => setForm({ ...form, loja_sai: v })}>
                      <SelectTrigger id="reserva-loja"><SelectValue /></SelectTrigger>
                      <SelectContent>{onde.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome} (tem {qtd(l.livre)})</SelectItem>)}</SelectContent>
                    </Select>
                  </Stack>
                  {minhasLojas.length > 1 && (
                    <Stack gap={1} align="stretch">
                      <Label htmlFor="reserva-minha">Loja que está atendendo</Label>
                      <Select value={form.loja} onValueChange={(v) => setForm({ ...form, loja: v })}>
                        <SelectTrigger id="reserva-minha"><SelectValue /></SelectTrigger>
                        <SelectContent>{minhasLojas.map((id) => <SelectItem key={id} value={String(id)}>{lojas[id]}</SelectItem>)}</SelectContent>
                      </Select>
                    </Stack>
                  )}
                  <Stack gap={1} align="stretch"><Label htmlFor="reserva-qtd">Quantidade</Label><NumericInputPtBR id="reserva-qtd" precision={0} value={form.quantidade} onChange={(n) => setForm({ ...form, quantidade: n })} /></Stack>
                  <Stack gap={1} align="stretch"><Label>Cliente</Label><CustomerSearchAutocomplete defaultName="" onSelect={(c) => setForm((f) => ({ ...f, contact_id: c.id }))} onClear={() => setForm((f) => ({ ...f, contact_id: null }))} /></Stack>
                  <Stack gap={1} align="stretch"><Label htmlFor="reserva-prazo">Guardar até</Label><Input id="reserva-prazo" type="date" value={form.prazo} onChange={(e) => setForm({ ...form, prazo: e.target.value })} /></Stack>
                  <Stack gap={1} align="stretch">
                    <Label htmlFor="reserva-modo">Como recebe</Label>
                    <Select value={form.modo} onValueChange={(v) => setForm({ ...form, modo: v })}>
                      <SelectTrigger id="reserva-modo"><SelectValue /></SelectTrigger>
                      <SelectContent><SelectItem value="retirada">Retira na loja que guarda</SelectItem><SelectItem value="entrega">A loja entrega</SelectItem></SelectContent>
                    </Select>
                  </Stack>
                  {form.modo === 'entrega' && <Stack gap={1} align="stretch"><Label htmlFor="reserva-end">Endereço da entrega</Label><Input id="reserva-end" maxLength={300} value={form.endereco} onChange={(e) => setForm({ ...form, endereco: e.target.value })} /></Stack>}
                </>
              )}
            </>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter>
          <Button variant="outline" onClick={onFechar}>Voltar</Button>
          <Button disabled={ocupado || !peca || !form.loja_sai || !form.contact_id || !form.prazo || form.quantidade <= 0} onClick={() => void reservar()}>{ocupado ? 'Gravando…' : 'Reservar'}</Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
