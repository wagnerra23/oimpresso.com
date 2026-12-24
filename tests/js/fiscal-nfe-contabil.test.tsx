/**
 * "Eventos" e "Enviar p/ contabilidade" no topo da lista de NF-e, como no protótipo
 * (`prototipo-ui/cowork/Wagner/fiscal-page.jsx`: botões do `FxHeader` e `FxContabilDrawer`).
 *
 * @covers-us UC-FNFE-94
 * @covers-us UC-FNFE-98
 *
 * A gaveta pede GET /fiscal/contabilidade/resumo ao abrir e usa o pacote mensal de XML ao
 * contador que já existia (PacoteXmlContadorService). O lado servidor (empresa da sessão,
 * permissão, ZIP, e-mail e reenvio) está em `Modules/Fiscal/Tests/Feature/ContabilidadeEnvioTest.php`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, fireEvent, render, screen, within } from '@testing-library/react';

const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit, get: vi.fn(), post: vi.fn() },
  usePage: () => ({ props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Nfe from '@/Pages/Fiscal/Nfe';

const nota = {
  id: 1, num: 8425, serie: 1, modelo: 55, key: null, status: 'autorizada', cstat: 100, motivo: null,
  value: 10, emittedAtIso: '2026-11-15T10:00:00-03:00', when: '15/11 10:00', transactionId: null,
  dest: 'CLIENTE', cnpj: null, cpf: null, uf: 'SC', items: 1, cancelavel: true,
};

const cena = {
  filters: { search: '', status: 'todas' as const, tab: 'todos' as const },
  counts: { total: 1, nfe: 1, nfce: 0, autorizadas: 1, rejeitadas: 0, processando: 0, canceladas: 0, cancelaveis: 1 },
  sefazCodes: { 100: { tone: 'ok' as const, label: 'Autorizada', hint: '' } },
  rows: { data: [nota], meta: { current_page: 1, last_page: 1, total: 1, per_page: 50 } },
};

const resumo = {
  competencia: '2026-11',
  competencias: [{ valor: '2026-12', rotulo: 'dezembro/2026' }, { valor: '2026-11', rotulo: 'novembro/2026' }],
  contador: { nome: 'Contadora', email: 'contadora@contador.test' },
  validacoes: [
    { ok: true, label: '12 notas autorizadas no período' },
    { ok: 'warn', label: '1 nota rejeitada ou sem resposta — não entram no pacote', action: 'Ver rejeitadas', goto: '/fiscal/nfe?status=rejeitadas' },
  ],
  conteudo: { nfe: 9, nfce: 3, canceladas: 1, fora: 1, teste: 0 },
  historico: [{ competencia: '2026-10', periodo: 'outubro/2026', email: 'contadora@contador.test', qtd: 8, bytes: 2048, status: 'enviado', em: '03/11 09:23' }],
  jaEnviadoEm: null as string | null,
  podeEnviar: true,
};

/** fetch falso: o resumo responde `dados`; o envio responde a frase do servidor. */
const servidor = (dados: typeof resumo) => {
  const fetchMock = vi.fn((url: string) => {
    const corpo = url.startsWith('/fiscal/contabilidade/enviar')
      ? { status: 'enviado', message: 'Pacote de novembro/2026 enviado ao contador.' }
      : dados;
    return Promise.resolve({ ok: true, status: 200, headers: { get: () => 'application/json' }, json: () => Promise.resolve(corpo) });
  });
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
};

const abrirGaveta = async (dados = resumo) => {
  const fetchMock = servidor(dados);
  render(<Nfe {...cena} eventos30d={7} />);
  fireEvent.click(screen.getByRole('button', { name: /Enviar p\/ contabilidade/ }));
  await screen.findByRole('heading', { name: 'Conteúdo' });
  return fetchMock;
};

afterEach(() => {
  vi.unstubAllGlobals();
  visit.mockClear();
});

describe('UC-FNFE-94 · Eventos e Enviar p/ contabilidade no topo da lista', () => {
  it('Eventos mostra o total dos últimos 30 dias e leva à tela de Eventos', () => {
    render(<Nfe {...cena} eventos30d={7} />);
    const botao = screen.getByRole('button', { name: /Eventos/ });
    expect(botao.textContent).toBe(' Eventos7');
    fireEvent.click(botao);
    expect(visit).toHaveBeenCalledWith('/fiscal/eventos');
  });

  it('a gaveta pede o resumo e mostra pré-checagem, conteúdo e histórico', async () => {
    const fetchMock = await abrirGaveta();
    expect(fetchMock).toHaveBeenCalledWith('/fiscal/contabilidade/resumo', expect.objectContaining({ credentials: 'same-origin' }));

    const gaveta = screen.getByRole('dialog', { name: 'Enviar para contabilidade' });
    const titulos = [...gaveta.querySelectorAll('.fx-drawer-sec h4')].map((h) => h.textContent);
    expect(titulos).toEqual(['Pré-checagem do pacote', 'Conteúdo', 'Histórico de envios']);
    expect(within(gaveta).getByText(/1 nota rejeitada/).textContent).toMatch(/^⚠ /);
    expect(gaveta.querySelector('[data-contract="contabil-conteudo"]')?.textContent)
      .toBe('NF-e autorizadas9NFC-e autorizadas3Canceladas1');
    expect(within(gaveta).getByText('outubro/2026')).toBeTruthy();

    fireEvent.click(within(gaveta).getByRole('button', { name: 'Ver rejeitadas' }));
    expect(visit).toHaveBeenCalledWith('/fiscal/nfe?status=rejeitadas');
  });

  it('Enviar por e-mail confirma o que sai e manda a competência, sem reenviar', async () => {
    const fetchMock = await abrirGaveta();
    fireEvent.click(screen.getByRole('button', { name: 'Enviar por e-mail' }));

    const confirma = screen.getByRole('dialog', { name: 'Enviar pacote de novembro/2026 para contadora@contador.test' });
    expect(within(confirma).getByText('XML de 9 NF-e e 3 NFC-e autorizadas e 1 canceladas')).toBeTruthy();
    expect(within(confirma).getByText(/vai para fora da empresa/)).toBeTruthy();
    expect(within(confirma).queryByText(/já foi enviado/)).toBeNull();

    await act(async () => { fireEvent.click(within(confirma).getByRole('button', { name: 'Enviar' })); });

    const envio = fetchMock.mock.calls.find(([url]) => url === '/fiscal/contabilidade/enviar');
    expect(JSON.parse((envio?.[1] as RequestInit).body as string)).toEqual({ competencia: '2026-11', reenviar: false });
    expect((await screen.findByRole('status')).textContent).toBe('Pacote de novembro/2026 enviado ao contador.');
  });

  it('pacote já enviado: a confirmação mostra a data e o pedido vai com reenviar', async () => {
    const fetchMock = await abrirGaveta({ ...resumo, jaEnviadoEm: '02/12 10:15' });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar por e-mail' }));
    const confirma = screen.getByRole('dialog', { name: /^Enviar pacote de/ });
    expect(within(confirma).getByText('Este pacote já foi enviado em 02/12 10:15. Confirmar envia de novo.')).toBeTruthy();

    await act(async () => { fireEvent.click(within(confirma).getByRole('button', { name: 'Enviar' })); });
    const envio = fetchMock.mock.calls.find(([url]) => url === '/fiscal/contabilidade/enviar');
    expect(JSON.parse((envio?.[1] as RequestInit).body as string).reenviar).toBe(true);
  });

  it('sem contador só o ZIP fica; sem permissão, nenhum dos dois', async () => {
    await abrirGaveta({ ...resumo, contador: null });
    expect((screen.getByRole('button', { name: 'Enviar por e-mail' }) as HTMLButtonElement).disabled).toBe(true);
    expect((screen.getByRole('button', { name: 'Baixar pacote (ZIP)' }) as HTMLButtonElement).disabled).toBe(false);
  });

  it('sem permissão para tirar o pacote do sistema, os dois botões ficam desligados', async () => {
    await abrirGaveta({ ...resumo, podeEnviar: false });
    expect((screen.getByRole('button', { name: 'Enviar por e-mail' }) as HTMLButtonElement).disabled).toBe(true);
    expect((screen.getByRole('button', { name: 'Baixar pacote (ZIP)' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-FNFE-98 · mês só com nota de teste: a gaveta avisa e os dois botões ficam desligados', async () => {
    await abrirGaveta({
      ...resumo,
      validacoes: [
        { ok: false, label: 'Nenhuma nota com valor fiscal no período — não há o que enviar' },
        { ok: 'warn', label: '1 nota de teste (homologação) — não entra no pacote' },
      ],
      conteudo: { nfe: 0, nfce: 0, canceladas: 0, fora: 0, teste: 1 },
    });
    expect(screen.getByText(/1 nota de teste/).textContent).toBe('⚠ 1 nota de teste (homologação) — não entra no pacote');
    for (const nome of ['Enviar por e-mail', 'Baixar pacote (ZIP)']) {
      const botao = screen.getByRole('button', { name: nome }) as HTMLButtonElement;
      expect(botao.disabled).toBe(true);
      expect(botao.title).toBe('Nenhuma nota com valor fiscal no período');
    }
  });

  it('Enter num botão da gaveta é da gaveta: não abre a nota do cursor', async () => {
    await abrirGaveta();
    fireEvent.keyDown(screen.getByRole('button', { name: 'Enviar por e-mail' }), { key: 'Enter' });
    expect(screen.queryByRole('dialog', { name: 'Detalhe NF-e 8425' })).toBeNull();
  });
});
