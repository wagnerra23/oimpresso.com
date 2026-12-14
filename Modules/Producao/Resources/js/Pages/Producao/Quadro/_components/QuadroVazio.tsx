// Onda E (2026-12-14) · quadro sem OS com etapa aberta (UC-PCQUA-02): diz de onde a OS vem (a venda, pelo Criar OS) e
// leva ao próximo passo. A OS não nasce aqui; ela nasce na Venda V3 (CriarOsButton → 1 OS por produto).
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';

export default function QuadroVazio() {
  return (
    <div data-contract="producao-quadro-vazio">
      <EmptyState title="Nenhuma OS em produção agora"
        description="A OS nasce da venda: em Vendas, abra a venda aprovada e use Criar OS → 1 OS por produto. As etapas vêm do roteiro do produto (ou do roteiro padrão) e a OS aparece aqui na coluna do setor."
        action={<Inline gap={2} wrap justify="center"><Button asChild className="min-h-11"><a href="/sells">Ir para Vendas</a></Button>
          <Button asChild variant="outline" className="min-h-11"><a href="/producao/roteiros">Ver roteiros</a></Button></Inline>} />
    </div>
  );
}
