// Confirmação de ação do Atendimento — `AlertDialog` do DS no lugar do `window.confirm`.
//
// Por que existe: as telas do Atendimento (Canais, Macros, Variantes, Caixa Unificada) pediam
// confirmação com o `confirm()` do navegador — caixa cinza fora do Design System, sem título,
// texto quebrado por `\n`, botão "OK" que não diz o que faz, e que trava a aba. O scorecard de
// cada tela cobrava isso como gap de Error-recovery / Internal-consistency.
//
// Uso — troca 1:1 do `if (!confirm(msg)) return;`, sem mudar a ordem do fluxo:
//
//   const [confirmar, dialogoConfirmacao] = useConfirmarAcao();
//   async function remover() {
//     if (!(await confirmar({ titulo: 'Remover macro?', descricao: '…', acao: 'Remover', perigo: true }))) return;
//     router.delete(...)
//   }
//   return <>{…}{dialogoConfirmacao}</>;
//
// O botão de confirmar diz o verbo da ação ("Remover", "Bloquear"), o foco abre no "Cancelar"
// (padrão do Radix AlertDialog para ação que não se desfaz) e Esc cancela.

import { useCallback, useRef, useState, type ReactNode } from 'react';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';

export interface OpcoesConfirmacao {
  titulo: string;
  descricao?: ReactNode;
  /** Itens curtos que explicam o efeito (viram lista). */
  itens?: string[];
  /** Verbo do botão de confirmar. Padrão: "Confirmar". */
  acao?: string;
  /** Ação destrutiva → botão vermelho. */
  perigo?: boolean;
}

export function useConfirmarAcao(): [(o: OpcoesConfirmacao) => Promise<boolean>, ReactNode] {
  const [aberto, setAberto] = useState<OpcoesConfirmacao | null>(null);
  const resolver = useRef<((v: boolean) => void) | null>(null);

  const responder = useCallback((v: boolean) => {
    resolver.current?.(v);
    resolver.current = null;
    setAberto(null);
  }, []);

  const confirmar = useCallback((o: OpcoesConfirmacao) => {
    // Pedido novo com um aberto: o anterior conta como cancelado (nunca fica pendurado).
    resolver.current?.(false);
    setAberto(o);
    return new Promise<boolean>((resolve) => {
      resolver.current = resolve;
    });
  }, []);

  const dialogo = (
    <AlertDialog open={aberto !== null} onOpenChange={(o) => { if (!o) responder(false); }}>
      <AlertDialogContent data-contract="atendimento-confirmar-acao">
        <AlertDialogHeader>
          <AlertDialogTitle>{aberto?.titulo}</AlertDialogTitle>
          {aberto?.descricao ? (
            <AlertDialogDescription>{aberto.descricao}</AlertDialogDescription>
          ) : null}
        </AlertDialogHeader>
        {aberto?.itens && aberto.itens.length > 0 ? (
          <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
            {aberto.itens.map((t) => <li key={t}>{t}</li>)}
          </ul>
        ) : null}
        <AlertDialogFooter>
          <AlertDialogCancel onClick={() => responder(false)}>Cancelar</AlertDialogCancel>
          <AlertDialogAction
            variant={aberto?.perigo ? 'destructive' : 'default'}
            onClick={() => responder(true)}
          >
            {aberto?.acao ?? 'Confirmar'}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );

  return [confirmar, dialogo];
}
