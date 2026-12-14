// Pendências dos formulários de estoque (ajuste e transferência): o que impede salvar, escrito.
//
// Dois buracos que as duas telas tinham:
//  1. o botão "Salvar" ficava desativado sem dizer por quê (recuperado acima do total, origem
//     igual ao destino, linha com erro);
//  2. o erro que volta do servidor (`form.errors` do Inertia) não aparecia em lugar nenhum — a
//     página recarregava e a pessoa não sabia o que corrigir.
//
// Só LÊ o estado que a tela já calculou; não valida nada novo e não toca em valor nem estoque.
// UC-AJCRT-06 (StockAdjustment/Create.casos.md) · UC-TRCRT-09 (StockTransfer/Create.casos.md).
import { AlertCircle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Inline } from '@/Components/layout';

interface Props {
  /** Motivos locais pelos quais o botão de salvar está desativado (já em PT-BR). */
  motivos: string[];
  /** `form.errors` do `useForm` — mensagens do servidor (Laravel devolve em PT-BR). */
  errosDoServidor: Record<string, string | undefined>;
  /** id usado no `aria-describedby` do botão de salvar. */
  id: string;
}

export default function PendenciasDoFormulario({ motivos, errosDoServidor, id }: Props) {
  const doServidor = Object.values(errosDoServidor).filter((m): m is string => Boolean(m));
  if (motivos.length === 0 && doServidor.length === 0) return null;

  return (
    <div id={id} className="mt-3 space-y-2">
      {doServidor.length > 0 && (
        <Alert variant="destructive" role="alert">
          <AlertCircle />
          <AlertTitle>Não foi possível salvar</AlertTitle>
          <AlertDescription>
            <ul className="list-disc pl-4">
              {doServidor.map((m, i) => <li key={i}>{m}</li>)}
            </ul>
          </AlertDescription>
        </Alert>
      )}
      {motivos.length > 0 && (
        <Inline gap={1} align="start" role="status" className="text-[12px] text-destructive-fg">
          <AlertCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
          <span>Para salvar: {motivos.join(' · ')}</span>
        </Inline>
      )}
    </div>
  );
}
