/** Tela única da Jana: contrato em Pages/Jana/TelaUnica.casos.md (UC-JUNICA-06 a 08 e 10). */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { reload: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Jana/_components/AssistantUiChat', () => ({
  JanaAssistantUiChat: ({ aboveThread }: { aboveThread?: React.ReactNode }) => <div data-testid="chat-da-jana">{aboveThread}</div>,
}));

import { router } from '@inertiajs/react';
import TelaUnica from '@/Pages/Jana/TelaUnica';

const base = {
  businessNome: 'Empresa', businesses: [], usuarioNome: 'Teste', usuarioNomeCurto: 'T', usuarioEmail: '',
  usuarioCargo: '', usuarioIniciais: 'T', conversas: { fixadas: [], rotinas: [], recentes: [] },
  conversa: { id: 1, titulo: 'Conversa', status: 'ativa' }, mensagens: [], metas: [], podeGerenciarMetas: false,
};
const dono = {
  ehDono: true, resumo: null, semana: null, relatorio: null, propostas: [], decididas: [], motivosRecusa: [],
  objetivos: [{ chave: 'caixa', rotulo: 'Caixa', total: 3, rs_em_jogo: 0 }], envioLigado: false,
  emPausa: false, trabalhos: [], rotinas: [], desfazer: [], valoresParaConfirmar: [],
};

// Largura que a tela "mede": o jsdom não tem layout.
let largura = 1200;
beforeEach(() => {
  largura = 1200;
  vi.clearAllMocks();
  window.localStorage.clear();
  window.innerWidth = 1440;
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockImplementation(() => largura);
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

const montar = (p: object) => render(<TelaUnica {...(base as never)} {...(p as never)} />);

describe('tela única da Jana', () => {
  it('UC-JUNICA-06: o dono começa com Tarefas ao lado e o botão diz quantas esperam', () => {
    montar(dono);
    expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Tarefas, 3 para decidir' }).getAttribute('aria-expanded')).toBe('true');
    expect(screen.getByTestId('chat-da-jana')).toBeTruthy();
  });

  it('UC-JUNICA-06: trocar, fechar e reabrir a tela guarda a escolha; a conversa nunca sai', () => {
    montar(dono);
    const conversa = screen.getByTestId('chat-da-jana');
    fireEvent.click(screen.getByRole('button', { name: 'Metas' }));
    expect(screen.getByRole('complementary', { name: 'Metas' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Fechar Metas' }));
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(screen.getByTestId('chat-da-jana')).toBe(conversa);
    cleanup();
    montar(dono);
    expect(screen.queryByRole('complementary')).toBeNull();
  });

  it('UC-JUNICA-07: usuário comum não vê Tarefas nem estado do motor, nem com a escolha guardada', () => {
    window.localStorage.setItem('oimpresso.jana.lado', 'tarefas');
    montar({ ehDono: false });
    expect(screen.queryByRole('button', { name: /^Tarefas/ })).toBeNull();
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(document.querySelector('[data-contract="unica-estado"]')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
    expect(screen.queryByRole('button', { name: /Pausar/ })).toBeNull();
    expect(screen.getByRole('link', { name: 'O que a Jana lembra' })).toBeTruthy();
  });

  it('UC-JUNICA-08: estreito, a frase do estado sai da barra, mas a pausa continua à vista', () => {
    largura = 375;
    window.innerWidth = 375;
    montar(dono);
    expect(screen.queryByText('Sem tarefas agora')).toBeNull();
    expect(screen.queryByRole('separator')).toBeNull();
    cleanup();
    montar({ ...dono, emPausa: true });
    expect(screen.getByText('Em pausa')).toBeTruthy();
  });

  describe('UC-JUNICA-10: ajustes dos módulos', () => {
    const ajuste = (p: object) => ({ chave: 'x', tipo: 'liga', rotulo: 'Ajuste X', valor: false, ajuda: 'Muda o preço.', pedeConfirmacao: false, min: 0, max: 0, opcoes: {}, ...p });
    const abrir = (...ajustes: object[]) => {
      montar({ ehDono: false, modulos: [{ modulo: 'Manufacturing', nome: 'Fabricação', telaCompleta: '/manufacturing/settings', ajustes }] });
      fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
    };

    it('o ajuste simples salva no toque, e só recarrega os módulos', () => {
      abrir(ajuste({}));
      fireEvent.click(screen.getByRole('switch', { name: 'Ajuste X' }));
      expect(router.post).toHaveBeenCalledTimes(1);
      expect(router.post).toHaveBeenCalledWith('/ia/modulos/Manufacturing/ajustes/x', { valor: true, confirmado: false }, expect.objectContaining({ only: ['modulos'], preserveState: true }));
    });

    it('o que mexe em preço não salva antes do sim, e cancelar não salva nada', () => {
      abrir(ajuste({ pedeConfirmacao: true }));
      fireEvent.click(screen.getByRole('switch', { name: 'Ajuste X' }));
      fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
      expect(router.post).not.toHaveBeenCalled();
      fireEvent.click(screen.getByRole('switch', { name: 'Ajuste X' }));
      fireEvent.click(screen.getByRole('button', { name: 'Sim, mudar' }));
      expect(router.post).toHaveBeenCalledWith('/ia/modulos/Manufacturing/ajustes/x', { valor: true, confirmado: true }, expect.anything());
    });

    it('texto só salva quando mudou', () => {
      abrir(ajuste({ tipo: 'texto', valor: 'OP', max: 50 }));
      const salvar = screen.getByRole('button', { name: 'Salvar Ajuste X' }) as HTMLButtonElement;
      expect(salvar.disabled).toBe(true);
      fireEvent.change(screen.getByRole('textbox', { name: 'Ajuste X' }), { target: { value: 'PROD' } });
      fireEvent.click(salvar);
      expect(router.post).toHaveBeenCalledWith('/ia/modulos/Manufacturing/ajustes/x', { valor: 'PROD', confirmado: false }, expect.anything());
    });

    it('sem módulo para configurar, a seção não aparece', () => {
      montar({ ehDono: false, modulos: [] });
      fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
      expect(screen.queryByText('Módulos')).toBeNull();
    });
  });
});
