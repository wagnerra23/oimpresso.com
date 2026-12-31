// Tipos e contas da aba Pessoas (US-PCP-036). Datas chegam como 'AAAA-MM-DD' ou 'AAAA-MM-DD HH:MM', na hora da empresa.
export interface Item { chave: string; tipo: 'etapa' | 'campo'; inicio: string; fim: string; titulo: string; numero: string | null; cliente: string | null; os_id: number | null; feito: boolean; previa?: boolean }
export interface Linha { id: number; nome: string; setor: string | null; propria: boolean; inicio: string; fim: string; postos: string[]; ausente: string[]; ocupado: Record<string, number>; itens: Item[] }
export interface Semana { dias: { dia: string; util: boolean }[]; pessoas: Linha[] }
export interface Proposta { id: number; chave: string; numero: string; cliente: string | null; etapa: string; user_id: number; gente: number[]; inicio: string; fim: string; motivo: string; passa_do_prazo: string | null }
export interface Fora { id: number; chave: string; numero: string; cliente: string | null; etapa: string; motivo: string; volta: boolean }
export interface PreviaDados { plano: Proposta[]; fora: Fora[]; ate: string; pessoas: { id: number; nome: string; setor: string | null }[] }
export interface Recusada { id: number; etapa: string; motivo: string; numero: string | null; cliente: string | null }

export const dm = (iso: string) => iso.slice(8, 10) + '/' + iso.slice(5, 7);
export const hm = (iso: string) => iso.slice(11, 16);
export const semana = (iso: string) => ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][new Date(iso.slice(0, 10) + 'T12:00:00').getDay()];
export const etapas = (n: number) => (n === 1 ? '1 etapa' : `${n} etapas`);
export function somaDias(iso: string, n: number): string {
  const d = new Date(iso + 'T12:00:00');
  d.setDate(d.getDate() + n);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
const min = (h: string) => Number(h.slice(0, 2)) * 60 + Number(h.slice(3, 5));
const horas = (m: number) => (m / 60).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' h';

/** O que o dia da pessoa diz primeiro: ausente, passa do horário, cheio ou quantas horas livres. */
export function carga(p: Linha, dia: string): { texto: string; tom: 'neutral' | 'success' | 'warning' | 'danger' } {
  if (p.ausente.includes(dia)) return { texto: 'Ausente', tom: 'neutral' };
  if (p.itens.some((i) => i.inicio.startsWith(dia) && (i.fim.slice(0, 10) > dia || hm(i.fim) > p.fim))) return { texto: 'Passa do horário', tom: 'danger' };
  const turno = min(p.fim) - min(p.inicio);
  const usado = p.ocupado[dia] ?? 0;
  if (usado === 0) return { texto: 'Livre', tom: 'success' };
  return usado >= turno * 0.8 ? { texto: 'Dia cheio', tom: 'warning' } : { texto: `${horas(turno - usado)} livres`, tom: 'success' };
}
