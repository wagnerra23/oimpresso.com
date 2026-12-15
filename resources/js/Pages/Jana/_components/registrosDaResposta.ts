// Os registros de que a última resposta da Jana falou (`ligadas` no fim do stream, UC-JUNICA-24).
// O servidor já conferiu cada um; aqui só o formato.

/** Um registro de que a última resposta falou, conferido no servidor (UC-JUNICA-24). */
export type RegistroCitado = { tipo: string; id: number; rotulo: string; valor: number | null; destaque: string | null };

/** Só o formato: quem decide o que existe e o que a pessoa vê é o servidor, ao abrir a ficha. */
export function registrosDoFim(v: unknown): RegistroCitado[] {
  if (!Array.isArray(v)) return [];
  return v
    .filter((r): r is { tipo: string; id: number; rotulo: string } =>
      !!r && typeof r.tipo === 'string' && Number.isInteger(r.id) && r.id > 0 && typeof r.rotulo === 'string')
    .map((r) => ({ tipo: r.tipo, id: r.id, rotulo: r.rotulo, valor: null, destaque: null }));
}
