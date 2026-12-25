/** Crediário na venda salva (chave `crediario`): carnê e promissória no menu Imprimir, e quem retirou. */
import { DropdownMenuItem } from '@/Components/ui/dropdown-menu';

export interface VendaNoCrediario {
  carne: string | null;
  promissoria: string | null;
  retirado_por: string | null;
}

export function ImprimirCrediario({ crediario }: { crediario?: VendaNoCrediario | null }) {
  if (!crediario?.carne || !crediario.promissoria) return null;
  return (
    <>
      <DropdownMenuItem asChild>
        <a href={crediario.carne} target="_blank" rel="noreferrer">
          Carnê das parcelas
        </a>
      </DropdownMenuItem>
      <DropdownMenuItem asChild>
        <a href={crediario.promissoria} target="_blank" rel="noreferrer">
          Nota promissória
        </a>
      </DropdownMenuItem>
    </>
  );
}

export function QuemRetirou({ crediario }: { crediario?: VendaNoCrediario | null }) {
  if (!crediario?.retirado_por) return null;
  return (
    <p className="text-sm text-muted-foreground" data-testid="venda-retirada-por">
      Retirada por {crediario.retirado_por}
    </p>
  );
}
