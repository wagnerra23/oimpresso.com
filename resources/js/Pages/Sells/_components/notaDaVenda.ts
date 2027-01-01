// Emitir as notas de uma venda, do mesmo jeito em toda janela de Vendas: a rota, a leitura da resposta e o que dizer.
// Quem decide valor, código, ISS e o que é mercadoria ou serviço é o servidor; aqui nada é calculado.
import type { Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';

export interface ResultadoDaNota {
  situacao: 'autorizada' | 'enviada' | 'sem_resposta' | 'recusada';
  texto: string;
  acao?: Acao | null;
}

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const cabecalho = () => ({ 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' });

/* eslint-disable @typescript-eslint/no-explicit-any */
async function enviar(url: string, corpo: Record<string, unknown>): Promise<{ status: number; json: any } | null> {
  try {
    const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: cabecalho(), body: JSON.stringify(corpo) });
    return { status: r.status, json: await r.json().catch(() => ({})) };
  } catch {
    return null;
  }
}

const LIMITE = 'Muitas notas em um minuto. Espere um pouco e emita esta de novo.';
const VER_NOTAS: Acao = { label: 'Ver as notas', url: '/fiscal/nfe' };
const VER_NFSE: Acao = { label: 'Ver as notas de serviço', url: '/fiscal/nfse' };

export async function emitirNfe(venda: number, corpo: Record<string, unknown> = {}): Promise<ResultadoDaNota> {
  const r = await enviar(`/nfe-brasil/transactions/${venda}/emitir`, { modelo: '55', ...corpo });
  if (!r) return { situacao: 'sem_resposta', texto: 'Sem conexão. Confira em Notas Fiscais se a nota saiu antes de emitir de novo.', acao: VER_NOTAS };
  if (r.status === 429) return { situacao: 'recusada', texto: LIMITE };
  const em = r.json?.emissao;
  if (r.status < 400 && em?.status === 'autorizada') return { situacao: 'autorizada', texto: em.numero ? `NF-e ${em.numero}` : `nota ${em.id}` };
  if (r.status < 400 && ['pendente', 'enviando', 'contingencia'].includes(em?.status)) {
    return { situacao: 'sem_resposta', texto: 'Enviada, sem resposta da SEFAZ ainda. Acompanhe em Notas Fiscais antes de emitir de novo.', acao: VER_NOTAS };
  }
  if (em?.explicacao) return { situacao: 'recusada', texto: `${em.explicacao.titulo}. ${em.explicacao.passo}`.replace('..', '.'), acao: em.explicacao.acao };
  return { situacao: 'recusada', texto: em?.motivo || r.json?.message || 'A nota não foi autorizada.', acao: r.json?.acao };
}

export async function emitirNfse(venda: number, corpo: Record<string, unknown> = {}): Promise<ResultadoDaNota> {
  const r = await enviar(`/nfse/transactions/${venda}/emitir`, corpo);
  if (!r) return { situacao: 'sem_resposta', texto: 'A resposta não chegou. Confira em Fiscal, NFS-e, antes de emitir de novo.', acao: VER_NFSE };
  if (r.status === 429) return { situacao: 'recusada', texto: LIMITE };
  if (r.status === 403) return { situacao: 'recusada', texto: 'Você não tem permissão para emitir NFS-e.' };
  if (r.status < 400) {
    const n = Number(r.json?.notas) || 1;
    return { situacao: 'enviada', texto: n > 1 ? `${n} NFS-e enviadas, uma por código de serviço` : 'NFS-e enviada', acao: VER_NFSE };
  }
  // Já existir nota não é problema: a venda já está com a NFS-e.
  if (r.json?.error === 'nfse_ja_existe') return { situacao: 'enviada', texto: 'NFS-e já enviada antes', acao: VER_NFSE };
  return { situacao: 'recusada', texto: r.json?.message || 'Não foi possível emitir a NFS-e.', acao: r.json?.acao };
}

/**
 * A nota certa para a venda: NF-e, NFS-e ou as duas. A separação vem do servidor; sem ela (quem não emite NFS-e, ou venda
 * que não se separa), vai a NF-e, como sempre foi. A NFS-e só sai depois de a NF-e ser aceita.
 */
export async function emitirNotasDaVenda(venda: number): Promise<ResultadoDaNota> {
  let sep: any = null;
  try {
    const r = await fetch(`/nfe-brasil/api/transactions/${venda}/separacao`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    sep = r.ok ? await r.json() : null;
  } catch {
    return { situacao: 'recusada', texto: 'Sem conexão. Nada foi enviado.' };
  }
  if (sep?.aviso_pendentes) return { situacao: 'recusada', texto: sep.aviso_pendentes.texto, acao: sep.aviso_pendentes.acao };
  const servico = (sep?.servico?.total ?? 0) > 0;
  if (!servico) return emitirNfe(venda);
  if (!sep.separavel) return emitirNfse(venda);

  const nfe = await emitirNfe(venda, { separada: true });
  if (nfe.situacao !== 'autorizada') return { ...nfe, texto: `${nfe.texto} A NFS-e não foi enviada.` };
  const nfse = await emitirNfse(venda, { separada: true });
  if (nfse.situacao !== 'enviada') return { ...nfse, texto: `${nfe.texto} autorizada, mas falta a NFS-e: ${nfse.texto}` };
  return { situacao: 'autorizada', texto: `${nfe.texto} autorizada e ${nfse.texto}` };
}
