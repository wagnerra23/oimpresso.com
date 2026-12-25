// Tipos e resumo das regras de uma credencial, fora do .tsx para o react-refresh.

export interface Area { chave: string; titulo: string }
export interface RegrasDoClient { so_leitura: boolean; areas: string[]; redes: string[]; por_minuto: number | null; vale_ate: string | null }

export function resumoDasRegras(r: RegrasDoClient, areas: Area[]): string {
  return [
    r.so_leitura ? 'só lê' : null,
    r.areas.length ? r.areas.map((a) => areas.find((x) => x.chave === a)?.titulo ?? a).join(', ') : null,
    r.redes.length ? `${r.redes.length} ${r.redes.length === 1 ? 'rede' : 'redes'}` : null,
    r.por_minuto ? `${r.por_minuto} por minuto` : null,
    r.vale_ate ? `até ${new Date(r.vale_ate.replace(' ', 'T')).toLocaleDateString('pt-BR')}` : null,
  ].filter(Boolean).join(' · ');
}
