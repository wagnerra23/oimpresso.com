// Confirmação com o AlertDialog do DS — substitui o `window.confirm()` nativo nas telas da
// Oficina (excluir item, descartar formulário). O nativo não segue o tema, não diz o que vai
// acontecer e, num drawer, aparece fora de contexto.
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

interface Props {
  aberto: boolean;
  titulo: string;
  descricao: string;
  /** Rótulo do botão que executa a ação (o verbo, nunca "OK"). */
  confirmar: string;
  /** Rótulo do botão que desiste. */
  cancelar?: string;
  destrutivo?: boolean;
  /** Descrição ou rótulo longos: no tamanho pequeno o texto do botão vaza. */
  largo?: boolean;
  onConfirmar: () => void;
  onFechar: () => void;
}

export function ConfirmarAcaoDialog({
  aberto,
  titulo,
  descricao,
  confirmar,
  cancelar = 'Voltar',
  destrutivo = false,
  largo = false,
  onConfirmar,
  onFechar,
}: Props) {
  return (
    <AlertDialog open={aberto} onOpenChange={(o) => !o && onFechar()}>
      <AlertDialogContent size={largo ? 'default' : 'sm'}>
        <AlertDialogHeader>
          <AlertDialogTitle>{titulo}</AlertDialogTitle>
          <AlertDialogDescription>{descricao}</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>{cancelar}</AlertDialogCancel>
          <AlertDialogAction
            variant={destrutivo ? 'destructive' : 'default'}
            onClick={onConfirmar}
          >
            {confirmar}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
