// Aviso de erro de uma ação da Associação. Fica em arquivo próprio porque o react-refresh
// exige que arquivo de componente só exporte componente (o hook e o helper ficam em ConfirmarAcao).
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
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
