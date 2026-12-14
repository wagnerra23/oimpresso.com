// Onda F (2026-12-14) · estado "erro" das telas do Ponto quando uma prop deferida não chega. Usado com
// `./falhaDoDeferido`: no lugar do skeleton eterno, a tela diz o que houve, garante que nada foi
// alterado (o Ponto é append-only — recarregar não grava marcação) e oferece de novo.
import EmptyState from '@/Components/shared/EmptyState';
import { Button } from '@/Components/ui/button';

interface Props {
  titulo?: string;
  detalhe?: string;
  tentarDeNovo: () => void;
}

export default function ErroAoCarregar({ titulo = 'Não foi possível carregar esta parte da tela', detalhe, tentarDeNovo }: Props) {
  return (
    <div role="alert" data-contract="ponto-erro-carga">
      <EmptyState
        variant="error"
        icon="alert-triangle"
        title={titulo}
        description={`Nada foi alterado. ${detalhe ?? 'Confira a internet e tente de novo; se continuar, avise o suporte.'}`}
        action={<Button size="sm" onClick={tentarDeNovo}>Tentar de novo</Button>}
      />
    </div>
  );
}
