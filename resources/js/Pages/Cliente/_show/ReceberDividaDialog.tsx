/**
 * ReceberDividaDialog — "Receber pagamento" na ficha da cliente (POST /payments/pay-contact-due).
 *
 * O valor cobre as parcelas da que vence antes para a que vence depois; com `juros_no_crediario` ligada, cada vencida leva
 * a multa e os juros da loja. Quem reparte é o servidor (RecebimentoDaDivida); o que passar da dívida vira saldo da cliente.
 */
import { useEffect, useState, type FormEvent } from 'react';
import { Loader2 } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import MultaEJuros from '@/Components/shared/MultaEJuros';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { buscarDevido, type Devido } from '@/Lib/multaEJuros';

type Divida = Devido & { formas: Record<string, string> };

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const agora = () => {
  const d = new Date();
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
};

interface Props {
  contactId: number;
  contactName: string;
  onClose: () => void;
  onSuccess: () => void;
}

export default function ReceberDividaDialog({ contactId, contactName, onClose, onSuccess }: Props) {
  const [divida, setDivida] = useState<Divida | null>(null);
  const [valor, setValor] = useState(0);
  const [forma, setForma] = useState('cash');
  const [dispensar, setDispensar] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  // Uma chave por tentativa. Se a rede caiu, não se sabe se gravou: o reenvio leva a mesma, e o servidor recebe uma vez só.
  const [envio, setEnvio] = useState(() => ({ chave: novaChaveDeEnvio(), em: agora() }));

  useEffect(() => {
    let vivo = true;
    buscarDevido<Divida>(`/payments/pay-contact-due/${contactId}?type=sell`)
      .then((d) => {
        if (!vivo) return;
        setDivida(d);
        setValor(d?.total ?? 0);
        if (d === null) setErro('Não foi possível ler a dívida. Confira a sua permissão de receber pagamentos.');
      })
      .catch(() => vivo && setErro('Sem conexão. Feche e tente de novo.'));
    return () => {
      vivo = false;
    };
  }, [contactId]);

  const receber = async (e: FormEvent) => {
    e.preventDefault();
    if (enviando || valor <= 0) return;
    setErro(null);
    setEnviando(true);
    try {
      const r = await fetch('/payments/pay-contact-due', {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), 'X-Chave-De-Envio': envio.chave },
        credentials: 'same-origin',
        body: JSON.stringify({ contact_id: contactId, due_payment_type: 'sell', amount: valor.toFixed(2), method: forma, paid_on: envio.em, ...(dispensar ? { dispensar_acrescimo: 1 } : {}) }),
      });
      const j = (await r.json().catch(() => null)) as { success?: boolean; msg?: string; message?: string } | null;
      if (r.status < 500) setEnvio({ chave: novaChaveDeEnvio(), em: agora() });
      if (r.ok && j?.success) onSuccess();
      else setErro(j?.msg ?? j?.message ?? 'Não foi possível receber. Tente de novo.');
    } catch {
      setErro('Sem conexão. Pode tentar de novo: se já tiver entrado, não conta duas vezes.');
    } finally {
      setEnviando(false);
    }
  };

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Receber pagamento</DialogTitle>
          <DialogDescription>
            {contactName}
            {divida && ` · ${divida.parcelas.length === 0 ? 'nenhuma dívida em aberto' : `${BRL.format(divida.principal)} em aberto`}`}
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={receber}>
          <Stack gap={3}>
            <MultaEJuros devido={divida} dispensar={dispensar} onDispensar={(v) => {
              setDispensar(v);
              setValor((v ? divida?.principal : divida?.total) ?? 0);
            }} />
            <Stack gap={1}>
              <Label htmlFor="rd-valor">Valor (R$)</Label>
              <NumericInputPtBR id="rd-valor" value={valor} onChange={setValor} disabled={!divida} />
            </Stack>
            {divida && valor > (dispensar ? divida.principal : divida.total) && (
              <span className="text-xs text-muted-foreground">O que passar da dívida fica de saldo para a cliente.</span>
            )}
            <Stack gap={1}>
              <Label htmlFor="rd-forma">Forma</Label>
              <Select value={forma} onValueChange={setForma} disabled={!divida}>
                <SelectTrigger id="rd-forma" aria-label="Forma de pagamento" className="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  {Object.entries(divida?.formas ?? {}).map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}
                </SelectContent>
              </Select>
            </Stack>
            {erro && <span role="alert" className="text-xs text-destructive-fg">{erro}</span>}
            <Inline gap={2} justify="end">
              <Button type="button" variant="ghost" onClick={onClose} disabled={enviando}>Cancelar</Button>
              <Button type="submit" disabled={enviando || !divida || valor <= 0}>
                {enviando && <Loader2 className="mr-1 h-4 w-4 animate-spin" aria-hidden />}
                Receber
              </Button>
            </Inline>
          </Stack>
        </form>
      </DialogContent>
    </Dialog>
  );
}
