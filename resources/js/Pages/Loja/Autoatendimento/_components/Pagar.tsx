// Fechou: conferência (se sorteado), Pix aqui mesmo ou o código para o caixa. Quem diz que pagou é o banco ou o caixa.
import { useEffect, useState } from 'react';
import QRCode from 'react-qr-code';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { brl } from '../../_shared/texto';
import { pedir, type Estado } from './terminal';

export default function Pagar({ estado, pix, prefixo, onProximo }: { estado: Estado; pix: boolean; prefixo: string; onProximo: () => void }) {
  const [qr, setQr] = useState<string | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  useEffect(() => { setQr(null); setErro(''); }, [estado.codigo]);

  async function pagarNoPix() {
    setOcupado(true);
    const r = await pedir<{ copia_cola: string }>('pix', {});
    setOcupado(false);
    if (r.ok) { setQr(r.dados.copia_cola); setErro(''); } else setErro(r.mensagem);
  }
  if (estado.conferir) {
    return (
      <Stack gap={4} align="center" className="text-center">
        <h2 className="text-3xl font-semibold">Só um instante</h2>
        <p className="text-xl" role="status">Uma atendente vai conferir suas peças antes do pagamento. É por sorteio.</p>
        <p className="text-xl">Pedido <strong>{estado.codigo}</strong></p>
      </Stack>
    );
  }
  return (
    <Stack gap={6} align="center" className="text-center">
      <h2 className="text-3xl font-semibold tabular-nums">Total {brl(estado.total)}</h2>
      {qr ? (
        <Stack gap={3} align="center">
          <div className="rounded-lg bg-white p-4"><QRCode value={qr} size={260} aria-label="QR code do Pix" /></div>
          <p className="text-xl font-medium" role="status">Abra o app do seu banco e leia o código. Esperando o banco confirmar…</p>
        </Stack>
      ) : (
        <Stack gap={3} align="center">
          <div className="rounded-lg bg-white p-4"><QRCode value={`${prefixo}${estado.codigo ?? ''}`} size={180} aria-label="Código do pedido para o caixa" /></div>
          <p className="text-xl">{pix ? 'Pague aqui no Pix, ou mostre o código no caixa:' : 'Mostre este código no caixa para pagar:'} <strong className="tracking-widest">{estado.codigo}</strong></p>
        </Stack>
      )}
      {erro && <p role="alert" className="text-lg text-destructive">{erro}</p>}
      <Inline gap={2} wrap justify="center">
        {pix && !qr && <Button className="h-14 px-8 text-lg" disabled={ocupado} onClick={() => void pagarNoPix()}>Pagar no Pix agora</Button>}
        {qr && <Button variant="outline" className="h-14 text-lg" onClick={() => setQr(null)}>Prefiro pagar no caixa</Button>}
        {!qr && <Button variant={pix ? 'outline' : 'default'} className="h-14 text-lg" onClick={onProximo}>Já anotei, vou ao caixa</Button>}
      </Inline>
    </Stack>
  );
}
