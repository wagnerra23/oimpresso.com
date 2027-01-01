// Os mesmos nomes e a mesma leitura de App\Support\BR\Uf.
export const ESTADOS_DO_BRASIL: Record<string, string> = {
  AC: "Acre", AL: "Alagoas", AM: "Amazonas", AP: "Amapá", BA: "Bahia", CE: "Ceará", DF: "Distrito Federal",
  ES: "Espírito Santo", GO: "Goiás", MA: "Maranhão", MG: "Minas Gerais", MS: "Mato Grosso do Sul", MT: "Mato Grosso",
  PA: "Pará", PB: "Paraíba", PE: "Pernambuco", PI: "Piauí", PR: "Paraná", RJ: "Rio de Janeiro", RN: "Rio Grande do Norte",
  RO: "Rondônia", RR: "Roraima", RS: "Rio Grande do Sul", SC: "Santa Catarina", SE: "Sergipe", SP: "São Paulo", TO: "Tocantins",
  EX: "Fora do Brasil",
}

const igualar = (v: string) => v.normalize("NFD").replace(/\p{M}/gu, "").trim().replace(/\s+/g, " ").toLowerCase()

/** O estado do cliente de outro país não está na lista: ele é digitado. A mesma leitura de país de Uf::doCadastro. */
export const foraDoBrasil = (pais?: string | null) => !["", "brasil", "brazil", "br", "bra"].includes(igualar(pais ?? ""))

/** "santa catarina" e "sc" viram "SC"; o que não é estado volta como veio, para a pessoa ver o que está gravado. */
export function siglaDoEstado(texto: string): string {
  const v = igualar(texto)
  return Object.keys(ESTADOS_DO_BRASIL).find((s) => s.toLowerCase() === v || igualar(ESTADOS_DO_BRASIL[s] ?? "") === v) ?? texto.trim()
}
