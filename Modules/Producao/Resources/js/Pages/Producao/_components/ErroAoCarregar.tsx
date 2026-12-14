// Onda E (2026-12-14) · estado "erro" das telas da Produção quando uma prop deferida não chega (forma: estado "erro"
// de prototipo-ui/cowork/Wagner/producao-cv-page.jsx, o mesmo texto do Painel, UC-PCPNL-01). Usado com
// `../_lib/falhaDoDeferido`: no lugar do skeleton que giraria para sempre, a tela diz o que houve e oferece de novo.
import EmptyState from '@/Components/shared/EmptyState';
import { Button } from '@/Components/ui/button';

interface Props {
  titulo?: string;
  /** O que a pessoa precisa saber além do "nada foi alterado" (ex.: no celular, a fila offline). */
  detalhe?: string;
  tentarDeNovo: () => void;
}

export default function ErroAoCarregar({ titulo = 'Não foi possível carregar esta tela', detalhe, tentarDeNovo }: Props) {
  return (
    <div className="pcv-body" data-contract="producao-erro-carga">
      <EmptyState variant="error" title={titulo}
        description={`Nada foi alterado. ${detalhe ?? 'Confira a internet e tente de novo; se continuar, avise o suporte.'}`}
        action={<Button className="min-h-11" onClick={tentarDeNovo}>Tentar de novo</Button>} />
    </div>
  );
}
