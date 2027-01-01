// AcoesDropdown.tsx — ações da linha em /compras, no desenho do protótipo (`AcoesLinha`, compras-page.jsx):
// Ver, Imprimir e Imprimir etiquetas à vista, em botões de ícone; o resto no menu "⋮" do DS.
// US-COM-001 — Wave 5b + C1 convergência (ADR compras-purchase-convergencia-c1).
//
// Para onde cada ação leva:
//   - Ver / Ver pagamentos → gaveta da compra, nesta tela
//   - Editar / Atualizar status / Notificação → router.visit (Purchase/Edit.tsx, com X-Inertia)
//   - Impressão / Etiquetas → nova aba
//   - Devolver ao fornecedor → /purchase-return/add/{id}, que leva à tela nova (onda 5 do roteiro
//     Devolução V3.2) quando a flag useV2ComprasDevolucoes está ligada; desligada, à tela antiga.
//
// O menu monta no `.cockpit` (portal), fora da caixa da tabela: ela corta o que passa da borda e
// escondia o menu das últimas linhas.

import { router } from '@inertiajs/react';
import { Fragment, useLayoutEffect, useState } from 'react';
import {
  Barcode,
  Eye,
  Mail,
  MoreVertical,
  Pencil,
  Printer,
  RefreshCw,
  Trash2,
  Undo2,
  Wallet,
  type LucideIcon,
} from 'lucide-react';

import { Button } from '@/Components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';

export interface AcaoVisibility {
  /** `purchase.update` — editar, atualizar status e notificação abrem a edição da compra. */
  canEdit: boolean;
  /** `purchase.delete` */
  canDelete: boolean;
}

interface AcoesDropdownProps {
  compraId: number;
  /**
   * Onda 5 (Devolução V3.2): mostra "Devolver ao fornecedor" só com `purchase.update`, compra
   * recebida e algum item com saldo (comprado − vendido − ajustado − já devolvido). Uma compra
   * aceita várias devoluções parciais: ter devolução não esconde o item; não ter saldo, sim.
   */
  podeDevolver?: boolean;
  visibility: AcaoVisibility;
  onOpenDrawer: (compraId: number, tab?: 'resumo' | 'pagamentos') => void;
}

interface Acao {
  id: string;
  label: string;
  icone: LucideIcon;
  onSelect: () => void;
  perigo?: boolean;
  hidden?: boolean;
}

const novaAba = (url: string) => window.open(url, '_blank', 'noopener,noreferrer');

export default function AcoesDropdown({
  compraId,
  podeDevolver = false,
  visibility,
  onOpenDrawer,
}: AcoesDropdownProps) {
  const { pedir, dialogo } = useConfirmarAcao();
  const [cockpit, setCockpit] = useState<HTMLElement | null>(null);
  useLayoutEffect(() => setCockpit(document.querySelector<HTMLElement>('.cockpit')), []);

  const excluir = () =>
    pedir({
      titulo: `Excluir a compra #${compraId}?`,
      descricao: 'Esta ação não pode ser desfeita. O estoque será revertido.',
      rotuloConfirmar: 'Excluir',
      perigo: true,
      onConfirmar: () =>
        router.delete(`/purchases/${compraId}`, {
          onSuccess: () => router.reload({ only: ['rows', 'kpis'] }),
        }),
    });

  const aVista: Acao[] = [
    { id: 'ver', label: 'Ver', icone: Eye, onSelect: () => onOpenDrawer(compraId, 'resumo') },
    { id: 'impressao', label: 'Imprimir', icone: Printer, onSelect: () => novaAba(`/purchases/print/${compraId}`) },
    {
      id: 'rotulos',
      label: 'Imprimir etiquetas',
      icone: Barcode,
      onSelect: () => novaAba(`/labels/show?purchase_id=${compraId}`),
    },
  ];

  // Cada lista é um grupo do menu. Grupo sem item some junto com o traço que o separaria.
  const grupos: Acao[][] = [
    [
      {
        id: 'editar',
        label: 'Editar',
        icone: Pencil,
        hidden: !visibility.canEdit,
        onSelect: () => router.visit(`/purchases/${compraId}/edit`),
      },
      {
        id: 'status',
        label: 'Atualizar status',
        icone: RefreshCw,
        hidden: !visibility.canEdit,
        onSelect: () => router.visit(`/purchases/${compraId}/edit#status`),
      },
      {
        id: 'notify',
        label: 'Elementos pendentes de notificação',
        icone: Mail,
        hidden: !visibility.canEdit,
        onSelect: () => router.visit(`/purchases/${compraId}/edit#notify-pending`),
      },
    ],
    [
      {
        id: 'pagamentos',
        label: 'Ver pagamentos',
        icone: Wallet,
        onSelect: () => onOpenDrawer(compraId, 'pagamentos'),
      },
      {
        id: 'reembolso',
        label: 'Devolver ao fornecedor',
        icone: Undo2,
        hidden: !podeDevolver,
        onSelect: () => {
          window.location.href = `/purchase-return/add/${compraId}`;
        },
      },
    ],
    [
      {
        id: 'excluir',
        label: 'Excluir',
        icone: Trash2,
        perigo: true,
        hidden: !visibility.canDelete,
        onSelect: excluir,
      },
    ],
  ]
    .map((grupo) => grupo.filter((a) => !a.hidden))
    .filter((grupo) => grupo.length > 0);

  return (
    <div className="inline-flex items-center gap-0.5">
      {aVista.map(({ id, label, icone: Icone, onSelect }) => (
        <Button
          key={id}
          type="button"
          variant="ghost"
          size="icon-xs"
          title={label}
          aria-label={`${label} — compra #${compraId}`}
          onClick={onSelect}
        >
          <Icone className="size-3.5" aria-hidden="true" />
        </Button>
      ))}

      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button
            type="button"
            variant="ghost"
            size="icon-xs"
            title="Mais ações"
            aria-label={`Mais ações — compra #${compraId}`}
          >
            <MoreVertical className="size-3.5" aria-hidden="true" />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" className="min-w-60" container={cockpit}>
          {grupos.map((grupo, i) => (
            <Fragment key={i}>
              {i > 0 && <DropdownMenuSeparator />}
              {grupo.map(({ id, label, icone: Icone, perigo, onSelect }) => (
                <DropdownMenuItem key={id} variant={perigo ? 'destructive' : 'default'} onSelect={onSelect}>
                  <Icone aria-hidden="true" />
                  {label}
                </DropdownMenuItem>
              ))}
            </Fragment>
          ))}
        </DropdownMenuContent>
      </DropdownMenu>

      {dialogo}
    </div>
  );
}
