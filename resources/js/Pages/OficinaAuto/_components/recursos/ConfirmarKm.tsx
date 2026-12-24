// O servidor recusou o km por ser menor que o da última visita: quem atende confere o painel e confirma.
import { Inline } from '@/Components/layout';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';

export default function ConfirmarKm({ erro, marcado, onMarcar }: { erro?: string; marcado: boolean; onMarcar: (v: boolean) => void }) {
  if (!marcado && !erro?.startsWith('O km informado')) return null;
  return (
    <Inline gap={2} className="mt-1.5">
      <Checkbox id="km_confirmado" checked={marcado} onCheckedChange={(v) => onMarcar(v === true)} />
      <Label htmlFor="km_confirmado" className="font-normal">Conferi o painel, o km está certo</Label>
    </Inline>
  );
}
