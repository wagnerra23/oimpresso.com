// Onda E (2026-12-14) · a empresa sem roteiro (UC-PCROT-14). Sem posto ativo, o primeiro passo é cadastrar os postos
// (cada etapa acontece num posto); com posto, o vazio abre o editor de roteiro novo.
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import EmptyState from '@/Components/shared/EmptyState';

export default function RoteiroVazio({ temPostos, onNovo }: { temPostos: boolean; onNovo: () => void }) {
  return (
    <Card data-contract="producao-roteiro-vazio"><CardContent className="p-2">
      {temPostos ? (
        <EmptyState title="Nenhum roteiro ainda"
          description="Comece pela família que você mais produz. A OS criada na venda usa o roteiro do produto, ou o roteiro padrão."
          action={<Button className="min-h-11" onClick={onNovo}><Plus className="size-3.5" aria-hidden="true" /> Novo roteiro</Button>} />
      ) : (
        <EmptyState title="Cadastre os postos primeiro"
          description="Cada etapa do roteiro acontece num posto (máquina ou bancada). Cadastre os postos da fábrica e volte aqui para montar o primeiro roteiro."
          action={<Button asChild className="min-h-11"><a href="/producao/postos">Ir para Postos e cadastros</a></Button>} />
      )}
    </CardContent></Card>
  );
}
