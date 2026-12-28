/** O que o servidor manda para a tela de gestão. O PHP monta com `App\Support\Telas\TelaDeGestao`. */
export type Valor = string | number | boolean | null;
export interface Opcao { valor: string; rotulo: string }
export interface Campo {
  nome: string;
  rotulo: string;
  tipo: 'texto' | 'texto_longo' | 'inteiro' | 'moeda' | 'percentual' | 'data' | 'hora' | 'data_hora' | 'opcao' | 'sim_nao' | 'busca' | 'arquivo' | 'varios';
  obrigatorio?: boolean;
  padrao?: Valor | string[];
  ajuda?: string;
  opcoes?: Opcao[];
  busca?: string;
  aceita?: string;
  /** Endereço (com `{id}`) de onde o campo vem preenchido quando o formulário abre. */
  carrega?: string;
}
export interface Acao {
  chave: string;
  rotulo: string;
  url: string;
  metodo?: 'post' | 'put' | 'patch' | 'delete' | 'abrir' | 'baixar';
  campos?: Campo[];
  confirmar?: string;
  perigo?: boolean;
}
export type Celula = Valor | { texto: string; tom?: Tom; href?: string };
export type Tom = 'neutral' | 'success' | 'warning' | 'danger' | 'info';
export interface Coluna { campo: string; rotulo: string; tipo?: 'texto' | 'moeda' | 'data' | 'data_hora' | 'numero' | 'selo' | 'percentual' }
export type Linha = Record<string, Celula> & { id: number | string };
export type LinhaComAcoes = Linha & { _acoes?: string[] };
export interface Paginacao { pagina: number; paginas: number; total: number; parametro: string }
export type Bloco =
  | { tipo: 'numeros'; titulo?: string; itens: { rotulo: string; valor: Valor; formato?: Coluna['tipo']; dica?: string; tom?: Tom }[] }
  | { tipo: 'tabela'; id: string; titulo: string; ajuda?: string; colunas: Coluna[]; linhas: LinhaComAcoes[]; acoes?: Acao[]; novo?: Acao; vazio: string; paginacao?: Paginacao | null; baixar?: { rotulo: string; href: string } }
  | { tipo: 'filtros'; campos: Campo[]; valores: Record<string, Valor> }
  | { tipo: 'formulario'; titulo: string; ajuda?: string; acao: Acao }
  | { tipo: 'quadro'; id: string; colunas: { titulo: string; total: number; cartoes: { id: number; titulo: string; texto?: string; href: string; selo?: { texto: string; tom: Tom } | null }[] }[]; acao?: Acao | null }
  | { tipo: 'texto'; titulo: string; texto: string; copiar?: boolean; link?: { rotulo: string; href: string } | null; tom?: Tom | null; novo?: boolean };
export interface Tela {
  titulo: string;
  descricao?: string;
  abas?: { rotulo: string; href: string; ativa: boolean }[];
  voltar?: { rotulo: string; href: string } | null;
  acoes?: Acao[];
  blocos: Bloco[];
}
