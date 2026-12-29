// CheatSheetSettings.tsx — overlay atalhos teclado Settings
import { useEffect } from 'react';
import { Dialog, DialogContent, DialogTitle } from '@/Components/ui/dialog';
import { useDevolverFoco } from '@/Hooks/useDevolverFoco';
import { Btn } from './atoms-settings';

const ATALHOS = [
  { k: 'N',     d: 'Novo gateway' },
  { k: 'J / ↓', d: 'Próxima linha' },
  { k: 'K / ↑', d: 'Linha anterior' },
  { k: 'Enter', d: 'Abrir gateway focado' },
  { k: 'Esc',   d: 'Fechar o que está aberto' },
  { k: '?',     d: 'Mostrar/ocultar atalhos' },
];

export default function CheatSheetSettings({ onClose }: { onClose: () => void }) {
  const devolverFoco = useDevolverFoco();
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === '?') {
        e.preventDefault();
        onClose();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [onClose]);

  return (
    <Dialog open onOpenChange={(aberta) => { if (!aberta) onClose(); }}>
      <DialogContent showCloseButton={false} className="sm:max-w-[460px] gap-0 p-5" aria-describedby={undefined} onCloseAutoFocus={devolverFoco}>
        <DialogTitle className="sr-only">Atalhos do teclado</DialogTitle>
        <h3 className="text-[14px] font-semibold text-foreground mb-3">Atalhos · Gateways</h3>
        <div className="space-y-1.5 text-[12.5px]">
          {ATALHOS.map(({ k, d }) => (
            <div key={k} className="flex items-center justify-between py-1 border-b border-border last:border-b-0">
              <span className="text-foreground">{d}</span>
              <kbd className="text-[10.5px] font-mono px-1.5 py-0.5 border border-input rounded bg-muted/40 text-foreground">{k}</kbd>
            </div>
          ))}
        </div>
        <Btn variant="outline" className="mt-4 w-full justify-center" onClick={onClose}>Fechar (Esc)</Btn>
      </DialogContent>
    </Dialog>
  );
}
