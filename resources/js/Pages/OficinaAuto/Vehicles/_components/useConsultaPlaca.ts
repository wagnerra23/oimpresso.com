// Consulta de placa (charter v2 do cadastro de veículo): busca os dados TÉCNICOS do veículo
// pela placa e preenche o formulário. Proprietário NÃO é consultado nem preenchido (escopo LGPD).
//
// Extraído do Vehicles/Create para o Edit usar o mesmo caminho (gap do scorecard: corrigir a
// placa no Edit exigia digitar os dados técnicos à mão). Mesmo endpoint, mesma regra de
// preenchimento — o Create não muda de comportamento.
import * as React from 'react';

export interface RetornoConsultaPlaca {
  kind: 'success' | 'info' | 'error';
  text: string;
}

type Atualizador = (anterior: Record<string, unknown>) => Record<string, unknown>;

export function useConsultaPlaca(setDados: (fn: Atualizador) => void) {
  const [buscando, setBuscando] = React.useState(false);
  const [retorno, setRetorno] = React.useState<RetornoConsultaPlaca | null>(null);

  const buscar = React.useCallback(
    async (placaDigitada: string) => {
      const plate = placaDigitada.trim();
      if (!plate) {
        setRetorno({ kind: 'error', text: 'Digite a placa antes de buscar.' });
        return;
      }

      setBuscando(true);
      setRetorno(null);

      try {
        const csrf =
          (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

        const response = await fetch('/oficina-auto/veiculos/consulta-placa', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf,
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
          body: JSON.stringify({ plate }),
        });

        const json = await response.json().catch(() => null);

        if (!json) {
          setRetorno({ kind: 'error', text: 'Consulta indisponível. Preencha os dados manualmente.' });
          return;
        }

        if (!json.found) {
          setRetorno({
            kind: response.ok ? 'info' : 'error',
            text: json.message ?? 'Nenhum dado encontrado para esta placa.',
          });
          return;
        }

        // Auto-preenche os campos técnicos retornados (só colunas existentes).
        const fields = (json.data?.fields ?? {}) as Record<string, string | number>;
        const updates: Record<string, string> = {};
        Object.entries(fields).forEach(([key, value]) => {
          updates[key] = String(value);
        });

        const label: string | undefined = json.data?.brand_model_label ?? undefined;

        setDados((anterior) => ({
          ...anterior,
          ...updates,
          // Marca/modelo não têm coluna V0 — registra em notes só se estiver vazio.
          notes: anterior.notes || label || anterior.notes,
        }));

        setRetorno({
          kind: 'success',
          text: label ? `Dados encontrados: ${label}.` : 'Dados do veículo preenchidos.',
        });
      } catch {
        setRetorno({ kind: 'error', text: 'Erro de rede na consulta. Preencha os dados manualmente.' });
      } finally {
        setBuscando(false);
      }
    },
    [setDados],
  );

  return { buscar, buscando, retorno };
}
