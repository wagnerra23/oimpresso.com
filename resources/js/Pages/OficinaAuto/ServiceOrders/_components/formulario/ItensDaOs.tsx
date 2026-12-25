// Peças e serviços dentro da edição (US-OFICINA-005-bis). Cada item é gravado na hora, fora do Salvar.
import { useState } from 'react';
import { Plus } from 'lucide-react';
import { toast } from 'sonner';
import { Box, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { ConfirmarAcaoDialog } from '../../../_components/ConfirmarAcaoDialog';
import ServiceOrderItemFormSheet from '../ServiceOrderItemFormSheet';
import ServiceOrderItemRow, { type ServiceOrderItemDto } from '../ServiceOrderItemRow';
import { Grupo } from './partes';

const numero = (v: number | string | null | undefined) => Number(v ?? 0) || 0;
const reais = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

export default function ItensDaOs({ osId, iniciais, onMudou }: { osId: number; iniciais: ServiceOrderItemDto[]; onMudou: () => void }) {
  const [itens, setItens] = useState(iniciais);
  const [aberto, setAberto] = useState(false);
  const [editando, setEditando] = useState<ServiceOrderItemDto | null>(null);
  const [ocupado, setOcupado] = useState<number | null>(null);
  const [aExcluir, setAExcluir] = useState<ServiceOrderItemDto | null>(null);

  // Quem não pode ver valores recebe os itens sem preço (função `equipe`).
  const semValores = itens.some((it) => it.valor_total === null);
  const abrir = (item: ServiceOrderItemDto | null) => {
    setEditando(item);
    setAberto(true);
  };

  const excluir = async (item: ServiceOrderItemDto) => {
    setAExcluir(null);
    setOcupado(item.id);
    const antes = itens;
    setItens((lista) => lista.filter((it) => it.id !== item.id));
    try {
      const r = await fetch(`/oficina-auto/ordens-servico/${osId}/items/${item.id}`, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (!r.ok) {
        setItens(antes);
        const json = await r.json().catch(() => ({}));
        toast.error(json?.message ?? `Erro HTTP ${r.status}`);
        return;
      }
      toast.success('Item excluído.');
      onMudou();
    } catch (e) {
      setItens(antes);
      toast.error(e instanceof Error ? e.message : 'Erro de rede.');
    } finally {
      setOcupado(null);
    }
  };

  return (
    <Grupo titulo="Peças e serviços" sub="Cada item é gravado na hora, sem esperar o Salvar.">
      <Box className="col-span-full">
        {itens.length > 0 ? (
          <>
            <ul className="divide-y divide-border/60 overflow-hidden rounded-[8px] border border-border bg-card">
              {itens.map((item) => (
                <ServiceOrderItemRow key={item.id} item={item} onEdit={abrir} onDelete={setAExcluir} busy={ocupado === item.id} />
              ))}
            </ul>
            {semValores ? null : (
              <Inline justify="between" className="px-1 pt-2">
                <span className="text-xs text-muted-foreground">Total da OS</span>
                <span className="text-sm font-semibold tabular-nums text-foreground">{reais(itens.reduce((soma, it) => soma + numero(it.valor_total), 0))}</span>
              </Inline>
            )}
          </>
        ) : <p className="text-muted-foreground">Nenhum item lançado ainda.</p>}
        <Button type="button" variant="outline" size="sm" className="mt-2 pointer-coarse:min-h-11" data-testid="add-item-button-edit" onClick={() => abrir(null)}>
          <Plus aria-hidden /> Adicionar item
        </Button>
        <ServiceOrderItemFormSheet
          serviceOrderId={osId}
          item={editando}
          semValores={semValores}
          open={aberto}
          onOpenChange={setAberto}
          onSaved={(salvo) => {
            setItens((lista) => (lista.some((it) => it.id === salvo.id) ? lista.map((it) => (it.id === salvo.id ? salvo : it)) : [...lista, salvo]));
            onMudou();
          }}
        />
        <ConfirmarAcaoDialog
          aberto={aExcluir !== null}
          titulo="Excluir item da OS?"
          descricao={aExcluir ? `"${aExcluir.descricao}" sai da OS e o total é refeito. Esta ação não pode ser desfeita.` : ''}
          confirmar="Excluir item"
          destrutivo
          onConfirmar={() => aExcluir && excluir(aExcluir)}
          onFechar={() => setAExcluir(null)}
        />
      </Box>
    </Grupo>
  );
}
