/** Tela única da Jana: contrato em Pages/Jana/TelaUnica.casos.md (UC-JUNICA-06 a 08 e 10 a 12). */
import { useState } from 'react';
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
  JanaAssistantUiChat: ({ fimDaConversa }: { fimDaConversa?: (n: number) => React.ReactNode }) => {
    const [enviadas, setEnviadas] = useState(0);
    return (
      <div data-testid="chat-da-jana">
        <button type="button" onClick={() => setEnviadas((n) => n + 1)}>Mandar pergunta</button>
        {fimDaConversa?.(enviadas)}
      </div>
    );
  },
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
  it('UC-JUNICA-06: começa só com a conversa; Tarefas diz quantas esperam e Metas abre por Ajustes', () => {
    montar(dono);
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(screen.getByRole('button', { name: 'Tarefas, 3 para decidir' }).getAttribute('aria-expanded')).toBe('false');
    expect(screen.queryByRole('button', { name: 'Metas' })).toBeNull();
    cleanup();
    montar({ ehDono: false });
    fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }));
    fireEvent.click(screen.getByRole('button', { name: 'Metas' }));
    expect(screen.getByRole('complementary', { name: 'Metas' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Voltar para Ajustes' }));
    expect(screen.getByRole('complementary', { name: 'Ajustes' })).toBeTruthy();
  });

  it('UC-JUNICA-06: abrir, fechar e reabrir a tela guarda a escolha; a conversa nunca sai', () => {
    montar(dono);
    fireEvent.click(screen.getByRole('button', { name: /^Tarefas/ }));
    cleanup();
    montar(dono);
    expect(screen.getByRole('complementary', { name: 'Tarefas' })).toBeTruthy();
    const conversa = screen.getByTestId('chat-da-jana');
    fireEvent.click(screen.getByRole('button', { name: 'Fechar Tarefas' }));
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(screen.getByTestId('chat-da-jana')).toBe(conversa);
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
    // Um ícone só, com a contagem: Conversas, Tarefas e Ajustes ficam dentro dele.
    expect(screen.getByRole('button', { name: 'Abrir, 3 para decidir' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Conversas' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Ajustes' })).toBeNull();
    cleanup();
    montar({ ...dono, emPausa: true });
    expect(screen.getByText('Em pausa')).toBeTruthy();
  });

  describe('UC-JUNICA-11 e 12: a decisão na conversa', () => {
    const cartao = (id: number, p: object = {}) => ({
      id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
      rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
      detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
      mensagem: { status: 'pronto', texto: 'Olá', hash: `h${id}`, canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
      ...p,
    });
    const com = (propostas: object[], p: object = {}) => montar({ ...dono, envioLigado: true, propostas, ...p });
    const clicar = (name: string) => fireEvent.click(screen.getByRole('button', { name }));
    const corpo = () => vi.mocked(router.post).mock.calls[0]![1];

    it('UC-JUNICA-11: uma por vez, e o sim manda o hash do texto que o dono viu', () => {
      com([cartao(1), cartao(2)]);
      expect(screen.getByText(/2 coisas precisam de você hoje/)).toBeTruthy();
      expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
      expect(screen.queryByText('Cobrar cliente 2')).toBeNull();
      clicar('Sim, mandar');
      expect(router.post).toHaveBeenCalledWith('/forja/motor/1/decidir', expect.anything(), expect.anything());
      expect(corpo()).toMatchObject({ decisao: 'aprovar', preparado_hash: 'h1', mensagem: null });
    });

    it('UC-JUNICA-11: texto editado vai junto com o hash do texto do sistema', () => {
      com([cartao(1)]);
      clicar('Editar');
      fireEvent.change(screen.getByRole('textbox', { name: 'Texto da mensagem' }), { target: { value: 'Oi, Ana' } });
      clicar('Sim, mandar');
      expect(corpo()).toMatchObject({ decisao: 'aprovar', preparado_hash: 'h1', mensagem: 'Oi, Ana' });
    });

    it('UC-JUNICA-11: Depois não decide sozinho; adiar e não fazer ficam dentro dele', () => {
      com([cartao(1)]);
      clicar('Depois');
      expect(router.post).not.toHaveBeenCalled();
      expect(screen.getByRole('button', { name: 'Não fazer' })).toBeTruthy();
      clicar('Daqui a uma semana');
      expect(corpo()).toMatchObject({ decisao: 'parquear', preparado_hash: null });
    });

    it('UC-JUNICA-11: com o envio desligado ou em pausa, o botão não promete mandar', () => {
      com([cartao(1)], { envioLigado: false });
      expect(screen.queryByRole('button', { name: 'Sim, mandar' })).toBeNull();
      expect(screen.getByText('O envio está desligado: nada sai.')).toBeTruthy();
      cleanup();
      com([cartao(1)], { emPausa: true });
      expect(screen.getByRole('button', { name: 'Sim, aprovar' })).toBeTruthy();
    });

    it('UC-JUNICA-12: o que não é de hoje espera "Ver agora"', () => {
      com([cartao(1, { aviso: 'lista' })]);
      expect(screen.queryByText('Cobrar cliente 1')).toBeNull();
      clicar('Ver agora');
      expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
    });

    it('UC-JUNICA-12: perguntar recolhe a decisão, e "Voltar à decisão" traz de volta', () => {
      com([cartao(1)]);
      clicar('Mandar pergunta');
      expect(screen.queryByRole('button', { name: 'Sim, mandar' })).toBeNull();
      clicar('Voltar à decisão');
      expect(screen.getByRole('button', { name: 'Sim, mandar' })).toBeTruthy();
    });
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
