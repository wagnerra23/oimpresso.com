// Mock mínimo de @inertiajs/react para o harness de usabilidade (só leitura no navegador).
// router.reload() avança para o próximo estado que o harness pôs em window.__aposReload
// (é o que o servidor faria: decidir a próxima etapa e re-renderizar a página).
import { useEffect, type ReactNode } from 'react';

declare global { interface Window { __aposReload?: string; __reloads?: number } }

export function Head({ title }: { title?: string; children?: ReactNode }) {
  useEffect(() => { if (title) document.title = title; }, [title]);
  return null;
}

export const router = {
  reload: () => {
    window.__reloads = (window.__reloads ?? 0) + 1;
    const n = window.__aposReload;
    if (n) { const u = new URL(window.location.href); u.search = n; window.location.href = u.toString(); }
  },
  visit: (url: string) => { window.location.href = url; },
  get: (url: string) => { window.location.href = url; },
  post: () => undefined,
  delete: () => undefined,
};

export function usePage() { return { props: {}, url: window.location.pathname }; }
export function useForm<T extends object>(data: T) {
  return { data, setData: () => undefined, post: () => undefined, processing: false, errors: {}, reset: () => undefined };
}
export function Link({ href, children, ...rest }: { href: string; children?: ReactNode; [k: string]: unknown }) {
  return <a href={href} {...rest}>{children}</a>;
}
