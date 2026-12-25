// Receber por Pix no caixa: mostra o QR e só deixa concluir quando o banco confirma (chave `pix_confirmado_no_caixa`, UC-VLOJ-372 a 375).
import { useEffect, useRef, useState } from 'react';
import QRCode from 'react-qr-code';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

interface Sobra { id: number; valor: number; quando: string }
const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
// A lista não tem prazo: o Pix de outro dia mostra a data.
const quandoFoi = (q: string) => `${q.slice(0, 10) === new Date().toLocaleDateString('sv-SE') ? '' : `em ${q.slice(8, 10)}/${q.slice(5, 7)} `}às ${q.slice(11, 16)}`;
const lerJson = <T,>(url: string) => fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then((r) => (r.ok ? (r.json() as Promise<T>) : null)).catch(() => null);

export default function ReceberPix({ valor, loja, cliente, podeLiberar, onConfirmado, onSemConfirmacao, onFechar }: {
  valor: number; loja: number; cliente: number | null; podeLiberar: boolean; onConfirmado: (id: number) => void; onSemConfirmacao: () => void; onFechar: () => void;
}) {
  const [pix, setPix] = useState<{ id: number; copia_cola: string } | null>(null);
  const [sobras, setSobras] = useState<Sobra[] | null>(null);
  const [erro, setErro] = useState('');
  const [copiado, setCopiado] = useState(false);
  const acabou = useRef(false);

  const cobrar = async () => {
    setErro('');
    const r = await enviarJson<{ id: number; copia_cola: string }>('/loja/pix-no-caixa', { valor, location_id: loja, contact_id: cliente });
    if (r.ok) setPix(r.dados); else setErro(Object.values(r.erros)[0] ?? '');
  };
  // Pix já recebido e sem venda (a tela fechou, a venda foi recusada): oferece antes de cobrar de novo.
  useEffect(() => {
    void lerJson<{ sobras: Sobra[] }>(`/loja/pix-no-caixa/sobras?location_id=${loja}`).then((j) => {
      const iguais = (j?.sobras ?? []).filter((s) => Math.round(s.valor * 100) === Math.round(valor * 100));
      setSobras(iguais);
      if (iguais.length === 0) void cobrar();
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  useEffect(() => {
    if (!pix) return undefined;
    const t = window.setInterval(() => {
      void lerJson<{ pago: boolean }>(`/loja/pix-no-caixa/${pix.id}`).then((j) => { if (j?.pago && !acabou.current) { acabou.current = true; onConfirmado(pix.id); } });
    }, 3000);
    return () => window.clearInterval(t);
  }, [pix, onConfirmado]);

  const desistir = async () => {
    if (pix) {
      const r = await enviarJson(`/loja/pix-no-caixa/${pix.id}/cancelar`, {});
      if (!r.ok) { setErro(Object.values(r.erros)[0] ?? ''); return; }
    }
    acabou.current = true;
    onFechar();
  };
  return (
    <Dialog open onOpenChange={(a) => { if (!a) void desistir(); }}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Receber {brl(valor)} por Pix</DialogTitle>
          <DialogDescription>A venda é gravada quando o banco confirmar. Entregue a peça só depois.</DialogDescription>
        </DialogHeader>
        <Stack gap={3} align="center">
          {!pix && (sobras ?? []).map((s) => (
            <Stack key={s.id} gap={2} align="stretch" className="w-full rounded-md border border-border p-3">
              <p className="text-sm">Um Pix de {brl(s.valor)} foi confirmado {quandoFoi(s.quando)} e ficou sem venda. É deste cliente?</p>
              <Button type="button" onClick={() => onConfirmado(s.id)}>Sim, usar este Pix</Button>
            </Stack>
          ))}
          {!pix && (sobras ?? []).length > 0 && <Button type="button" variant="outline" onClick={() => { setSobras([]); void cobrar(); }}>Não, cobrar outro</Button>}
          {pix && (
            <>
              <QRCode value={pix.copia_cola} size={200} aria-label="QR code do Pix" />
              <Button type="button" variant="outline" size="sm" onClick={() => { void navigator.clipboard?.writeText(pix.copia_cola).then(() => setCopiado(true)).catch(() => undefined); }}>{copiado ? 'Código copiado' : 'Copiar código do Pix'}</Button>
              <p role="status" className="text-sm font-medium">Esperando o banco confirmar…</p>
            </>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          {!pix && erro && <Button type="button" variant="outline" onClick={() => void cobrar()}>Tentar de novo</Button>}
        </Stack>
        <DialogFooter>
          {podeLiberar && <Button type="button" variant="ghost" onClick={onSemConfirmacao}>Já vi o dinheiro: concluir sem esperar</Button>}
          <Button type="button" variant="outline" onClick={() => void desistir()}>Cancelar este Pix</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
