// UC-CIDX-41 — "Novo cliente" abre no último tipo (PF/PJ) que o usuário escolheu, por navegador.
// Sem histórico (ou localStorage indisponível) continua PJ, como no protótipo `cliente-drawer760.jsx`.
export const TIPO_LEMBRADO_KEY = 'oimpresso.cliente.ultimoTipo';

export type TipoPessoa = 'PF' | 'PJ';

export function lerTipoLembrado(): TipoPessoa | null {
  try {
    const v = window.localStorage.getItem(TIPO_LEMBRADO_KEY);
    return v === 'PF' || v === 'PJ' ? v : null;
  } catch {
    return null;
  }
}

export function lembrarTipo(tipo: TipoPessoa): void {
  try {
    window.localStorage.setItem(TIPO_LEMBRADO_KEY, tipo);
  } catch {
    /* localStorage indisponível — segue sem lembrar */
  }
}

/** Cadastro recém-criado pelo "Novo cliente": `POST /cliente/draft` grava `name` vazio e sem tipo. */
export function ehCadastroNovo(contact: { name?: string | null; tipo?: TipoPessoa | null }): boolean {
  return contact.tipo == null && (contact.name ?? '') === '';
}

/** Tipo com que a aba abre: o do cadastro; sem ele, o lembrado (só no cadastro novo); senão PJ. */
export function tipoInicial(contact: { name?: string | null; tipo?: TipoPessoa | null }): TipoPessoa {
  if (contact.tipo) return contact.tipo;
  return (ehCadastroNovo(contact) ? lerTipoLembrado() : null) ?? 'PJ';
}
