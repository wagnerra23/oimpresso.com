// Tipos e contas da aba Tarefas (US-PCP-037). Datas chegam como 'AAAA-MM-DD' (prazo) e 'AAAA-MM-DD HH:MM' (comentário), na hora da empresa.
export type Situacao = 'new' | 'in_progress' | 'on_hold' | 'completed';
export type Prioridade = 'low' | 'medium' | 'high' | 'urgent';
export interface Pessoa { id: number; nome: string }
export interface OsDaLinha { tipo: string; id: number; numero: string; cliente: string | null; href: string; prazo: string | null }
export interface Tarefa {
  id: number; ref: string | null; titulo: string; prazo: string | null; situacao: Situacao; prioridade: Prioridade | null;
  pessoas: Pessoa[]; comentarios: number; os: OsDaLinha | null; os_oculta: boolean;
  pode: { andar: boolean; assumir: boolean; editar: boolean; pessoas: boolean };
}
export interface Nota { id: number; quem: string | null; quando: string | null; texto: string }
export interface Ficha extends Tarefa { descricao: string | null; notas: Nota[] }
export interface Lista { itens: Tarefa[]; por_os: Record<string, { feitas: number; total: number }>; teto: number | null; teto_feitas: number | null }
export interface Grupo { chave: string; titulo: string; nota: string; atrasado: boolean; os: OsDaLinha | null; itens: Tarefa[] }

export const SITUACOES: { value: Situacao; label: string }[] = [
  { value: 'new', label: 'A fazer' }, { value: 'in_progress', label: 'Em andamento' }, { value: 'on_hold', label: 'Parada' }, { value: 'completed', label: 'Concluída' },
];
export const PRIORIDADES: { value: Prioridade; label: string }[] = [
  { value: 'low', label: 'Baixa' }, { value: 'medium', label: 'Média' }, { value: 'high', label: 'Alta' }, { value: 'urgent', label: 'Urgente' },
];

export const dm = (iso: string) => iso.slice(8, 10) + '/' + iso.slice(5, 7);
export const semAcento = (s: string) => s.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
export const chaveOs = (o: { tipo: string; id: number }) => `${o.tipo}:${o.id}`;
export const nomes = (t: Tarefa, eu: number) => t.pessoas.map((p) => (p.id === eu ? 'Você' : p.nome));
export const feita = (t: Tarefa) => t.situacao === 'completed';

/** O prazo da OS quando a tarefa em aberto vence depois dele: do jeito que está, ela atrasa a OS. */
export const depoisDaOs = (t: Tarefa): string | null => (!feita(t) && t.prazo && t.os?.prazo && t.prazo > t.os.prazo ? t.os.prazo : null);

export const acha = (t: Tarefa, busca: string) =>
  semAcento([t.titulo, t.ref, t.os?.numero, t.os?.cliente].filter(Boolean).join(' ')).includes(semAcento(busca.trim()));

const PESO: Record<Prioridade, number> = { urgent: 0, high: 1, medium: 2, low: 3 };
const prazo = (d: string | null) => d ?? '9999';
/** Vence antes primeiro; no mesmo dia, a urgente. Sem prazo fica no fim. */
export const ordem = (a: Tarefa, b: Tarefa) =>
  prazo(a.prazo).localeCompare(prazo(b.prazo)) || PESO[a.prioridade ?? 'medium'] - PESO[b.prioridade ?? 'medium'] || a.id - b.id;

export function porPrazo(abertas: Tarefa[], hoje: string): Grupo[] {
  const g = (chave: string, f: (t: Tarefa) => boolean): Grupo => {
    const itens = abertas.filter(f);
    return { chave, titulo: chave, nota: String(itens.length), atrasado: chave === 'Atrasadas', os: null, itens };
  };
  return [g('Atrasadas', (t) => !!t.prazo && t.prazo < hoje), g('Para hoje', (t) => t.prazo === hoje), g('Próximas', (t) => !!t.prazo && t.prazo > hoje), g('Sem prazo', (t) => !t.prazo)]
    .filter((x) => x.itens.length);
}

export function porOs(abertas: Tarefa[], contagem: Lista['por_os']): Grupo[] {
  const mapa = new Map<string, Grupo>();
  for (const t of abertas) {
    if (!t.os) continue;
    const k = chaveOs(t.os);
    const n = contagem[k];
    const g = mapa.get(k) ?? { chave: k, titulo: t.os.numero, atrasado: false, os: t.os, itens: [],
      nota: [n ? `${n.feitas} de ${n.total} ${n.total === 1 ? 'concluída' : 'concluídas'}` : null, t.os.prazo ? `prazo da OS ${dm(t.os.prazo)}` : 'OS sem prazo'].filter(Boolean).join(' · ') };
    g.itens.push(t);
    mapa.set(k, g);
  }
  const solto = (chave: string, itens: Tarefa[]): Grupo => ({ chave, titulo: chave, nota: String(itens.length), atrasado: false, os: null, itens });
  return [...[...mapa.values()].sort((a, b) => prazo(a.os?.prazo ?? null).localeCompare(prazo(b.os?.prazo ?? null)) || a.titulo.localeCompare(b.titulo)),
    solto('Em OS que você não pode abrir', abertas.filter((t) => t.os_oculta)), solto('Sem OS', abertas.filter((t) => !t.os && !t.os_oculta))].filter((g) => g.itens.length);
}
