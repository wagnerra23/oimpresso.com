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

// Link para um cartão (?cartao=ID) abre Tarefas. Senão vale a última escolha; sem escolha, só a
// conversa: a decisão chega nela, como no protótipo.
export function ladoInicial(ehDono: boolean, comArtefatos = ehDono): Lado | null {
  if (typeof window === 'undefined') return null;
  if (ehDono && new URLSearchParams(window.location.search).has('cartao')) return 'tarefas';
  // O anel de uso do menu leva a Ajustes › Plano (UC-SB-24), também no celular.
  if (new URLSearchParams(window.location.search).has('ajustes')) return 'ajustes';
  if (window.innerWidth <= 1180) return null;
  const guardado = GUARDA.getItem(CHAVE_LADO);
  if (guardado === '') return null;
  if (guardado === 'artefatos') return comArtefatos ? 'artefatos' : null;
  if (guardado && LADOS.includes(guardado) && (guardado !== 'tarefas' || ehDono)) return guardado as Lado;
  return null;
}

export function guardarLado(lado: Lado | null) {
  GUARDA.setItem(CHAVE_LADO, lado ?? '');
}
