// Filtros de posição, equipamento e "só favoritos" da biblioteca (US-FISIO-004, UC-FBI-08/09).
// As opções vêm da lista fechada do servidor (`config('fisio.biblioteca.*')`); a tela não inventa
// valor. O estado vive na URL (query string), então recarregar ou compartilhar o link mantém o filtro.
import { Star } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import type { Facetas, FiltrosFacetasValor } from './facetas';

/** Sentinela do "todas" — nunca value="" (o Radix derruba a tela). */
const TODAS = '__todas__';

export default function FiltrosFacetas({ facetas, valor, onChange }: {
  facetas: Facetas;
  valor: FiltrosFacetasValor;
  onChange: (proximo: FiltrosFacetasValor) => void;
}) {
  return (
    // `.cw-input` (Select do DS) tem width 100% fora das camadas do Tailwind: a largura vem do invólucro.
    <div className="flex flex-wrap items-center gap-2" data-contract="fisio-biblioteca-facetas">
      <div className="w-44">
      <Select value={valor.pose || TODAS} onValueChange={(v) => onChange({ ...valor, pose: v === TODAS ? '' : v })}>
        <SelectTrigger aria-label="Filtrar por posição"><SelectValue placeholder="Posição" /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODAS}>Todas as posições</SafeSelectItem>
          {facetas.posicoes.map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
        </SelectContent>
      </Select>
      </div>
      <div className="w-48">
      <Select value={valor.equipment || TODAS} onValueChange={(v) => onChange({ ...valor, equipment: v === TODAS ? '' : v })}>
        <SelectTrigger aria-label="Filtrar por equipamento"><SelectValue placeholder="Equipamento" /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODAS}>Qualquer equipamento</SafeSelectItem>
          {facetas.equipamentos.map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
        </SelectContent>
      </Select>
      </div>
      <Button
        type="button"
        size="sm"
        variant="outline"
        aria-pressed={valor.fav}
        className="h-7 rounded-full px-3 aria-pressed:border-primary aria-pressed:bg-primary/10 aria-pressed:text-primary"
        onClick={() => onChange({ ...valor, fav: !valor.fav })}
      >
        <Star className="size-4" aria-hidden="true" /> Só favoritos
      </Button>
    </div>
  );
}
