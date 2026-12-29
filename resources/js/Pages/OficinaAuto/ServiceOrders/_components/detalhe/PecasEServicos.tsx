// Peças e mão de obra da OS: lançar, editar e excluir (com confirmação) no próprio detalhe.
import { useCallback, useState } from 'react';
import { Plus } from 'lucide-react';
import { toast } from 'sonner';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { ConfirmarAcaoDialog } from '../../../_components/ConfirmarAcaoDialog';
import ServiceOrderItemFormSheet from '../ServiceOrderItemFormSheet';
import ServiceOrderItemRow, { type ServiceOrderItemDto } from '../ServiceOrderItemRow';
import type { Acao } from '../../../_components/recursos/campos';
import { AcoesDasPecas, MenuDoItem, NotasDoItem } from '../../../_components/recursos/RecursosDaOs';
import type { RecursosDaOs } from '../../../_components/recursos/tipos';
import Secao from './Secao';
import { itensFechados, reais, type DetalheOs } from './tipos';

interface Props {
  os: DetalheOs;
  onMudou: () => void;
  /** Funções ligadas na empresa; sem elas a seção é a de sempre. */
  recursos?: RecursosDaOs | null;
  onAcao?: (a: Acao) => void;
}

export default function PecasEServicos({ os, onMudou, recursos, onAcao }: Props) {
  const [formAberto, setFormAberto] = useState(false);
  const [editando, setEditando] = useState<ServiceOrderItemDto | null>(null);
  const [aExcluir, setAExcluir] = useState<ServiceOrderItemDto | null>(null);
  const [ocupado, setOcupado] = useState<number | null>(null);
  const itens = os.items ?? [];
  // A mesma regra do servidor (ServiceOrder::itensFechados): cobrada ou encerrada, os itens não mudam mais.
  const fechada = itensFechados(os);

  const abrirForm = useCallback((item: ServiceOrderItemDto | null) => {
    setEditando(item);
    setFormAberto(true);
  }, []);

  const excluir = useCallback(
    async (item: ServiceOrderItemDto) => {
      setAExcluir(null);
      setOcupado(item.id);
      try {
        const res = await fetch(`/oficina-auto/ordens-servico/${os.id}/items/${item.id}`, {
          method: 'DELETE',
          credentials: 'same-origin',
          headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
            'X-Requested-With': 'XMLHttpRequest',
          },
        });
        if (!res.ok) {
          const json = await res.json().catch(() => ({}));
          throw new Error(json?.message ?? `Erro HTTP ${res.status}`);
        }
        toast.success('Item excluído.');
        onMudou();
      } catch (e) {
        toast.error(e instanceof Error ? e.message : 'Não foi possível excluir o item.');
      } finally {
        setOcupado(null);
      }
    },
    [os.id, onMudou],
  );

  return (
    <Secao
      titulo="Peças e mão de obra"
      acao={fechada ? undefined : (
        <Button type="button" size="sm" variant="outline" onClick={() => abrirForm(null)} data-testid="add-item-button">
          <Plus size={13} aria-hidden />
          Adicionar item
        </Button>
      )}
    >
      {itens.length > 0 ? (
        <>
          <ul className="divide-y divide-border/60 overflow-hidden rounded-md border border-border bg-card">
            {itens.map((item) => (
              <ServiceOrderItemRow key={item.id} item={item} onEdit={abrirForm} onDelete={setAExcluir} busy={ocupado === item.id} soLeitura={fechada}
                {...(recursos && onAcao ? { notas: <NotasDoItem item={item} d={recursos} />, menu: <MenuDoItem osId={os.id} item={item} d={recursos} abrir={onAcao} /> } : {})} />
            ))}
          </ul>
          {os.items_total === null ? null : (
            <Inline justify="between" className="mt-2 px-3">
              <span className="text-muted-foreground">Total</span>
              <span className="text-sm font-semibold tabular-nums text-foreground">{reais(os.items_total)}</span>
            </Inline>
          )}
        </>
      ) : (
        <p className="text-muted-foreground">{fechada ? 'Nenhuma peça ou mão de obra lançada.' : 'Nada lançado ainda. Adicione as peças e a mão de obra para montar o orçamento.'}</p>
      )}
      {recursos && onAcao ? <AcoesDasPecas os={os} d={recursos} abrir={onAcao} /> : null}

      <ServiceOrderItemFormSheet
        serviceOrderId={os.id}
        item={editando}
        semValores={os.items_total === null}
        separaAntes={recursos?.recursos.includes('pecas')}
        separado={Number(recursos?.itens.find((i) => i.id === editando?.id)?.ficha.reservado_qtd ?? 0)}
        versao={recursos?.recursos.includes('controle') ? recursos.versao : undefined}
        open={formAberto}
        onOpenChange={setFormAberto}
        onSaved={onMudou}
      />
      <ConfirmarAcaoDialog
        aberto={aExcluir !== null}
        titulo="Excluir item da OS?"
        descricao={aExcluir ? `"${aExcluir.descricao}" sai da OS e o total é refeito. Esta ação não pode ser desfeita.` : ''}
        confirmar="Excluir item"
        destrutivo
        onConfirmar={() => aExcluir && void excluir(aExcluir)}
        onFechar={() => setAExcluir(null)}
      />
    </Secao>
  );
}
