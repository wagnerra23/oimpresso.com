// Como o veículo chegou (US-OFICINA-038/039): km, combustível e avarias anotados na entrada.
import { Grid, Inline } from '@/Components/layout';
import Secao from './Secao';
import { quando, type DetalheOs } from './tipos';
import { NIVEIS } from '../formulario/combustivel';

export default function EntradaDoVeiculo({ os }: { os: DetalheOs }) {
  const avarias = os.entry_damages ?? [];
  const combustivel = os.fuel_level_at_entry ?? null;
  const fatos: Array<[string, string | null]> = [
    ['Entrada', quando(os.entered_at)],
    ['Quilometragem', os.mileage_at_service != null ? `${os.mileage_at_service.toLocaleString('pt-BR')} km` : null],
    ['Combustível', combustivel !== null ? (NIVEIS.find((n) => n.valor === String(combustivel))?.nome ?? `${combustivel}%`) : null],
  ];
  const conhecidos = fatos.filter(([, v]) => v !== null);
  if (conhecidos.length === 0 && avarias.length === 0) return null;

  return (
    <Secao titulo="Como o veículo chegou">
      <Grid asChild gap={3} className="grid-cols-2 sm:grid-cols-3">
        <dl>
          {conhecidos.map(([rotulo, valor]) => (
            <div key={rotulo}>
              <dt className="text-xs text-muted-foreground">{rotulo}</dt>
              <dd className="tabular-nums text-foreground">{valor}</dd>
            </div>
          ))}
        </dl>
      </Grid>
      {avarias.length > 0 ? (
        <div className="mt-3">
          <p className="mb-1 text-xs text-muted-foreground">Avarias na entrada</p>
          <Inline asChild wrap gap={1}>
            <ul>
              {avarias.map((a, i) => (
                <li key={`${a}-${i}`} className="rounded-md border border-border px-2 py-0.5 text-xs text-foreground">{a}</li>
              ))}
            </ul>
          </Inline>
        </div>
      ) : null}
    </Secao>
  );
}
