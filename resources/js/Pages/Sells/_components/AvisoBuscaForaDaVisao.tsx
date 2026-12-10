// Aviso da lista de vendas: a busca achou venda que a visão salva está escondendo.
//
// Achado do teste de usabilidade por tarefa (Playwright, 1280px, 2026-12-06, tarefa "reimprimir
// uma venda antiga"): a lista abre na visão "Hoje" para quem nunca escolheu outra
// (`visaoSalva.ts`), e a visão filtra no navegador DEPOIS da busca no servidor. Buscando o
// número de uma venda de semana passada, o servidor devolvia a venda e a tela mostrava a lista
// vazia — o teste travou em "achar a venda na lista". UC-SIDX-10.
//
// O aviso não muda o filtro sozinho: diz quantas vendas ficaram de fora e oferece mostrar todas.

import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';

export function AvisoBuscaForaDaVisao({
  quantidade,
  rotuloVisao,
  onMostrarTodas,
}: {
  quantidade: number;
  rotuloVisao: string;
  onMostrarTodas: () => void;
}) {
  if (quantidade <= 0) return null;
  const vendas = quantidade === 1 ? '1 venda encontrada está' : `${quantidade} vendas encontradas estão`;
  return (
    <Inline
      role="status"
      aria-live="polite"
      gap={3}
      wrap
      className="mx-6 rounded-md border border-info/20 bg-info-soft px-3 py-2 text-sm text-info-fg"
      data-testid="aviso-busca-fora-da-visao"
    >
      <span>
        {vendas} fora da visão <strong>{rotuloVisao}</strong>.
      </span>
      <Button size="sm" variant="outline" onClick={onMostrarTodas}>
        Mostrar em Todas
      </Button>
    </Inline>
  );
}

export default AvisoBuscaForaDaVisao;
