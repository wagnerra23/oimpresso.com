// PurchaseReturn/Registrar · painel "NF-e de devolução" (onda 6 do roteiro Devolução V3.2).
//
// Decisão do Luiz (2026-12-11): a compra com NF-e do fornecedor importa o XML e a devolução sai com a
// NF-e de devolução; a compra sem nota só faz os lançamentos (o estoque sai), sem nota. Os parâmetros
// fiscais ficam na ocorrência: vão junto ao salvar o rascunho e ao concluir.

import { router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';
import { SecaoDevolucao } from '@/Pages/SellReturn/_components/secao';
import ParametrosFiscaisCompra, { ImportarXmlDaNota } from './ParametrosFiscaisCompra';
import type { FiscalCompra, ParametrosFiscais } from './fiscalCompra';

export default function PainelNfeRegistro({
  fiscal,
  compraId,
  valor,
  onChange,
  emitir,
  onEmitir,
}: {
  fiscal: FiscalCompra;
  compraId: number;
  valor: ParametrosFiscais | null;
  onChange: (v: ParametrosFiscais) => void;
  emitir: boolean;
  onEmitir: (v: boolean) => void;
}) {
  return (
    <SecaoDevolucao data-contract="nfe-registro" titulo="NF-e de devolução" sub="Nota de saída ao fornecedor, referenciando a nota de entrada." icone={<FileText />}>
      {fiscal.situacao === 'sem_nota' ? (
        <p className="text-sm text-muted-foreground" data-contract="nfe-sem-nota">
          {fiscal.motivo}
        </p>
      ) : fiscal.situacao === 'sem_xml' ? (
        <Stack gap={2} data-contract="nfe-sem-xml">
          <p className="text-sm text-muted-foreground">{fiscal.motivo}</p>
          <ImportarXmlDaNota compraId={compraId} onGuardado={() => router.reload({ only: ['fiscal', 'nota'] })} />
        </Stack>
      ) : (
        valor && (
          <Stack gap={3}>
            <ParametrosFiscaisCompra fiscal={fiscal} valor={valor} onChange={onChange} />
            <Inline justify="between" gap={2} className="border-t border-[var(--border-2)] pt-3">
              <Label htmlFor="nfe-emitir-ao-concluir" className="font-normal">
                Emitir a NF-e ao concluir
              </Label>
              <Switch id="nfe-emitir-ao-concluir" checked={emitir} onCheckedChange={onEmitir} data-contract="nfe-emitir-ao-concluir" />
            </Inline>
            <span className="-mt-2 text-xs text-muted-foreground">Se a SEFAZ recusar, a devolução fica salva e a nota sai pela gaveta.</span>
          </Stack>
        )
      )}
    </SecaoDevolucao>
  );
}
