import { toast } from 'sonner';

/** O que o servidor deixou na sessão para dizer à pessoa (ver HandleInertiaRequests, chave `flash`). */
export interface FlashBag {
  success?: unknown;
  error?: unknown;
  info?: unknown;
  warning?: unknown;
  id?: unknown;
}
export interface PaginaComFlash { url?: string; props?: { flash?: FlashBag } }

/** Mensagem das telas antigas pode trazer `<br>`; aqui é texto, e a marca apareceria escrita. */
const texto = (v: unknown): string | null => (typeof v === 'string' && v !== '' ? v.replace(/\s*<br\s*\/?>\s*/gi, ' ') : null);
let ultima = '';

/** Uma mensagem por visita: erro, atenção, certo ou informação. O que pede atenção nunca sai em verde e fica mais tempo. */
export function showFlashToast(page?: PaginaComFlash): void {
  const flash = page?.props?.flash;
  if (!flash) return;
  const [error, success, info, warning] = [texto(flash.error), texto(flash.success), texto(flash.info), texto(flash.warning)];
  if (!error && !success && !info && !warning) return;
  // Não repete o mesmo alerta; gravação nova traz `id` novo. Com `id` o endereço fica de fora: filtrar a lista muda a URL
  // e recarrega só parte da página, e a mensagem velha, guardada no navegador, voltava a cada filtro.
  const key = [flash.id ?? page?.url, error, success, info, warning].map((x) => x ?? '').join('|');
  if (key === ultima) return;
  ultima = key;
  if (error) toast.error(error, { duration: 8000 });
  // id = o próprio texto: a tela que também avisa com esse id não mostra o aviso duas vezes.
  else if (success) toast.success(success, { id: success });
  else if (info) toast.info(info);
  // O aviso acompanha a mensagem: "gerada para 4" e "1 ficou de fora".
  if (warning) toast.warning(warning, { duration: 12000 });
}
