// Onde fica a OS que gerou a venda, pelo prefixo do os_ref:
//   SO-{id} é da Oficina (ADR 0265) e abre na própria OS · OS-{id} é da Assistência (Repair), que abre no quadro.
export function enderecoDaOs(osRef: string): string {
  const oficina = /^SO-(\d+)/.exec(osRef);
  return oficina ? `/oficina-auto/ordens-servico/${oficina[1]}` : `/repair/producao-oficina?os=${encodeURIComponent(osRef)}`;
}
