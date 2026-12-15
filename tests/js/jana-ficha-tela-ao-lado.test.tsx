/** A tela de verdade do registro ao lado da conversa: UC-JUNICA-32 em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import FichaAoLado from '@/Pages/Jana/_components/unica/FichaAoLado';
import { enderecoDoLado } from '@/Pages/Jana/_components/unica/telaDoLado';

const registro = { tipo: 'os_grafica', id: 4, rotulo: 'OS 4', valor: null, destaque: null } as const;
const fichaCom = (href: string) => ({
  caminho: 'Produção › OS',
  titulo: 'OS 4',
  campos: [{ chave: 'prazo', rotulo: 'Prazo', valor: '18/12' }],
  href,
  rotuloDoLink: 'Abrir a OS',
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-32: a tela ao lado é a mesma tela do sistema', () => {
  it('enderecoDoLado põe lado=1 só em endereço interno', () => {
    expect(enderecoDoLado('/comunicacao-visual?orcamento=12')).toBe('/comunicacao-visual?orcamento=12&lado=1');
    expect(enderecoDoLado('/sells?open=9#itens')).toBe('/sells?open=9&lado=1#itens');
    expect(enderecoDoLado('/contacts/5?lado=0')).toBe('/contacts/5?lado=1');
    for (const fora of ['//mal.example/x', '/\\mal.example', 'https://mal.example/x', 'javascript:alert(1)', 'contacts/5', '']) {
      expect(enderecoDoLado(fora)).toBeNull();
    }
  });

  it('Tela troca o resumo pela mesma rota num quadro sem menu, e Resumo volta', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => fichaCom('/producao/os/4') }));
    render(<FichaAoLado registro={registro} onFechar={() => {}} comTela />);
    await screen.findByText('18/12');
    expect(screen.queryByTitle('Tela de OS 4')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Tela' }));
    const quadro = screen.getByTitle('Tela de OS 4') as HTMLIFrameElement;
    expect(quadro.getAttribute('src')).toBe('/producao/os/4?lado=1');
    expect(screen.getByRole('button', { name: 'Tela' }).getAttribute('aria-pressed')).toBe('true');
    expect(screen.queryByText('18/12')).toBeNull();
    expect(screen.getByRole('link', { name: 'Abrir a tela inteira' }).getAttribute('href')).toBe('/producao/os/4');

    fireEvent.click(screen.getByRole('button', { name: 'Resumo' }));
    expect(screen.queryByTitle('Tela de OS 4')).toBeNull();
    expect(screen.getByText('18/12')).toBeTruthy();
  });

  it('chave desligada ou link para fora: só o resumo, sem quadro', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => fichaCom('/producao/os/4') }));
    render(<FichaAoLado registro={registro} onFechar={() => {}} />);
    await screen.findByText('18/12');
    expect(screen.queryByRole('button', { name: 'Tela' })).toBeNull();
    cleanup();

    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => fichaCom('//mal.example/os') }));
    render(<FichaAoLado registro={registro} onFechar={() => {}} comTela />);
    await screen.findByText('18/12');
    expect(screen.queryByRole('button', { name: 'Tela' })).toBeNull();
    expect(document.querySelector('iframe')).toBeNull();
  });
});

describe('UC-JUNICA-31: o registro pedido na conversa abre direto na tela', () => {
  it('com naTela abre no quadro; sem a chave, ou com link para fora, fica no resumo', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => fichaCom('/producao/os/4') }));
    render(<FichaAoLado registro={{ ...registro, naTela: true }} onFechar={() => {}} comTela />);
    expect(((await screen.findByTitle('Tela de OS 4')) as HTMLIFrameElement).getAttribute('src')).toBe('/producao/os/4?lado=1');
    expect(screen.queryByText('18/12')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Resumo' }));
    expect(screen.getByText('18/12')).toBeTruthy();
    cleanup();

    render(<FichaAoLado registro={{ ...registro, naTela: true }} onFechar={() => {}} />);
    await screen.findByText('18/12');
    expect(document.querySelector('iframe')).toBeNull();
    cleanup();

    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => fichaCom('//mal.example/os') }));
    render(<FichaAoLado registro={{ ...registro, naTela: true }} onFechar={() => {}} comTela />);
    await screen.findByText('18/12');
    expect(document.querySelector('iframe')).toBeNull();
  });
});
