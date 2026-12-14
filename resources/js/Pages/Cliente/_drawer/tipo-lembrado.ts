// UC-CIDX-41 — "Novo cliente" abre no último tipo (PF/PJ) que o usuário escolheu, por navegador.
// UC-CIDX-48 — sem histórico (ou localStorage indisponível) o cadastro novo abre em PF: cliente de
// balcão é CPF (atrito T5 da medição por tarefa, 2026-12-14; pedido [W]). Desvio consciente do
// protótipo `cliente-drawer760.jsx`, que abre em PJ. Cadastro existente sem tipo segue PJ.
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

/**
 * Tipo com que a aba abre: o do cadastro; no cadastro novo, o lembrado ou PF; no existente sem
 * tipo, PJ.
 */
export function tipoInicial(contact: { name?: string | null; tipo?: TipoPessoa | null }): TipoPessoa {
  if (contact.tipo) return contact.tipo;
  return ehCadastroNovo(contact) ? (lerTipoLembrado() ?? 'PF') : 'PJ';
}
