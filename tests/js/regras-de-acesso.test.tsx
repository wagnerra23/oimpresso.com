// UC-SEGU-15, UC-SANEG-21 e UC-SAMA-07: regras com o efeito à vista antes de ligar, e o aviso do plano.
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
vi.mock('@inertiajs/react', () => ({ usePage: () => pagina, router: { reload: vi.fn() } }));
const enviar = vi.hoisted(() => vi.fn());
vi.mock('@/Pages/Seguranca/_components/tipos', () => ({ enviar }));
vi.mock('../../Modules/Superadmin/Resources/js/Pages/superadmin/Negocios/_components/SecoesDoDetalhe', () => ({
  Secao: ({ titulo, children }: { titulo: string; children: React.ReactNode }) => <section aria-label={titulo}>{children}</section>,
}));

import { AvisoDoPlano } from '@/Components/cockpit/AvisoDoPlano';
import { RegrasForm } from '@/Pages/Seguranca/_components/RegrasForm';
import { SecaoRegras } from '../../Modules/Superadmin/Resources/js/Pages/superadmin/Negocios/_components/RegrasDaPlataforma';

const regras = {
  segundo_fator: 'livre', segundo_fator_funcoes: [], horario: null, redes: [], senha_minimo: 8, senha_validade_dias: 0, senha_sem_repetir: 0,
  sem_uso_dias: 0, conferir_leituras: false, conferir_loja: false, conferir_jana: false, relatorios_so_as_proprias: false, separar_tarefas: false, varias_empresas: false, conferir_funcao_de_terceiros: false, encerrar_outros_ao_trocar_senha: false, avisar_lugar_novo: false, pedir_senha_de_novo: false, auditar_leitura: false, contar_uso: false, proprio_limite: false, senha_em_todo_cadastro: false, menu_segue_permissao: false,
  suporte_pede_sim: false, suporte_liberado_ate: null, copia_dos_dados: false,
} as unknown as Parameters<typeof RegrasForm>[0]['regras'];

beforeEach(() => { enviar.mockReset(); pagina.props = {}; });
afterEach(cleanup);

it('a empresa vê quem mudaria e só depois salva a conferência', async () => {
  enviar.mockResolvedValueOnce({ regras: { conferir_leituras: [{ pessoa: 'Ana', muda: 'deixa de ver contas' }], conferir_loja: [], conferir_jana: [], relatorios_so_as_proprias: [], conferir_funcao_de_terceiros: [] } });
  render(<RegrasForm regras={regras} funcoes={[]} meuIp="10.0.0.9" />);
  fireEvent.click(screen.getByRole('button', { name: 'Conferir quem mudaria' }));
  await screen.findByText('Ana');
  expect(screen.getAllByText('Ninguém mudaria.')).toBeTruthy();
  expect(enviar).toHaveBeenCalledWith('/seguranca/quem-mudaria', 'GET');

  enviar.mockResolvedValueOnce({ success: true, msg: 'Regras salvas.' });
  fireEvent.click(screen.getByRole('switch', { name: 'Valores só para quem tem a permissão' }));
  fireEvent.click(screen.getByRole('button', { name: 'Salvar regras' }));
  await screen.findByText('Regras salvas.');
  const [, , corpo] = enviar.mock.calls[1]!;
  expect(corpo).toMatchObject({ conferir_leituras: true, conferir_funcao_de_terceiros: false });
  expect(corpo).not.toHaveProperty('copia_dos_dados');
  expect(corpo).not.toHaveProperty('suporte_pede_sim');
});

it('a plataforma liga por cliente, e a falha ao salvar não mostra ligado', async () => {
  const lista = [{ chave: 'somente_leitura_vencido', titulo: 'Plano vencido fica em somente leitura', ligada: false, para_todas: false, muda: 'Plano vigente: nada muda hoje.' }];
  const buscar = vi.fn().mockResolvedValueOnce({ ok: false }).mockResolvedValueOnce({ ok: true, json: async () => ({ regras: [{ ...lista[0], ligada: true }] }) });
  vi.stubGlobal('fetch', buscar);
  render(<SecaoRegras id={98} regras={lista} />);
  expect(screen.getByText('Plano vigente: nada muda hoje.')).toBeTruthy();
  const chave = () => screen.getByRole('switch', { name: 'Plano vencido fica em somente leitura' });
  fireEvent.click(chave());
  await waitFor(() => expect(chave()).toHaveProperty('disabled', false));
  expect(chave().getAttribute('aria-checked')).toBe('false');
  fireEvent.click(chave());
  await waitFor(() => expect(chave().getAttribute('aria-checked')).toBe('true'));
  expect(buscar.mock.calls[1]![0]).toBe('/superadmin/business/98/regras');
  vi.unstubAllGlobals();
});

it('o aviso do plano leva à assinatura e some quando não há o que avisar', () => {
  const { rerender } = render(<AvisoDoPlano />);
  expect(screen.queryByRole('link')).toBeNull();
  pagina.props = { shell: { aviso_do_plano: { tom: 'vencido', titulo: 'Plano vencido', detalhe: 'Venceu há 2 dias' } } };
  rerender(<AvisoDoPlano />);
  expect(screen.getByRole('link').getAttribute('href')).toBe('/subscription');
});
