// Confirmação de ação que não se desfaz por um clique, no AlertDialog do Design System.
// Substitui o `window.confirm` das telas da Associação: o diálogo nativo não segue o tema,
// não diz o que acontece depois e no celular aparece como alerta do navegador, fora da tela.
// Uso: const [pedir, dialogo] = useConfirmar();  …  pedir({ titulo, descricao, rotulo, aoConfirmar });
//      e renderizar {dialogo} em qualquer ponto da árvore.
import { useState, type ReactNode } from 'react';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';

export interface PedidoDeConfirmacao {
  titulo: string;
  descricao: ReactNode;
  /** Rótulo do botão que executa (verbo da ação, ex.: "Suspender mensalidade"). */
  rotulo: string;
  /** Ação destrutiva (apagar, suspender, cancelar) usa o botão vermelho do DS. */
  destrutiva?: boolean;
  aoConfirmar: () => void;
}

export function useConfirmar(): [(p: PedidoDeConfirmacao) => void, ReactNode] {
  const [pedido, setPedido] = useState<PedidoDeConfirmacao | null>(null);
  const dialogo = (
    <AlertDialog open={pedido !== null} onOpenChange={(aberto) => { if (!aberto) setPedido(null); }}>
      <AlertDialogContent data-contract="confirmar-acao">
        <AlertDialogHeader>
          <AlertDialogTitle>{pedido?.titulo}</AlertDialogTitle>
          <AlertDialogDescription>{pedido?.descricao}</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel className="min-h-11">Voltar</AlertDialogCancel>
          <AlertDialogAction
            className="min-h-11"
            variant={pedido?.destrutiva ? 'destructive' : 'default'}
            onClick={() => { const p = pedido; setPedido(null); p?.aoConfirmar(); }}
          >
            {pedido?.rotulo}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
  return [setPedido, dialogo];
}

/** Primeira mensagem de erro de validação devolvida pelo servidor (Inertia `onError`). */
export function primeiroErro(erros: Record<string, string | string[] | undefined>): string {
  for (const v of Object.values(erros)) {
    const m = Array.isArray(v) ? v[0] : v;
    if (m) return m;
  }
  return 'Não deu certo. Confira os dados e tente de novo.';
}

/**
 * Aviso de erro de uma ação (gerar, suspender, pagar…) no lugar onde a pessoa está.
 * O toast global só lê `flash.error`; erro de validação (`errors`) ficava mudo nestas telas.
 */
export function ErroDaAcao({ mensagem, onFechar }: { mensagem: string | null; onFechar?: () => void }) {
  if (!mensagem) return null;
  return (
    <Alert variant="destructive" data-contract="erro-acao">
      <AlertTitle>Não deu certo</AlertTitle>
      <AlertDescription>
        {mensagem}
        {onFechar && (
          <button type="button" className="ml-2 underline underline-offset-4" onClick={onFechar}>Fechar aviso</button>
        )}
      </AlertDescription>
    </Alert>
  );
}
