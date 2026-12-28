export interface Obra { cno: string; cep: string; endereco: string; numero: string; bairro: string }
export interface Campos { inss: string; irrf: string; material_inss: string; material_iss: string; obra: Obra }

/** A mesma conta do servidor (RetencoesNfseService::inssEIrrf), em centavos, para mostrar o líquido antes de enviar. */
export function retencoesDeclaradas(valor: number, d: Pick<Campos, 'inss' | 'irrf' | 'material_inss'>) {
  const cent = Math.round(valor * 100);
  const parte = (base: number, pct: string) => Math.floor((base * Math.round(parseFloat(pct || '0') * 100) + 5000) / 10000);
  const inss = parte(Math.max(0, cent - Math.round((parseFloat(d.material_inss) || 0) * 100)), d.inss);
  const irrf = parte(cent, d.irrf);
  return { inss: inss < 1000 ? 0 : inss / 100, irrf: irrf <= 1000 ? 0 : irrf / 100 };
}
