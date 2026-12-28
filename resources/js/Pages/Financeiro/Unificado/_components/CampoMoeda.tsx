// CampoMoeda — valor em reais digitado por dígitos ("1234" vira R$ 12,34), igual ao campo da gaveta de baixa.
// Só apresentação: devolve o número em reais com duas casas; quem decide e grava é o servidor.

import { Input } from '@/Components/ui/input';
import { brl } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';
import { FinCampo } from './FinCampo';

export function CampoMoeda({ id, label, valor, onChange, error, hint, required }: {
  id: string; label: string; valor: number; onChange: (v: number) => void; error?: string; hint?: string; required?: boolean;
}) {
  return (
    <FinCampo id={id} label={label} error={error} hint={hint} required={required}>
      <Input
        id={id}
        type="text"
        inputMode="numeric"
        value={brl(valor)}
        onChange={(e) => onChange(Number(e.target.value.replace(/\D/g, '') || 0) / 100)}
      />
    </FinCampo>
  );
}
