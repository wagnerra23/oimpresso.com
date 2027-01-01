// O aviso do servidor aparece também quando a página abre pelo endereço (UC-SHELL-42, AppShellV2.casos.md).
// O sonner aqui é o de verdade: o defeito era a ordem entre o aviso e quem o desenha, e um dublê não provaria isso.
import { cleanup, render, screen } from '@testing-library/react';
import { Toaster } from 'sonner';
import { afterEach, describe, expect, it } from 'vitest';
import { AvisoDaAbertura } from '@/Lib/AvisoDaAbertura';
import { showFlashToast } from '@/Lib/flashToast';

const pagina = (error: string, id: string) => ({ url: '/sells', props: { flash: { error, id } } });
const esperar = () => new Promise((r) => setTimeout(r, 100));
afterEach(cleanup);

describe('UC-SHELL-42 · aviso na abertura da página', () => {
  it('a página que abre com uma recusa mostra o motivo, uma vez', async () => {
    const p = pagina('Passou do prazo de 150 dias.', 'abriu-1');
    const tela = () => <><Toaster /><AvisoDaAbertura pagina={p} /></>;
    const { rerender } = render(tela());
    expect(await screen.findByText('Passou do prazo de 150 dias.')).toBeTruthy();
    rerender(tela());
    await esperar();
    expect(screen.getAllByText('Passou do prazo de 150 dias.')).toHaveLength(1);
  });

  it('controle: o aviso dado antes de a tela montar se perde', async () => {
    showFlashToast(pagina('Dado cedo demais.', 'abriu-2'));
    render(<Toaster />);
    await esperar();
    expect(screen.queryByText('Dado cedo demais.')).toBeNull();
  });

  it('página sem aviso não mostra nada', async () => {
    render(<><Toaster /><AvisoDaAbertura pagina={{ url: '/sells', props: { flash: {} } }} /></>);
    await esperar();
    expect(document.querySelector('[data-sonner-toast]')).toBeNull();
  });
});
