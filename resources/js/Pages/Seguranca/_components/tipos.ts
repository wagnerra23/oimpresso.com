export interface Horario { dias: number[]; de: string; ate: string }
export interface Regras {
  segundo_fator: 'livre' | 'todos' | 'funcoes';
  segundo_fator_funcoes: number[];
  campos_escondidos: Record<string, number[]> | [];
  horario: Horario | null;
  redes: string[];
  senha_minimo: number;
  senha_validade_dias: number;
  senha_sem_repetir: number;
  sem_uso_dias: number;
  suporte_pede_sim: boolean;
  suporte_liberado_ate: string | null;
  conferir_leituras: boolean;
  conferir_loja: boolean;
  conferir_jana: boolean;
  relatorios_so_as_proprias: boolean;
  varias_empresas: boolean;
  conferir_funcao_de_terceiros: boolean;
  separar_tarefas: boolean;
  encerrar_outros_ao_trocar_senha: boolean;
  avisar_lugar_novo: boolean;
  copia_dos_dados: boolean;
  pedir_senha_de_novo: boolean;
  auditar_leitura: boolean;
  contar_uso: boolean;
  proprio_limite: boolean;
  senha_em_todo_cadastro: boolean;
  menu_segue_permissao: boolean;
}
export interface Funcao { id: number; nome: string }
export interface Pessoa { id: number; nome: string; usuario: string | null; ativo: boolean; valido_ate: string | null; segundo_fator: boolean; parada: boolean }
export interface Conexao { id: string; user_id: number; pessoa: string; canal: string; nome: string | null; ip: string | null; entrou_em: string | null; visto_em: string | null; atual: boolean }
export interface Entrada { id: number; created_at: string; usuario: string | null; resultado: string; canal: string; ip: string | null; aparelho: string | null; first_name: string | null; last_name: string | null }
export interface Alerta { tipo: string; texto: string; quando: string }
export interface Conferencia { nota: number; itens: { chave: string; titulo: string; ok: boolean; detalhe: string }[] }
export type QuemMudaria = Record<'conferir_leituras' | 'conferir_loja' | 'conferir_jana' | 'relatorios_so_as_proprias' | 'conferir_funcao_de_terceiros', { pessoa: string; muda: string }[]>;
export interface Resposta { success?: boolean; msg?: string; message?: string; confirmar?: string }

export async function enviar<T extends Resposta>(url: string, metodo: 'GET' | 'POST' | 'PUT' | 'DELETE', corpo?: unknown): Promise<T> {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
  try {
    const r = await fetch(url, {
      method: metodo,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: corpo === undefined ? undefined : JSON.stringify(corpo),
    });
    const j = (await r.json().catch(() => ({}))) as T;
    if (r.status === 423 && j.confirmar) { window.location.assign(j.confirmar); }
    return r.ok ? j : { ...j, success: false, msg: j.msg ?? j.message ?? 'Não foi possível salvar agora. Tente de novo.' };
  } catch {
    return { success: false, msg: 'Sem conexão. Tente de novo.' } as T;
  }
}

export interface Permissao { nome: string; titulo: string; rotulo: string }
export interface PessoaPode { id: number; nome: string; funcoes: string[]; tudo: boolean; lojas: string; grupos: { titulo: string; itens: string[] }[] }
export interface QuemPode { id: number; nome: string; por: string }
export interface EntradaDoSuporte { id: number; quando: string | null; quem: string; o_que: string; como: string | null; motivo: string | null }
export interface Suporte { fechado: boolean; entradas: EntradaDoSuporte[] }
export interface Copia { id: string; situacao: 'fazendo' | 'pronta' | 'vencida' | 'falhou'; quando: string; quem: string; tamanho: number | null; vence_em: string | null }

export type Decisao = 'manter' | 'mudar' | 'retirar';
export interface ItemDaRevisao { id: number; nome: string; usuario: string | null; funcoes: string; ultima: string | null; decisao: Decisao | null; nota: string | null }
export interface Governanca {
  revisao: { aberta: { id: number; desde: string; itens: ItemDaRevisao[] } | null; fechadas: { id: number; quando: string; quem: string; pessoas: number; integra: boolean }[]; vencida: boolean };
  conflitos: { id: number; pessoa: string; funcoes: string; riscos: string[] }[];
  uso: { desde: string | null; pronto: boolean; funcoes: { id: number; nome: string; pessoas: number; sobra: { area: string; permissoes: number }[] }[] };
}
export interface Substituto { id: number; pessoa: string; titular: string; ate: string; sem?: string[] }
export interface Excluido { tipo: string; rotulo: string; id: number; nome: string; quando: string; quem: string | null }
export interface Leitura { id: number; quando: string; quem: string; o_que: string; nome: string }
export type Agir = (url: string, metodo: 'POST' | 'PUT' | 'DELETE', corpo: unknown, so: string[]) => Promise<void>;
