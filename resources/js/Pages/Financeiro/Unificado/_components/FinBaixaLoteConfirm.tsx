// FinBaixaLoteConfirm — confirmação da baixa em lote ("Marcar pago/recebido (N)").
//
// Antes o botão do rodapé dava baixa em todos os selecionados no clique, sem perguntar.
// Agora abre esta confirmação dizendo QUANTOS títulos e COMO a baixa será registrada.
//
// O que a baixa em lote faz hoje é decidido no servidor (`UnificadoController::bulk`
// action=baixar): valor que falta de cada título, data de hoje, conta bancária padrão e
// forma de pagamento "Transferência" — o endpoint não recebe forma, conta nem valor. Por
// isso aqui NÃO há seletor de forma de pagamento: perguntar algo que não seria gravado
// seria enganar. Quem precisa de outra forma/conta/valor usa a baixa título a título
// (botão Recebi/Paguei → FinBaixaSheet). Nenhum valor é calculado ou enviado daqui.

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

import { separarParaBaixaLote, type LancamentoParaBaixaLote } from '../_lib/baixa-lote';

const plural = (n: number, um: string, varios: string) => (n === 1 ? um : varios);

export function FinBaixaLoteConfirm<T extends LancamentoParaBaixaLote>({
  open,
  onClose,
  selecionados,
  onConfirmar,
}: {
  open: boolean;
  onClose: () => void;
  selecionados: T[];
  onConfirmar: () => void;
}) {
  const { elegiveis, liquidados, semAprovacao } = separarParaBaixaLote(selecionados);
  const n = elegiveis.length;

  return (
    <AlertDialog open={open} onOpenChange={(o) => !o && onClose()}>
      <AlertDialogContent data-contract="confirmar-baixa-lote">
        <AlertDialogHeader>
          <AlertDialogTitle>
            {n === 0 ? 'Nenhum título para dar baixa' : `Dar baixa em ${n} ${plural(n, 'título', 'títulos')}?`}
          </AlertDialogTitle>
          <AlertDialogDescription>
            {n === 0
              ? (semAprovacao.length > 0
                ? 'Os pagamentos selecionados ainda não foram aprovados.'
                : 'Todos os títulos selecionados já estão pagos ou recebidos.')
              : `${plural(n, 'O título será registrado', 'Cada título será registrado')} como pago ou recebido hoje, pelo valor que falta, na conta bancária padrão da empresa e com a forma de pagamento Transferência.`}
          </AlertDialogDescription>
        </AlertDialogHeader>
        {liquidados.length > 0 && n > 0 && (
          <p className="text-[12.5px] text-muted-foreground" data-testid="fin-baixa-lote-liquidados">
            {liquidados.length} {plural(liquidados.length, 'selecionado já está pago e fica', 'selecionados já estão pagos e ficam')} de fora.
          </p>
        )}
        {semAprovacao.length > 0 && n > 0 && (
          <p className="text-[12.5px] text-muted-foreground" data-testid="fin-baixa-lote-sem-aprovacao">
            {semAprovacao.length} {plural(semAprovacao.length, 'pagamento sem aprovação fica', 'pagamentos sem aprovação ficam')} de fora.
          </p>
        )}
        {n > 0 && (
          <p className="text-[12.5px] text-muted-foreground">
            Para escolher outra forma de pagamento, outra conta ou um valor diferente, dê a baixa em cada título pelo botão Recebi/Paguei.
          </p>
        )}
        <AlertDialogFooter>
          <AlertDialogCancel>Voltar</AlertDialogCancel>
          {n > 0 && (
            <AlertDialogAction onClick={onConfirmar}>
              Dar baixa em {n} {plural(n, 'título', 'títulos')}
            </AlertDialogAction>
          )}
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
