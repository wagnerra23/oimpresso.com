// ConfirmToggleModal.tsx — Trust L3 fail-fast confirm modal
import { Dialog, DialogContent, DialogTitle } from '@/Components/ui/dialog';
import { useDevolverFoco } from '@/Hooks/useDevolverFoco';
import { Check, AlertCircle } from 'lucide-react';
import { Btn } from './atoms-settings';
import { DRIVERS, cn, type GatewayKey } from '../_lib/gateway-shared';
import type { SettingsGateway } from '../_lib/gateway-shared';

interface Props {
  gateway: SettingsGateway;
  newValue: boolean;
  affectedCount?: number;
  onConfirm: () => void;
  onClose: () => void;
}

export default function ConfirmToggleModal({ gateway, newValue, affectedCount = 0, onConfirm, onClose }: Props) {
  const devolverFoco = useDevolverFoco();
  const isDisabling = !newValue;
  const d = DRIVERS[gateway.driver as GatewayKey];

  return (
    <Dialog open onOpenChange={(aberta) => { if (!aberta) onClose(); }}>
      <DialogContent showCloseButton={false} className="sm:max-w-[460px] gap-0 p-0" aria-describedby={undefined} onCloseAutoFocus={devolverFoco}>
        <DialogTitle className="sr-only">{isDisabling ? 'Confirmar desativação' : 'Confirmar ativação'}</DialogTitle>
        <div className="p-5">
          <div className="flex items-start gap-3">
            <span className={cn(
              'w-9 h-9 rounded-md grid place-items-center shrink-0',
              isDisabling ? 'bg-destructive/10 text-destructive' : 'bg-success/10 text-success',
            )}>
              {isDisabling ? <AlertCircle className="h-4 w-4" /> : <Check className="h-4 w-4" />}
            </span>
            <div className="flex-1">
              <h3 className="text-[14px] font-semibold text-foreground">
                {isDisabling ? 'Desativar gateway?' : 'Ativar gateway?'}
              </h3>
              <p className="text-[12px] text-muted-foreground mt-1">
                <strong>{gateway.nome}</strong>{d ? ` · ${d.nome}` : ''}
              </p>
            </div>
          </div>

          {isDisabling && affectedCount > 0 && (
            <div className="mt-3 bg-destructive-soft border border-destructive/20 rounded p-3 text-[11.5px] text-destructive-fg">
              <strong>{affectedCount} cobrança(s) em aberto</strong> dependem deste gateway.
              Desativar impede novas emissões. As que já existem ainda recebem baixa quando o banco confirma.
            </div>
          )}

          {!isDisabling && (
            <div className="mt-3 bg-success-soft border border-success/20 rounded p-3 text-[11.5px] text-success-fg">
              O gateway fica disponível na hora para emitir cobranças.
            </div>
          )}

          <div className="mt-4 text-[10.5px] text-muted-foreground">
            Fica registrado no histórico do gateway quem mudou e quando.
          </div>
        </div>
        <div className="px-5 py-3 border-t border-border bg-muted/40 flex gap-2 justify-end">
          <Btn variant="outline" onClick={onClose}>Cancelar</Btn>
          <Btn variant={isDisabling ? 'destructive' : 'primary'} onClick={() => { onConfirm(); onClose(); }}>
            <Check className="h-3 w-3" />{isDisabling ? 'Desativar' : 'Ativar'}
          </Btn>
        </div>
      </DialogContent>
    </Dialog>
  );
}
