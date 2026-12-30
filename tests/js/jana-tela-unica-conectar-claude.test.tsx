// @vitest-environment jsdom
// UC-JUNICA-88 · a configuração da Jana se abre por Ajustes, para o dono e para quem não é dono.
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
  router: { post: vi.fn(), reload: vi.fn() },
  usePage: () => ({ props: {} }),
}));
// As peças do motor têm teste próprio; aqui importa só quem mostra a porta.
vi.mock('@/Pages/Jana/_components/unica/motor', () => {
  const nada = () => null;
  return { AvisoNoCelular: nada, EmailEAgenda: nada, EnvioAoCliente: nada, EnvioAPessoas: nada, JeitoDeEscrever: nada, MemoriaDoDono: nada, AvisoDePausa: nada, BotaoPausar: nada, RegrasDoDono: nada };
});
vi.mock('@/Pages/Jana/_components/unica/FazSozinha', () => ({ default: () => null }));
vi.mock('@/Pages/Jana/_components/unica/PlanoDaJana', () => ({ default: () => <p>Plano</p> }));
vi.mock('@/Pages/Jana/_components/unica/TarefasDaJana', () => ({ default: () => null }));
vi.mock('@/Pages/Jana/_components/unica/ArtefatosDaJana', () => ({ default: () => null }));

import PainelAoLado from '@/Pages/Jana/_components/unica/PainelAoLado';

const abrir = (ehDono: boolean, podeConectarClaude?: boolean) =>
  render(
    <PainelAoLado
      {...({ lado: 'ajustes', ehDono, dono: ehDono ? { propostas: [], decididas: [], envio: {} } : {}, podeGerenciarMetas: false, podeConectarClaude, modulos: [], onAbrir: vi.fn(), onAbrirFicha: vi.fn(), onFechar: vi.fn() } as never)}
    />,
  );
afterEach(cleanup);

describe('Ajustes da Jana', () => {
  it.each([['dono', true], ['funcionário', false]])('UC-JUNICA-88 · %s: Metas, memória, Plano e, se pode, Conectar meu Claude', (_quem, ehDono) => {
    abrir(ehDono, true);
    expect(screen.getByRole('button', { name: 'Metas' })).toBeTruthy();
    expect(screen.getByText('Plano')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'O que a Jana lembra' }).getAttribute('href')).toBe('/ia/memoria');
    expect(screen.getByRole('link', { name: 'Conectar meu Claude' }).getAttribute('href')).toBe('/ia/conectar-claude');
  });
  it.each([['dono', true], ['funcionário', false]])('UC-JUNICA-88 · %s que não abre a tela de conexões não vê o botão', (_quem, ehDono) => {
    abrir(ehDono, false);
    expect(screen.getByRole('link', { name: 'O que a Jana lembra' })).toBeTruthy();
    expect(screen.queryByRole('link', { name: 'Conectar meu Claude' })).toBeNull();
  });
});
