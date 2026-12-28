/**
 * UC-CMS-26 — quem chega pelos endereços antigos de criar e editar encontra o drawer aberto.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';

let url = '/cms/cms-page?type=page';
const reload = vi.fn();
const aberto = vi.fn();
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url, props: {} }),
  Deferred: ({ fallback }: any) => <>{fallback}</>,
  router: { reload: (o: unknown) => reload(o) },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <>{children}</> }));
vi.mock('../../Modules/Cms/Resources/js/Pages/Admin/_shared/CmsAbas', () => ({ default: () => null }));
vi.mock('../../Modules/Cms/Resources/js/Pages/Admin/Content/_components/Editor', () => ({
  default: (p: any) => { aberto(p.aberto, p.item?.id ?? null); return null; },
}));

import ConteudoIndex from '../../Modules/Cms/Resources/js/Pages/Admin/Content/Index';

const Tela = ConteudoIndex as any;
const props = { tipo: 'page', contagens: { page: 1, blog: 0, testimonial: 0 }, paginas: [] };

beforeEach(() => { reload.mockReset(); aberto.mockReset(); });
afterEach(cleanup);

describe('UC-CMS-26 · endereços antigos do conteúdo do site', () => {
  it('sem pedido na URL o drawer nasce fechado', () => {
    url = '/cms/cms-page?type=page';
    render(<Tela {...props} />);
    expect(aberto).toHaveBeenLastCalledWith(false, null);
    expect(reload).not.toHaveBeenCalled();
  });

  it('?novo=1 abre a criação', () => {
    url = '/cms/cms-page?type=page&novo=1';
    render(<Tela {...props} />);
    expect(aberto).toHaveBeenLastCalledWith(true, null);
  });

  it('?abrir=7 pede a página 7 e abre a edição quando ela chega', () => {
    url = '/cms/cms-page?type=page&abrir=7';
    reload.mockImplementation((o: any) => o.onSuccess());
    render(<Tela {...props} editando={{ id: 7 }} />);
    expect(reload).toHaveBeenCalledWith(expect.objectContaining({ data: { editar: 7 }, only: ['editando'] }));
    expect(aberto).toHaveBeenLastCalledWith(true, 7);
  });
});
