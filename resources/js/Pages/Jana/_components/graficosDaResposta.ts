// O gráfico que vai dentro da última resposta da Jana (evento `grafico` do stream, UC-JUNICA-74).
// O servidor só manda o que uma ferramenta devolveu; aqui só o formato.

export type PontoDoGrafico = { rotulo: string; valor: number };
export type GraficoDaResposta = { titulo: string; serie: PontoDoGrafico[] };

/** Só o formato: série com menos de 2 pontos, ou com valor que não é número, não vira gráfico. */
export function graficosDoEvento(v: unknown): GraficoDaResposta[] {
  if (!Array.isArray(v)) return [];
  return v.flatMap((g) => {
    if (!g || typeof g.titulo !== 'string' || !Array.isArray(g.serie)) return [];
    const serie = g.serie.filter(
      (p: unknown): p is PontoDoGrafico =>
        !!p && typeof (p as PontoDoGrafico).rotulo === 'string' && Number.isFinite((p as PontoDoGrafico).valor),
    );
    return serie.length > 1 && serie.length === g.serie.length ? [{ titulo: g.titulo, serie }] : [];
  });
}
