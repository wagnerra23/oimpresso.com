// O que abre ao lado da conversa na tela única. Metas abre pela conversa e por Ajustes, não pela barra.
// Artefatos (UC-JUNICA-54) é só do dono, como Tarefas.

export type Lado = 'tarefas' | 'artefatos' | 'metas' | 'ajustes';

// A conversa e o painel só cabem lado a lado a partir daqui (medida do protótipo, no espaço da tela).
export const LARGURA_LADO_A_LADO = 680;

const CHAVE_LADO = 'oimpresso.jana.lado';
const LADOS: readonly string[] = ['tarefas', 'artefatos', 'metas', 'ajustes'];

// Navegador sem armazenamento (janela privada, bloqueio): vale só nesta visita.
export const GUARDA = {
  getItem(chave: string): string | null {
    try {
      return window.localStorage.getItem(chave);
    } catch {
      return null;
    }
  },
  setItem(chave: string, valor: string) {
    try {
      window.localStorage.setItem(chave, valor);
    } catch {
      // nada a fazer: segue sem guardar
    }
  },
};

// Link para um cartão (?cartao=ID) abre Tarefas. Endereço antigo que leva a uma parte (?lado=metas,
// etapa 8 do RUNBOOK-tela-unica) abre essa parte, se a pessoa pode vê-la. Senão vale a última
// escolha; sem escolha, só a conversa: a decisão chega nela, como no protótipo.
export function ladoInicial(ehDono: boolean, comArtefatos = ehDono): Lado | null {
  if (typeof window === 'undefined') return null;
  const busca = new URLSearchParams(window.location.search);
  if (ehDono && busca.has('cartao')) return 'tarefas';
  const pedido = busca.get('lado');
  if (pedido && podeVer(pedido, ehDono, comArtefatos)) return pedido as Lado;
  if (window.innerWidth <= 1180) return null;
  const guardado = GUARDA.getItem(CHAVE_LADO);
  if (guardado === '') return null;
  if (guardado === 'artefatos') return comArtefatos ? 'artefatos' : null;
  if (guardado && podeVer(guardado, ehDono, comArtefatos)) return guardado as Lado;
  return null;
}

// Tarefas é só do dono; Artefatos, de quem os recebe; Metas e Ajustes, de todos.
function podeVer(lado: string, ehDono: boolean, comArtefatos: boolean): boolean {
  if (!LADOS.includes(lado)) return false;
  if (lado === 'tarefas') return ehDono;
  if (lado === 'artefatos') return comArtefatos;
  return true;
}

export function guardarLado(lado: Lado | null) {
  GUARDA.setItem(CHAVE_LADO, lado ?? '');
}
