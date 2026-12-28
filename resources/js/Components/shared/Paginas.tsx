// Anterior e Próxima de uma lista paginada no servidor. Mantém os filtros da URL e não aparece com uma página só.
import { router } from '@inertiajs/react';
import { Inline, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';

export interface PaginaAtual { pagina: number; paginas: number; total: number }

export default function Paginas({ de, rotulo }: { de?: PaginaAtual; rotulo: string }) {
  if (!de || de.paginas <= 1) return null;
  const ir = (pagina: number) => router.get(window.location.pathname, { ...Object.fromEntries(new URLSearchParams(window.location.search)), pagina }, { preserveState: true });
  return (
    <Inline justify="between" align="center" gap={2} wrap className="mt-2" role="navigation" aria-label={`Páginas de ${rotulo}`}>
      <Text size="sm" tone="muted">{de.total.toLocaleString('pt-BR')} {rotulo} · página {de.pagina} de {de.paginas}</Text>
      <Inline gap={2}>
        <Button size="sm" variant="outline" disabled={de.pagina <= 1} onClick={() => ir(de.pagina - 1)}>Anterior</Button>
        <Button size="sm" variant="outline" disabled={de.pagina >= de.paginas} onClick={() => ir(de.pagina + 1)}>Próxima</Button>
      </Inline>
    </Inline>
  );
}
