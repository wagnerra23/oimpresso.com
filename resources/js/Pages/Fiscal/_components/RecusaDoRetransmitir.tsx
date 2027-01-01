// Retransmitir que o sistema recusou antes de enviar (UC-FNFE-153): a mesma frase e o mesmo botão da gaveta da venda. Vem do
// servidor (`RecusaDaNota::de`), na resposta da visita. Serve à gaveta da nota (AcoesNota) e ao ↻ da linha do Painel.
import { useEffect } from 'react';
import AcaoDaRecusa from '@/Components/NfeBrasil/AcaoDaRecusa';
import { Button, buttonVariants } from '@/Components/ui/button';
import { btnProps } from '../_lib/botao-fiscal';
import type { Recusa } from '../_lib/recusa-da-nota';

export default function RecusaDoRetransmitir({ titulo, recusa, onFechar }: { titulo: string; recusa: Recusa; onFechar: () => void }) {
  useEffect(() => {
    const h = (e: KeyboardEvent) => { if (e.key === 'Escape') onFechar(); };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [onFechar]);

  return (
    <div className="fx-drawer-bg" role="presentation" onClick={(e) => { if (e.target === e.currentTarget) onFechar(); }}>
      <div
        role="dialog"
        aria-modal="true"
        aria-label="Retransmissão não concluída"
        data-contract="fiscal-retransmitir-recusado"
        className="shadow-lg"
        style={{ background: 'var(--surface)', color: 'var(--text)', border: '1px solid var(--border)', borderRadius: 10, padding: 22, width: 460, maxWidth: '90vw', margin: '15vh auto' }}
      >
        <h3 style={{ margin: '0 0 10px', fontSize: 16, fontWeight: 700 }}>{titulo}</h3>
        <p role="alert" style={{ margin: '0 0 16px', fontSize: 14, lineHeight: 1.5 }}>{recusa.message}</p>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, justifyContent: 'flex-end', alignItems: 'center' }}>
          <Button {...btnProps('ghost')} type="button" onClick={onFechar} style={{ minHeight: 44 }}>Voltar</Button>
          <AcaoDaRecusa acao={recusa.acao} className={buttonVariants({ variant: 'cowork-primary', className: 'min-h-11' })} />
        </div>
      </div>
    </div>
  );
}
