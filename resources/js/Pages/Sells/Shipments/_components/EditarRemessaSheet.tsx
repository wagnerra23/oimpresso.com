// EditarRemessaSheet — drawer PT-02 (760px) que substitui o modal Blade sell.partials.edit_shipping.
// Usado em Remessas e na Lista do POS ("Editar envio").
// Lê   GET /sells/edit-shipping/{id} (JSON — mesmo endpoint, Accept application/json)
// Grava PUT /sells/update-shipping/{id} (endpoint existente; nenhuma rota nova). Só vai o que a pessoa
// mudou: o que ela não tocou não pode ser regravado por cima do que outra pessoa salvou nesse meio tempo.
import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Grid, Inline, Stack } from '@/Components/layout';
import AnexosDaRemessa, { type AnexoDaRemessa } from './AnexosDaRemessa';
import HistoricoDaRemessa, { type MudancaDaRemessa } from './HistoricoDaRemessa';

interface Props {
  remessa: { id: number; fatura: string; cliente: string } | null;
  urls: { edit: string; update: string; anexar: string; excluirAnexo: string };
  customLabels: Record<string, string>;
  camposObrigatorios: string[];
  onClose: () => void;
  onSalvo: () => void;
}

type Form = Record<string, string>;
interface Resposta extends Record<string, unknown> {
  shipping_statuses?: Record<string, string>;
  users?: Record<string, string>;
  documentos?: AnexoDaRemessa[];
  pode_excluir_documento?: boolean;
  historico?: MudancaDaRemessa[];
}

const NENHUM = '__nenhum__';
const CAMPOS_TEXTO = ['delivered_to', 'shipping_details', 'shipping_address', 'shipping_note'];

function csrf(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function Campo({ rotulo, children }: { rotulo: string; children: ReactNode }) {
  return <Stack asChild gap={1} className="text-xs font-medium text-muted-foreground"><label>{rotulo}{children}</label></Stack>;
}

/** O entregador que saiu da empresa continua na remessa: aparece como está, em vez de parecer vazio. */
function comOAtual(opcoes: Record<string, string>, atual: string | undefined): Array<[string, string]> {
  const lista = Object.entries(opcoes).filter(([k]) => k !== '');
  return atual && !(atual in opcoes) ? [[atual, 'Entregador atual, fora da lista'], ...lista] : lista;
}

export default function EditarRemessaSheet({ remessa, urls, customLabels, camposObrigatorios, onClose, onSalvo }: Props) {
  const [form, setForm] = useState<Form>({});
  const [lido, setLido] = useState<Resposta>({});
  const [carregando, setCarregando] = useState(false);
  const [salvando, setSalvando] = useState(false);
  const inicial = useRef<Form>({});
  const fechar = useRef(onClose);
  useEffect(() => { fechar.current = onClose; }, [onClose]);

  const id = remessa?.id ?? null;
  const campos = useMemo(() => ['shipping_status', 'delivery_person', ...CAMPOS_TEXTO, ...Object.keys(customLabels)], [customLabels]);

  const ler = useMemo(() => async (): Promise<Resposta> => {
    const r = await fetch(`${urls.edit}${id}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!r.ok) throw new Error(String(r.status));
    return (await r.json()) as Resposta;
  }, [urls.edit, id]);

  useEffect(() => {
    if (id === null) return;
    let vale = true;
    setCarregando(true);
    setForm({});
    ler()
      .then((d) => {
        if (!vale) return;
        inicial.current = Object.fromEntries(campos.map((k) => [k, d[k] == null ? '' : String(d[k])]));
        setForm(inicial.current);
        setLido(d);
      })
      .catch(() => { if (vale) { toast.error('Não foi possível abrir a remessa.'); fechar.current(); } })
      .finally(() => { if (vale) setCarregando(false); });
    return () => { vale = false; };
  }, [id, ler, campos]);

  const status = lido.shipping_statuses ?? {};
  const set = (k: string, v: string) => setForm((x) => ({ ...x, [k]: v }));
  const mudou = Object.entries(form).filter(([k, v]) => v !== inicial.current[k]);

  /** Anexo entra e sai na hora, sem passar pelo Salvar: relê só os anexos e não toca no que está sendo digitado. */
  const relerAnexos = async (): Promise<number> => {
    const d = await ler();
    setLido((x) => ({ ...x, documentos: d.documentos }));
    return d.documentos?.length ?? 0;
  };

  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    if (!remessa || salvando) return;
    if (mudou.length === 0) { onClose(); return; }
    setSalvando(true);
    const corpo: Record<string, string | null> = Object.fromEntries(mudou.map(([k, v]) => [k, v === '' ? null : v]));
    try {
      const res = await fetch(urls.update + remessa.id, {
        method: 'PUT',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrf(),
        },
        body: JSON.stringify(corpo),
      });
      const json = await res.json().catch(() => null);
      if (!res.ok || !json?.success) {
        toast.error(json?.msg ?? `Falha ao salvar a remessa (HTTP ${res.status}).`);
        return;
      }
      const rotulo = status[form.shipping_status ?? ''] ?? 'sem status';
      toast.success('shipping_status' in corpo ? `Remessa de ${remessa.fatura} atualizada para “${rotulo}”.` : `Remessa de ${remessa.fatura} atualizada.`);
      onSalvo();
    } catch {
      toast.error('Erro de rede ao salvar a remessa.');
    } finally {
      setSalvando(false);
    }
  };

  return (
    <Sheet open={remessa !== null} onOpenChange={(o) => !o && !salvando && onClose()}>
      <SheetContent side="right" className="w-full gap-0 p-0 sm:max-w-[760px]">
        <header className="border-b border-border px-5 py-4">
          <SheetTitle>Editar remessa · {remessa?.fatura}</SheetTitle>
          <SheetDescription>{remessa?.cliente}</SheetDescription>
        </header>
        {carregando || !remessa ? (
          <p className="p-6 text-sm text-muted-foreground">Carregando remessa…</p>
        ) : (
          <Stack asChild gap={0} className="flex-1 overflow-hidden">
          <form onSubmit={salvar}>
            <Grid cols={1} gap={4} className="flex-1 content-start overflow-y-auto p-5 sm:grid-cols-2">
              <Campo rotulo="Status de envio">
                <Select value={form.shipping_status || NENHUM} onValueChange={(v) => set('shipping_status', v === NENHUM ? '' : v)}>
                  <SelectTrigger className="w-full"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NENHUM}>Selecione</SelectItem>
                    {Object.entries(status).map(([k, l]) => <SafeSelectItem key={k} value={k}>{l}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
              </Campo>
              <Campo rotulo="Entregador">
                <Select value={form.delivery_person || NENHUM} onValueChange={(v) => set('delivery_person', v === NENHUM ? '' : v)}>
                  <SelectTrigger className="w-full"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NENHUM}>Sem entregador</SelectItem>
                    {comOAtual(lido.users ?? {}, inicial.current.delivery_person).map(([k, l]) => <SafeSelectItem key={k} value={k}>{l}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
              </Campo>
              <Campo rotulo="Entregue a">
                <Input value={form.delivered_to ?? ''} onChange={(e) => set('delivered_to', e.target.value)} />
              </Campo>
              {Object.entries(customLabels).map(([k, l]) => (
                <Campo key={k} rotulo={camposObrigatorios.includes(k) ? `${l} *` : l}>
                  <Input required={camposObrigatorios.includes(k)} value={form[k] ?? ''} onChange={(e) => set(k, e.target.value)} />
                </Campo>
              ))}
              <Campo rotulo="Detalhes de envio *">
                <Textarea required rows={4} value={form.shipping_details ?? ''} onChange={(e) => set('shipping_details', e.target.value)} />
              </Campo>
              <Campo rotulo="Endereço de entrega">
                <Textarea rows={4} value={form.shipping_address ?? ''} onChange={(e) => set('shipping_address', e.target.value)} />
              </Campo>
              <div className="sm:col-span-2">
                <Campo rotulo="Observação da alteração">
                  <Textarea rows={3} value={form.shipping_note ?? ''} onChange={(e) => set('shipping_note', e.target.value)} />
                </Campo>
              </div>
              <AnexosDaRemessa venda={remessa.id} anexos={lido.documentos ?? []} podeExcluir={lido.pode_excluir_documento === true}
                urls={urls} csrf={csrf} reler={relerAnexos} />
              <HistoricoDaRemessa mudancas={lido.historico ?? []} />
            </Grid>
            <Inline asChild justify="end" gap={2} className="border-t border-border px-5 py-3">
            <footer>
              <Button type="button" variant="outline" onClick={onClose} disabled={salvando}>Cancelar</Button>
              <Button type="submit" disabled={salvando || mudou.length === 0}>{salvando ? 'Salvando…' : 'Salvar remessa'}</Button>
            </footer>
            </Inline>
          </form>
          </Stack>
        )}
      </SheetContent>
    </Sheet>
  );
}
