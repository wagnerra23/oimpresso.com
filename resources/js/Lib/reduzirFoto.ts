// Diminui a foto antes de mandar: a do celular passa de 5 MB e gasta IA à toa. Lado maior em 2048 px, JPEG. Sem suporte do
// navegador, ou se não ajudar, vai a original e o servidor confere o tamanho.
const LADO = 2048;

export async function reduzirFoto(foto: File): Promise<File> {
  if (typeof createImageBitmap !== 'function' || !foto.type.startsWith('image/')) return foto;
  try {
    const imagem = await createImageBitmap(foto);
    const escala = Math.min(1, LADO / Math.max(imagem.width, imagem.height));
    if (escala === 1 && foto.size < 2_000_000) return foto;
    const tela = document.createElement('canvas');
    tela.width = Math.round(imagem.width * escala);
    tela.height = Math.round(imagem.height * escala);
    tela.getContext('2d')?.drawImage(imagem, 0, 0, tela.width, tela.height);
    const menor = await new Promise<Blob | null>((ok) => { tela.toBlob(ok, 'image/jpeg', 0.85); });
    return menor && menor.size < foto.size ? new File([menor], foto.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : foto;
  } catch {
    return foto;
  }
}
