import { toast } from 'sonner';

export async function copiarTexto(texto: string, aviso = 'Texto copiado.'): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(texto);
    toast.success(aviso);
    return true;
  } catch {
    toast.error('Não foi possível copiar. Selecione o texto e copie.');
    return false;
  }
}

/** Abre a conversa com o texto escrito; quem aperta enviar é a pessoa. */
export function linkDoWhatsapp(celular: string | null, texto: string): string | null {
  const n = (celular ?? '').replace(/\D/g, '');
  if (n.length < 10) return null;
  return `https://wa.me/${n.length <= 11 ? `55${n}` : n}?text=${encodeURIComponent(texto)}`;
}
