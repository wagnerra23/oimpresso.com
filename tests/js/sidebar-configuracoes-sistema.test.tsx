/**
 * Rodapé do menu: os links da documentação no menu da conta (UC-SB-28).
 */
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { render } from '@testing-library/react';

const { acesso } = vi.hoisted(() => ({
  acesso: { documentacao: { interna: true, casos: true } as { interna: boolean; casos: boolean } | null },
}));

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: null, documentacao: acesso.documentacao } } }),
  router: { reload: vi.fn(), get: vi.fn() },
}));

beforeEach(() => {
  localStorage.clear();
  acesso.documentacao = { interna: true, casos: true };
});

describe('Rodapé · Casos de uso por tela sob Documentação', () => {
  it('o menu do avatar leva a /documentacao/casos-por-tela, logo abaixo de Documentação', async () => {
    const { fireEvent } = await import('@testing-library/react');
    const { SidebarFooter } = await import('@/Components/cockpit/Sidebar');
    render(
      <SidebarFooter
        nome="Wagner Rocha"
        email="wagner@oimpresso.com.br"
        cargo="Administrador"
        iniciais="WR"
        userMenuItems={[]}
      />
    );
    fireEvent.click(document.querySelector('.sb-user-btn') as HTMLElement);

    const hrefs = Array.from(document.querySelectorAll('.user-menu a')).map((a) =>
      a.getAttribute('href')
    );
    const doc = hrefs.indexOf('/documentacao');
    expect(doc).toBeGreaterThanOrEqual(0);
    expect(hrefs[doc + 1]).toBe('/documentacao/casos-por-tela');
  });
});

describe('Rodapé · sem link duplicado pra /documentacao', () => {
  it('só UM item do menu do avatar leva a /documentacao', async () => {
    const { fireEvent } = await import('@testing-library/react');
    const { SidebarFooter } = await import('@/Components/cockpit/Sidebar');
    render(
      <SidebarFooter
        nome="Wagner Rocha"
        email="wagner@oimpresso.com.br"
        cargo="Administrador"
        iniciais="WR"
        userMenuItems={[]}
      />
    );
    fireEvent.click(document.querySelector('.sb-user-btn') as HTMLElement);

    const paraDoc = Array.from(document.querySelectorAll('.user-menu a')).filter(
      (a) => a.getAttribute('href') === '/documentacao'
    );
    expect(paraDoc).toHaveLength(1);
  });
});

describe('UC-SB-28 · Rodapé: documentação só para quem pode abrir', () => {
  const linksDaDocumentacao = async () => {
    const { fireEvent } = await import('@testing-library/react');
    const { SidebarFooter } = await import('@/Components/cockpit/Sidebar');
    render(<SidebarFooter nome="Ana" email="ana@exemplo.com.br" cargo="Vendas" iniciais="A" userMenuItems={[]} />);
    fireEvent.click(document.querySelector('.sb-user-btn') as HTMLElement);
    return Array.from(document.querySelectorAll('.user-menu a'))
      .map((a) => a.getAttribute('href'))
      .filter((h) => h?.startsWith('/documentacao'));
  };

  it.each([
    ['sem nenhuma das permissões', { interna: false, casos: false }, []],
    ['sem resposta do servidor', null, []],
    ['só casos por tela', { interna: false, casos: true }, ['/documentacao/casos-por-tela']],
    ['só o nível Interno', { interna: true, casos: false }, ['/documentacao']],
  ])('%s', async (_nome, documentacao, esperado) => {
    acesso.documentacao = documentacao;
    expect(await linksDaDocumentacao()).toEqual(esperado);
  });
});
