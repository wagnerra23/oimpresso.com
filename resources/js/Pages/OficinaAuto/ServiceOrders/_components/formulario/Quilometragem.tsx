// Quilometragem na chegada. O último km conhecido aparece como referência; não preenche o campo, porque
// número que ninguém leu no painel não é leitura.
import { Input } from '@/Components/ui/input';
import ConfirmarKm from '../../../_components/recursos/ConfirmarKm';
import { ALTURA, Campo } from './partes';
import { soDigitos } from './tipos';

export default function Quilometragem({ valor, ultimo, erro, confirmado, onMudar, onConfirmar }: {
  valor: string; ultimo?: number; erro?: string; confirmado: boolean; onMudar: (v: string) => void; onConfirmar: (v: boolean) => void;
}) {
  return (
    <Campo id="mileage_at_service" rotulo="Quilometragem">
      <Input id="mileage_at_service" inputMode="numeric" autoComplete="off" className={ALTURA} value={valor} aria-invalid={!!erro} onChange={(e) => onMudar(soDigitos(e.target.value))} />
      {erro ? <p className="text-xs text-destructive-fg">{erro}</p>
        : ultimo !== undefined ? <p className="text-xs text-muted-foreground">Última visita: {ultimo.toLocaleString('pt-BR')} km</p> : null}
      <ConfirmarKm erro={erro} marcado={confirmado} onMarcar={onConfirmar} />
    </Campo>
  );
}
