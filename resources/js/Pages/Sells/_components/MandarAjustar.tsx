// Botão da venda que manda a peça para a costureira (chave `ajuste_de_peca`; sem ela o servidor manda null).
import { Link } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';

export default function MandarAjustar({ url }: { url?: string | null }) {
  if (!url) return null;
  return <Button size="sm" variant="outline" asChild><Link href={url}>Mandar ajustar</Link></Button>;
}
