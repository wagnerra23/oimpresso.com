// Onda E (2026-12-14) · UC-PCAPA-05: o que dizer ao operador quando a câmera não abre. Permissão negada (ou página sem
// contexto seguro) pede para liberar a câmera no navegador; qualquer outra falha (câmera presa em outro app, ausente)
// manda digitar o código da etiqueta. Antes a promessa rejeitada não mostrava nada e o botão parecia morto.
export const CAMERA_NEGADA = 'O celular não deixou usar a câmera. Libere a câmera para este site nas configurações do navegador, ou digite o código da etiqueta.';
export const CAMERA_FALHOU = 'Não consegui abrir a câmera. Digite o código da etiqueta.';

export function avisoDaCamera(e: unknown): string {
  const nome = typeof e === 'object' && e !== null && 'name' in e ? String((e as { name: unknown }).name) : '';
  return nome === 'NotAllowedError' || nome === 'SecurityError' ? CAMERA_NEGADA : CAMERA_FALHOU;
}
