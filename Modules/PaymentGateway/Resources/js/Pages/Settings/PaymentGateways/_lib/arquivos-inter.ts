// Textos e contas da tela guiada "Arquivos do Inter" (UC-PGCNAB-22..24).
// Contrato: Modules/PaymentGateway/Services/Cnab/Inter/InterPassoDoDia.php :: resumo().
import type { Previa, PreviaLinha } from '../_components/PreviaRetornoCnab';

export type Passo = 'enviar' | 'confirmar' | 'pagamentos' | 'corrigir' | 'em_dia' | 'vazio';
/** Os três passos que a pessoa vê; os outros valores de `Passo` são situações, não passos. */
export type PassoVisivel = 'enviar' | 'confirmar' | 'pagamentos';

export interface Soma { boletos: number; total_centavos: number }

export interface Recusado {
  cobranca_id: number;
  contato_id: number | null;
  cliente: string | null;
  valor_centavos: number;
  motivo: string;
}

export interface PassosInter {
  conta_id: number;
  passo: Passo;
  enviar: Soma & { baixas: number; vencidos: number };
  confirmar: Soma;
  pagamentos: Soma;
  recusados: { total: number; total_centavos: number; itens: Recusado[] };
  falta_retorno: boolean;
  retorno_de_hoje: boolean;
  ultimo_retorno: { em: string; qtd_paga: number; qtd_registrada: number } | null;
  aplicando: boolean;
  reemissao_automatica: boolean;
}

/** O que espera ir ao banco e os arquivos já gerados (InterLoteRemessa: aguardando + arquivos). */
export interface RemessaInter {
  boletos: number;
  baixas: number;
  total_centavos: number;
  vencidos: number;
  arquivos: { nome: string; gerado_em: string }[];
}

const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
export const dinheiro = (centavos: number): string => moeda.format(centavos / 100);

export const qtd = (n: number, um: string, varios: string): string => `${n} ${n === 1 ? um : varios}`;

/** "2027-01-07" → "Quinta-feira, 7 de janeiro" (a data do servidor, sem passar por fuso). */
export function diaPorExtenso(iso: string): string {
  const [a, m, d] = iso.split('-').map(Number);
  const texto = new Date(a!, m! - 1, d!).toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
  return texto.charAt(0).toUpperCase() + texto.slice(1);
}

/** "hoje, 8h21" · "ontem, 8h40" · "05/01, 8h12", contado a partir da data do servidor. */
export function quando(iso: string, hoje: string): string {
  const t = new Date(iso);
  const [a, m, d] = hoje.split('-').map(Number);
  const dias = Math.round((new Date(a!, m! - 1, d!).getTime() - new Date(t.getFullYear(), t.getMonth(), t.getDate()).getTime()) / 86_400_000);
  const hora = `${t.getHours()}h${String(t.getMinutes()).padStart(2, '0')}`;
  const dia = dias === 0 ? 'hoje' : dias === 1 ? 'ontem' : t.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
  return `${dia}, ${hora}`;
}

/** O passo que a tela abre: sem pendência, mostra os pagamentos. */
export function passoInicial(p: Passo): PassoVisivel {
  return p === 'enviar' || p === 'confirmar' ? p : 'pagamentos';
}

/** Uma frase com o que o arquivo traz, na ordem do que mais importa. */
export function tituloDaPrevia({ totais: t }: Previa): string {
  const recusados = t.recusada ?? 0;
  const partes: string[] = [];
  if (t.paga > 0) partes.push(qtd(t.paga, 'pagamento', 'pagamentos'));
  if (t.registrada > 0) partes.push(qtd(t.registrada, 'boleto confirmado', 'boletos confirmados'));
  if (recusados > 0) partes.push(qtd(recusados, 'recusado', 'recusados'));
  if (t.cancelada > 0) partes.push(qtd(t.cancelada, 'cancelado', 'cancelados'));
  if (partes.length === 0) return 'Este arquivo não muda nenhum boleto';
  return partes.length === 1 ? partes[0]! : `${partes.slice(0, -1).join(', ')} e ${partes[partes.length - 1]}`;
}

/** Confirmado e sem problema: entra na conta, não precisa de linha própria. */
const semSurpresa = (l: PreviaLinha) => (l.acao === 'registrada' && !l.vencida) || l.acao === 'sem_mudanca';

/** Primeiro o que pede atenção, depois os pagamentos; o que veio certo fica junto no fim. */
export function separarLinhas(linhas: PreviaLinha[]): { conferir: PreviaLinha[]; certas: PreviaLinha[] } {
  const peso = (l: PreviaLinha) => (l.acao === 'recusada' || l.acao === 'erro' ? 0 : l.acao === 'sem_match' || l.valor_divergente || l.vencida ? 1 : 2);
  return {
    conferir: linhas.filter((l) => !semSurpresa(l)).sort((a, b) => peso(a) - peso(b)),
    certas: linhas.filter(semSurpresa),
  };
}
