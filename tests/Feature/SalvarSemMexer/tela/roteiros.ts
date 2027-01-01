// O que a pessoa faz em cada tela: abrir a edição e salvar sem mexer em nada. Só clique, nenhum dado.
import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';

type Tela = { quieta: () => Promise<void>; dados: Record<string, unknown> };
type Roteiro = (t: Tela) => Promise<void>;

const janela = () => {
  const j = screen.queryAllByRole('dialog', { hidden: true }).at(-1);
  if (!j) throw new Error('a janela de edição não abriu');
  return within(j);
};
const clicar = async (t: Tela, e: HTMLElement) => {
  if ((e as HTMLButtonElement).disabled) throw new Error(`botão desligado: ${e.textContent}`);
  const form = e.getAttribute('type') === 'submit' ? (e as HTMLButtonElement).form : null;
  const presos = form && !form.noValidate ? [...form.elements].filter((c) => !(c as HTMLInputElement).validity?.valid) : [];
  if (presos.length > 0) {
    // O navegador nem manda: a pessoa abre um registro bom e não consegue salvar.
    throw new Error(`o navegador recusa o que está gravado em: ${presos.map((c) => `${(c as HTMLInputElement).name || c.id} (${(c as HTMLInputElement).value})`).join(', ')}`);
  }
  await act(async () => { fireEvent.click(e); });
  await t.quieta();
};

/** A linha da lista em que aparece este texto. */
const linha = async (texto: string): Promise<HTMLElement> => {
  const achado = (await screen.findAllByText((_, e) => e?.tagName === 'TR' && (e.textContent ?? '').includes(texto))).at(0);
  if (!achado) throw new Error(`não há linha com "${texto}"`);
  return achado;
};

export const roteiros: Record<string, Roteiro> = {
  // A tela cheia com um botão de salvar só: venda, compra, produto, transferência, pagamento.
  salvar: async (t) => {
    // Botão de salvar da tela cheia. No orçamento ele não é `submit`; o texto diz qual é.
    const botao = await waitFor(() => {
      const b = [...document.querySelectorAll<HTMLButtonElement>('button[type="submit"]')].find((x) => /salvar|atualizar/i.test(x.textContent ?? ''))
        ?? [...document.querySelectorAll<HTMLButtonElement>('button')].find((x) => /^salvar (orçamento|rascunho)$/i.test((x.textContent ?? '').trim()));
      if (!b) throw new Error(`a tela não tem botão de salvar: ${window.location.pathname} ${(document.querySelector('#app')?.textContent ?? '').slice(-300)}`);
      return b;
    });
    await clicar(t, botao);
  },
  'financeiro: editar campos do lançamento': async (t) => {
    await clicar(t, await linha(String(t.dados.linha)));
    await clicar(t, await screen.findByRole('button', { name: /Editar campos/, hidden: true }));
    await clicar(t, janela().getByRole('button', { name: 'Salvar alterações', hidden: true }));
  },
  // Lista com "Editar <nome>" (ou "Horário e setor de <nome>") na linha, que abre uma gaveta com um botão de salvar.
  'editar na lista': async (t) => {
    await clicar(t, await screen.findByRole('button', { name: new RegExp(`^(Editar( a conta)?|Horário e setor de) ${String(t.dados.nome)}$`), hidden: true }));
    const j = await waitFor(janela);
    await clicar(t, j.getByRole('button', { name: /^(Salvar|Atualizar)/, hidden: true }));
  },
  'editar no menu da linha': async (t) => {
    const menu = await screen.findByRole('button', { name: new RegExp(`^Ações .* ${String(t.dados.nome)}$`), hidden: true });
    await act(async () => { menu.focus(); fireEvent.keyDown(menu, { key: 'Enter' }); });
    await clicar(t, await screen.findByRole('menuitem', { name: /^Editar/, hidden: true }));
    const j = await waitFor(janela);
    await clicar(t, j.getByRole('button', { name: /^Salvar/, hidden: true }));
  },
  'cobrança: editar pela ficha': async (t) => {
    await clicar(t, await screen.findByRole('button', { name: `Abrir assinatura de ${String(t.dados.nome)}` }));
    await clicar(t, screen.getAllByRole('button', { name: 'Editar', hidden: true })[0]!);
    const j = await waitFor(janela);
    await clicar(t, j.getByRole('button', { name: /^Salvar/, hidden: true }));
  },
};
