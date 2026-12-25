// Item "Cupom de presente" do menu Imprimir da venda (chave `cupom_de_presente`): abre o papel sem preço em outra aba.
import { DropdownMenuItem } from '@/Components/ui/dropdown-menu';

export default function ImprimirCupomDePresente({ url }: { url?: string | null }) {
  if (!url) return null;
  return (
    <DropdownMenuItem asChild>
      <a href={url} target="_blank" rel="noopener noreferrer">Cupom de presente (sem preço)</a>
    </DropdownMenuItem>
  );
}
