// @ts-check
/**
 * indice-de-citacao.mjs: "este id aparece neste corpus?", com a MESMA resposta de
 * `corpus.includes(id)` e sem reler o corpus inteiro a cada id.
 *
 * O casos-gate perguntava isso para milhares de UCs contra dezenas de MB de testes: 56 dos
 * 63 s de CPU do guard (perfil de 2026-12-24), duas vezes por run.
 *
 * Por que a resposta é igual: um id só com [A-Za-z0-9_-] que aparece no corpus está sempre
 * DENTRO de uma sequência máxima desses caracteres. Basta procurar nas sequências distintas.
 * Id com outro caractere cai no `includes` do corpus original.
 */

const SO_TOKEN = /^[A-Za-z0-9_-]+$/;

/**
 * @param {string} corpus
 * @returns {(id: string) => boolean} equivalente a `(id) => corpus.includes(id)`
 */
export function indiceDeCitacao(corpus) {
  const tokens = new Set(corpus.match(/[A-Za-z0-9_-]+/g) ?? []);
  /** @type {Map<string, string>} prefixo até o 1º hífen → tokens que contêm esse prefixo + hífen */
  const porPrefixo = new Map();
  const comHifen = [...tokens].filter((t) => t.includes('-')).join('\n');
  return (id) => {
    if (!SO_TOKEN.test(id)) return corpus.includes(id);
    if (tokens.has(id)) return true;
    const h = id.indexOf('-');
    if (h < 0) return [...tokens].some((t) => t.includes(id));
    // O id pode ser pedaço de um token maior (UC-X-01 dentro de UC-X-010): só nos que têm o prefixo.
    const pre = id.slice(0, h + 1);
    let alvo = porPrefixo.get(pre);
    if (alvo === undefined) {
      alvo = comHifen.split('\n').filter((t) => t.includes(pre)).join('\n');
      porPrefixo.set(pre, alvo);
    }
    return alvo.includes(id);
  };
}
