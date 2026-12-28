// Placa compacta do Pátio (.ofm-placa do protótipo): uma linha, filete azul no topo.
// A placa Mercosul desenhada (Components/shared/MercosulPlate) segue na gaveta, na lista e na venda.

export default function PlacaVeiculo({ placa }: { placa: string }) {
  return (
    <span
      className="inline-block flex-none whitespace-nowrap rounded border border-t-2 border-border border-t-info bg-background px-[7px] py-px font-mono text-xs font-semibold tracking-wider text-foreground"
      translate="no"
    >
      {placa}
    </span>
  );
}
