import type { Opcao } from '../../_components/vendasUtil';

export interface EtapaDoFunil { id: string; rotulo: string; chance?: number; probabilidade: number; prazo_dias: number; obrigatorios: string[]; terminal: boolean }
export interface Funil { id: number | null; nome: string; uso: string; etapas: EtapaDoFunil[] }
export interface Preco { id: number; nome: string; tipo: 'mensal' | 'unico'; preco: number; horas: number | null }
export interface TarefaDoModelo { chave: string; fase: string; titulo: string; de_quem: string; dias: number; depende_de: string | null }
export interface Modelo { id: number | null; nome: string; ramo: string; tarefas: TarefaDoModelo[] }
export interface Lote { id: number; tipo: string; origem: string; situacao: string; linhas: number; lidas: number; entraram: number; pulados: Array<{ linha: number; motivo: string }>; quantos_pulados: number; quando: string; quem: string | null }
export interface Ajustes {
  rodizio: { quem: Array<{ user_id: number; ramos: string[]; regioes: string[]; portes: string[] }> };
  retorno: { horas: number; abre: string; fecha: string; dias: number[] };
  equipes: { equipes: Array<{ nome: string; gerente_id: number; membros: number[] }> };
  metas: { meses: Record<string, Record<string, number>> | [] };
  desconto: { limite: number; limite_2: number; aprovadores_2: number[] };
  regras: { regras: Array<{ quando: string; etapa: string; fazer: string; titulo: string; dias: number }> };
  comissao: { pct: number };
  capacidade: { por_mes: number; custo_hora: number; suporte_id: number | null };
  migracao: { por_semana: number; parada: boolean; motivo: string | null };
  trilhas: { trilhas: Array<{ funcao: string; aulas: Array<{ titulo: string; ajuda: string | null; perguntas?: Array<{ pergunta: string; resposta: string }> }> }> };
  mensagens: { por_etapa: Record<string, string> | [] };
  roteiros: { ramos: Array<{ ramo: string; mostrar: string[]; nao_prometer: string[] }> };
  perguntas: { ramos: Array<{ ramo: string; perguntas: Array<{ chave: string; texto: string }> }> };
}
export interface Formulario { id: number; nome: string; owner_user_id: number; obrigado_url: string | null; ativo: boolean; endereco: string }
export interface PropsDosAjustes {
  funcoes: Array<{ recurso: string; nome: string; efeito: string; ligado: boolean }>; funis: Funil[]; campos: Record<string, string>; usos: Record<string, string>; ajustes: Ajustes; tabela: Preco[];
  modelos: Modelo[]; ramos: Record<string, string>; equipe: Opcao[]; quando: Record<string, string>; fazer: Record<string, string>; formularios?: Formulario[]; lotes: Lote[]; colunas: Record<string, string[]>; mes: string;
}
