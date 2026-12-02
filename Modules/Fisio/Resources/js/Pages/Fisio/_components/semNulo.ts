// Texto que a IA às vezes devolve no lugar do null do JSON (UC-FER-22, exames-e-receitas.casos.md).
// O servidor já limpa ao gravar (TranscricaoDocumentos::VAZIOS); isto cobre o que foi gravado antes
// da correção — a tela nunca mostra "null".
const VAZIOS = new Set(['null', 'none', 'nil', 'undefined', 'n/a', 'n.a.', 'na', '-', '--', '—', '–', '?']);

export function semNulo(v: string | null | undefined): string {
  const s = (v ?? '').trim();
  return VAZIOS.has(s.toLowerCase()) ? '' : s;
}
