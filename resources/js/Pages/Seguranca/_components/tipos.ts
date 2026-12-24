export interface Horario { dias: number[]; de: string; ate: string }
export interface Regras {
  segundo_fator: 'livre' | 'todos' | 'funcoes';
  segundo_fator_funcoes: number[];
  horario: Horario | null;
  redes: string[];
  senha_minimo: number;
  senha_validade_dias: number;
  senha_sem_repetir: number;
  sem_uso_dias: number;
  suporte_pede_sim: boolean;
  suporte_liberado_ate: string | null;
}
export interface Funcao { id: number; nome: string }
export interface Pessoa { id: number; nome: string; usuario: string | null; ativo: boolean; valido_ate: string | null; segundo_fator: boolean; parada: boolean }
export interface Conexao { id: string; user_id: number; pessoa: string; canal: string; nome: string | null; ip: string | null; entrou_em: string | null; visto_em: string | null; atual: boolean }
export interface Entrada { id: number; created_at: string; usuario: string | null; resultado: string; canal: string; ip: string | null; aparelho: string | null; first_name: string | null; last_name: string | null }
export interface Pagina<T> { data: T[]; current_page: number; last_page: number; total: number; prev_page_url: string | null; next_page_url: string | null }
export interface Alerta { tipo: string; texto: string; quando: string }
export interface Conferencia { nota: number; itens: { chave: string; titulo: string; ok: boolean; detalhe: string }[] }
export interface Resposta { success?: boolean; msg?: string; message?: string }

export async function enviar<T extends Resposta>(url: string, metodo: 'POST' | 'PUT' | 'DELETE', corpo?: unknown): Promise<T> {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
  try {
    const r = await fetch(url, {
      method: metodo,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: corpo === undefined ? undefined : JSON.stringify(corpo),
    });
    const j = (await r.json().catch(() => ({}))) as T;
    return r.ok ? j : { ...j, success: false, msg: j.msg ?? j.message ?? 'Não foi possível salvar agora. Tente de novo.' };
  } catch {
    return { success: false, msg: 'Sem conexão. Tente de novo.' } as T;
  }
}

export const quando = (v: string | null) =>
  v ? new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(v.replace(' ', 'T'))) : '';

export interface Permissao { nome: string; titulo: string; rotulo: string }
export interface PessoaPode { id: number; nome: string; funcoes: string[]; tudo: boolean; lojas: string; grupos: { titulo: string; itens: string[] }[] }
export interface QuemPode { id: number; nome: string; por: string }
export interface EntradaDoSuporte { id: number; quando: string | null; quem: string; o_que: string; como: string | null; motivo: string | null }
export interface Suporte { fechado: boolean; entradas: EntradaDoSuporte[] }
export interface Copia { id: string; situacao: 'fazendo' | 'pronta' | 'vencida' | 'falhou'; quando: string; quem: string; tamanho: number | null; vence_em: string | null }
