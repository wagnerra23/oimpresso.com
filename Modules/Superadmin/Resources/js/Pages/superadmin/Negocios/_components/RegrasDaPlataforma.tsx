// Regras de acesso que só a plataforma liga, por cliente, com o que mudaria escrito ao lado.
import { useState } from 'react';
import { toast } from 'sonner';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Secao } from './SecoesDoDetalhe';

export interface RegraDaPlataforma { chave: string; titulo: string; ligada: boolean; para_todas: boolean; muda: string }

export function SecaoRegras({ id, regras }: { id: number; regras: RegraDaPlataforma[] }) {
  const [lista, setLista] = useState(regras);
  const [ocupado, setOcupado] = useState(false);
  const mudar = async (regra: string, ligada: boolean) => {
    setOcupado(true);
    try {
      const r = await fetch(`/superadmin/business/${id}/regras`, {
        method: 'PUT',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '' },
        body: JSON.stringify({ regra, ligada }),
      });
      if (!r.ok) throw new Error();
      setLista(((await r.json()) as { regras: RegraDaPlataforma[] }).regras);
    } catch {
      toast.error('Não foi possível salvar. Tente de novo.');
    } finally {
      setOcupado(false);
    }
  };

  return (
    <Secao titulo="Regras de acesso">
      <ul className="flex flex-col gap-3" data-contract="superadmin.negocios.drawer.regras">
        {lista.map((r) => (
          <li key={r.chave} className="flex items-start justify-between gap-3">
            <div className="min-w-0">
              <Label htmlFor={`regra-${r.chave}`} className="text-xs font-medium">{r.titulo}</Label>
              <p id={`regra-${r.chave}-muda`} className="text-[11px] text-muted-foreground">{r.para_todas ? 'Ligada para todas as empresas.' : r.muda}</p>
            </div>
            <Switch id={`regra-${r.chave}`} checked={r.ligada || r.para_todas} disabled={ocupado || r.para_todas} aria-describedby={`regra-${r.chave}-muda`} onCheckedChange={(v) => void mudar(r.chave, v)} />
          </li>
        ))}
      </ul>
    </Secao>
  );
}
