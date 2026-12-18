// "Mandar foto de nota" no "+" do campo (UC-JUNICA-65; âncora `jana-tela-unica.html`, FAZ 'foto'): a Jana lê a foto e
// a conta a pagar abre preenchida ao lado. Nada é gravado até o Salvar da tela do Financeiro.

import type { RegistroAberto } from './abas';

export const LINHAS_DA_NOTA = {
  lendo: 'Lendo a nota…',
  grande: 'A foto passa de 5 MB. Mande uma menor.',
  falhou: 'Não consegui ler a foto agora. Tente de novo daqui a pouco.',
} as const;

const TIPOS = ['image/jpeg', 'image/png', 'image/webp'];
const MAXIMO = 5 * 1024 * 1024;

export type LeituraDaNota = { linha: string; abrir: RegistroAberto | null };

/** Manda a foto ao servidor e devolve a linha para a pessoa e o registro para abrir ao lado (ou null). */
export async function lerNota(foto: File, enviar: typeof fetch = fetch): Promise<LeituraDaNota> {
  if (!TIPOS.includes(foto.type)) return { linha: 'Mande uma foto (JPG, PNG ou WEBP).', abrir: null };
  if (foto.size > MAXIMO) return { linha: LINHAS_DA_NOTA.grande, abrir: null };
  const corpo = new FormData();
  corpo.append('foto', foto);
  try {
    const r = await enviar('/ia/unica/nota', {
      method: 'POST',
      body: corpo,
      headers: {
        Accept: 'application/json',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });
    const j = (await r.json().catch(() => ({}))) as { resposta?: string; erro?: string; abrir?: RegistroAberto };
    if (r.ok && j.resposta && j.abrir) return { linha: j.resposta, abrir: { ...j.abrir, naTela: true } };
    return { linha: j.erro ?? LINHAS_DA_NOTA.falhou, abrir: null };
  } catch {
    return { linha: LINHAS_DA_NOTA.falhou, abrir: null };
  }
}
