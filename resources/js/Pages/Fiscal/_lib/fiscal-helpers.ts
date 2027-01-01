// fiscal-helpers.ts — utilitários do módulo Fiscal
// Port do design fiscal-page.jsx §1 HELPERS (R#1 KB-9.75)

export const brl = (n: number | null | undefined): string =>
  (n ?? 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

/** 3 → "3%", 2.79 → "2,79%". O número já é o percentual. */
export const percentual = (n: number | null | undefined): string =>
  `${(n ?? 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%`;

export const truncKey = (k: string | null | undefined): string =>
  k ? `${k.slice(0, 4)}…${k.slice(-6)}` : '—';

export const formatDoc = (
  cnpj: string | null | undefined,
  cpf: string | null | undefined,
): string => cnpj || cpf || '—';

/**
 * Junta pedaços de uma célula com ` · `, descartando os que não existem.
 *
 * Sem isto, dois fallbacks individualmente CORRETOS somam um terceiro errado: o Controller manda
 * `dest: '—'` quando não há destinatário e o `formatDoc` devolve `'—'` quando não há documento,
 * e a linha renderizava **`— · —`** — um separador entre dois nadas. Visto em produção biz=1,
 * onde as notas rejeitadas não chegaram a ter destinatário gravado.
 *
 * Trata `'—'` como ausência de propósito: é o que os dois produtores usam para dizer "vazio".
 */
export const juntarInfo = (...partes: Array<string | null | undefined>): string => {
  const uteis = partes
    .map((p) => (p ?? '').trim())
    .filter((p) => p !== '' && p !== '—');

  return uteis.length ? uteis.join(' · ') : '—';
};

export type Urgency = 'ok' | 'warn' | 'crit';

export interface CancelWindow {
  h: number;
  m: number;
  urgency: Urgency;
}
export interface CCeWindow {
  d: number;
  urgency: Urgency;
}

export interface NotaForPrazo {
  emittedAtIso?: string | null;
  modelo: number;
  status: string;
  /** Minutos que a SEFAZ do estado aceita (`NfeEmissao::prazoDeCancelamento`), mandados pelo servidor. */
  prazoMinutos?: number | null;
}

/**
 * Quanto falta para o prazo de cancelar acabar. O prazo é do estado e do modelo e vem do servidor; sem ele
 * vale o menor: 30 minutos na NFC-e e 24 horas na NF-e. Nunca prometer mais do que a SEFAZ aceita.
 */
export function prazoCancel(nota: NotaForPrazo, nowMs: number = Date.now()): CancelWindow | null {
  if (!nota?.emittedAtIso) return null;
  if (![55, 65].includes(nota.modelo)) return null;
  if (nota.status !== 'autorizada') return null;

  const emitTs = new Date(nota.emittedAtIso).getTime();
  const prazo = nota.prazoMinutos ?? (nota.modelo === 65 ? 30 : 24 * 60);
  const deadline = emitTs + prazo * 6e4;
  const msLeft = deadline - nowMs;
  if (msLeft <= 0) return null;

  const h = Math.floor(msLeft / 36e5);
  const m = Math.floor((msLeft % 36e5) / 6e4);
  const urgency: Urgency = h < 6 ? 'crit' : h < 12 ? 'warn' : 'ok';
  return { h, m, urgency };
}

/** "6d", "5h" ou "20min": o que cabe na pílula da lista. */
export function restaCurto(w: CancelWindow): string {
  if (w.h >= 48) return `${Math.floor(w.h / 24)}d`;
  return w.h > 0 ? `${w.h}h` : `${w.m}min`;
}

/**
 * Janela de Carta de Correção Eletrônica (CC-e) — 30d da emissão.
 * RICMS SP Art. 19 §1 — vale pra NF-e modelo 55.
 */
export function prazoCCe(nota: NotaForPrazo, nowMs: number = Date.now()): CCeWindow | null {
  if (!nota?.emittedAtIso || nota.status !== 'autorizada') return null;

  const emitTs = new Date(nota.emittedAtIso).getTime();
  const deadline = emitTs + 30 * 24 * 36e5;
  const dLeft = Math.floor((deadline - nowMs) / (24 * 36e5));
  if (dLeft <= 0) return null;

  const urgency: Urgency = dLeft < 3 ? 'crit' : dLeft < 7 ? 'warn' : 'ok';
  return { d: dLeft, urgency };
}

/**
 * SEFAZ status tone — derivado do código cstat retornado pelo webservice.
 * Espelha fiscal-data.jsx SEFAZ_CODES; Controller já passa via prop sefazCodes.
 */
export type SefazTone = 'ok' | 'warn' | 'bad';

export interface SefazCodeMeta {
  tone: SefazTone;
  label: string;
  hint: string;
}

export type SefazCodesMap = Record<number, SefazCodeMeta>;

/**
 * Rótulo PT-BR do status de DOMÍNIO da emissão (`nfe_emissoes.status`).
 *
 * É o piso da pílula: existe para toda nota, inclusive as que nunca receberam `cstat` porque a
 * transmissão falhou antes da SEFAZ responder — em produção biz=1 são 3 de 9 (id 235/238/240,
 * `status='inutilizada'`, `cstat` NULL). Sem ele a tela mostrava "Status", que não é rótulo: era
 * o fallback vazando para o usuário.
 *
 * Vocabulário do ENUM da migration `nfe_emissoes.status` (NfeBrasil), incluindo `enviando` e
 * `erro_envio` acrescentados em 2026_05_10_120000.
 */
const STATUS_DOMINIO: Record<string, string> = {
  pendente: 'Pendente na SEFAZ',
  enviando: 'Enviando',
  autorizada: 'Autorizada',
  rejeitada: 'Rejeitada',
  denegada: 'Denegada',
  cancelada: 'Cancelada',
  inutilizada: 'Inutilizada',
  erro_envio: 'Erro no envio',
};

const TOM_DOMINIO: Record<string, SefazTone> = {
  pendente: 'warn',
  enviando: 'warn',
  autorizada: 'ok',
  rejeitada: 'bad',
  denegada: 'bad',
  // Vermelha como no protótipo (`fxTone`, fiscal-page.jsx): a nota não vale mais.
  cancelada: 'bad',
  inutilizada: 'warn',
  erro_envio: 'bad',
};

/**
 * Situações em que a SEFAZ não aceitou a nota e alguém precisa agir: motivo em vermelho, "ação" na
 * lista, "Jana sugere" e Retransmitir na gaveta. O mesmo conjunto que o servidor conta em "requerem
 * ação" (`NfeCockpitController::STATUS_REQUER_ACAO`).
 */
const NOTA_RECUSADA = ['rejeitada', 'denegada', 'erro_envio'];

export const notaRecusada = (status: string): boolean => NOTA_RECUSADA.includes(status);

/**
 * Situações finais: o `cstat` gravado é o de antes delas e não descreve mais a nota. Cancelar só troca
 * o `status` (o `cstat` segue 100) e inutilizar também (segue o da recusa), então pelo código a
 * cancelada sairia "Autorizado o uso da NF-e" e a inutilizada, a recusa antiga.
 */
const SITUACAO_FINAL = ['cancelada', 'inutilizada'];

export const situacaoFinal = (status: string): boolean => SITUACAO_FINAL.includes(status);

export interface NotaParaPilula {
  cstat: number;
  status: string;
  motivo?: string | null;
  /** Só na `inutilizada`: false = trocada por outra nota, sem inutilização registrada na SEFAZ. */
  inutilizadaNaSefaz?: boolean | null;
}

/**
 * Resolve a pílula SEFAZ de uma nota. NUNCA devolve rótulo vazio ou genérico.
 *
 * Nota cancelada ou inutilizada mostra a própria situação, seja qual for o `cstat` (`situacaoFinal`).
 * O status `inutilizada` cobre dois casos: o número inutilizado na SEFAZ e a nota que só foi trocada por
 * outra na retransmissão. O segundo aparece como "Substituída", porque o número segue em aberto lá.
 *
 * Nas demais, a ordem vai da mais específica para a mais geral:
 *  1. `cstat` traduzido pela tabela oficial da SEFAZ (prop `sefazCodes`, servida pelo backend);
 *  2. `cstat` presente mas fora da tabela — mostra o status de domínio e mantém o número visível,
 *     para o operador poder buscar o código sem que a tela finja saber o que ele significa;
 *  3. sem `cstat` — só o status de domínio.
 *
 * O `hint` (tooltip) prefere sempre o `motivo` gravado na própria nota: é o texto que a SEFAZ
 * respondeu para AQUELA emissão, com o item citado (ex.: "Informado NCM inexistente [nItem:1]").
 */
/**
 * O motivo da SEFAZ, só quando diz algo além do selo (UC-FNFE-96). "Rejeicao: NFC-e com formato de
 * DANFE invalido" ao lado do selo "NFC-e com formato de DANFE inválido" é a mesma frase duas vezes;
 * "Informado NCM inexistente [nItem:1]" diz qual item é, e continua.
 */
export function motivoAlemDoSelo(selo: string, motivo: string | null | undefined): string | null {
  const texto = motivo?.trim();
  if (!texto) return null;
  const chave = (t: string) =>
    t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
      .replace(/^rejeicao\s*:?\s*/, '').replace(/[\s.]+$/, '').trim();
  return chave(texto) === chave(selo) ? null : texto;
}

export function sefazPill(nota: NotaParaPilula, mapa: SefazCodesMap): SefazCodeMeta {
  if (situacaoFinal(nota.status)) {
    const resposta = nota.motivo?.trim();
    const antes = resposta ? ` Antes disso, a SEFAZ respondeu: ${resposta}` : '';
    if (nota.status === 'inutilizada' && nota.inutilizadaNaSefaz === false) {
      return {
        tone: 'warn',
        label: 'Substituída',
        hint: `Esta nota foi trocada por outra, com número novo. O sistema não tem registro da inutilização deste número na SEFAZ: confira com o contador.${antes}`,
      };
    }
    return {
      tone: TOM_DOMINIO[nota.status] ?? 'warn',
      label: STATUS_DOMINIO[nota.status] ?? nota.status,
      hint: nota.status === 'cancelada'
        ? 'Nota cancelada: não vale mais.'
        : `Este número não será mais usado.${antes}`,
    };
  }

  const oficial = nota.cstat > 0 ? mapa[nota.cstat] : undefined;
  const hint = nota.motivo?.trim() || oficial?.hint || '';

  if (oficial) {
    return { tone: oficial.tone, label: oficial.label, hint };
  }

  const label = STATUS_DOMINIO[nota.status] ?? 'Status desconhecido';
  const tone = TOM_DOMINIO[nota.status] ?? 'warn';

  return {
    tone,
    label: nota.cstat > 0 ? `${label} · código ${nota.cstat} não catalogado` : label,
    hint,
  };
}
