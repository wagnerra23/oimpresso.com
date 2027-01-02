/**
 * Devolução V3.2 · onda 4 · o que a comparação com o mercado pediu — o que a TELA faz.
 *
 * @covers-us UC-DVREG-30 UC-DVREG-21 UC-DVREG-22 UC-DVREG-23 UC-DVOC-34 UC-DVDES-05
 *
 * O Pest (DevolucaoSetoresOnda4Test) prova o servidor: 422 fora do prazo, a OS na Oficina, as props.
 * Aqui é o que o operador vê e clica: o aviso de troca fora do prazo e o botão desligado, o
 * administrador liberado, a venda da troca abrindo no caixa com o cliente, o texto da refação na
 * Oficina, a OS de garantia na gaveta e o prazo na configuração.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: (...a: unknown[]) => visit(...a), reload: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

const enviar = vi.fn();
vi.mock('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia', async (original) => ({
  ...(await original<typeof import('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia')>()),
  enviar: (...a: unknown[]) => enviar(...a),
}));

import OcorrenciaRegistrar from '@/Pages/SellReturn/Ocorrencias/Registrar';
import OcorrenciaDestinos from '@/Pages/SellReturn/Ocorrencias/Destinos';
import { RefazerAbaterDaGaveta } from '@/Pages/SellReturn/Ocorrencias/_components/RefazerAbaterDaGaveta';

afterEach(() => {
  cleanup();
  visit.mockReset();
  enviar.mockReset();
});

/** Venda de 10 placas a 100,00 e um rascunho que devolve 1 por DESISTÊNCIA. */
function props(over: { troca?: Record<string, unknown>; motivo?: string; setor?: string | null } = {}) {
  return {
    venda: {
      id: 501,
      numero: 'V-501',
      data: '2026-11-29',
      cliente: 'Cliente Troca',
      local: 'Loja',
      location_id: 1,
      imposto: null,
      desconto_sugerido: { tipo: 'fixed' as const, valor: 0 },
      cliente_aceita_vale: true,
      devolucao: null,
      linhas: [
        {
          sell_line_id: 9001,
          produto: 'Camisa',
          sku: 'CAM-1',
          unidade: 'un',
          permite_decimal: false,
          preco_unitario: 100,
          abatido_unitario: 0,
          vendida: 10,
          devolvida: 0,
          reservada: 0,
          saldo: 10,
          ocorrencias: [],
        },
      ],
    },
    motivos: [
      { codigo: 'defeito', rotulo: 'Defeito', destino_tipo: 'estoque' as const, destino_location_id: null, padrao_tipo: 'estoque' },
      { codigo: 'desistencia', rotulo: 'Desistência', destino_tipo: 'estoque' as const, destino_location_id: null, padrao_tipo: 'estoque' },
    ],
    locais: [{ id: 1, nome: 'Loja' }],
    rascunho: {
      id: 77,
      numero: 'DV-0077',
      motivo_geral: null,
      desconto_tipo: 'fixed' as const,
      desconto_valor: 0,
      antes_imposto: 100,
      total: 100,
      itens: [
        {
          sell_line_id: 9001,
          quantidade: 1,
          motivo: over.motivo ?? 'desistencia',
          destino_tipo: 'estoque',
          destino_location_id: 1,
          resolucao: 'devolver' as const,
          percentual: null,
          causa: 'producao',
        },
      ],
      refacao_tipo: null,
      refacao_motivo: null,
    },
    nfe: null,
    financeiro: {
      opcoes: [{ valor: 'vale' as const, rotulo: 'Vale-troca', descricao: 'Saldo para a próxima compra', bloqueio: null }],
      padrao: 'vale' as const,
      parcelas: [],
      em_aberto: 0,
      prazo: { aberto: true, dias: null, ate: null },
      cartao_estornavel: 0,
      sem_nota: true,
      credito: { meses: 6, vence_em: '2027-06-09' },
      formas_parcela: [],
    },
    abatimento: { modo: 'financeiro' as const, motivo: null, nota: null },
    refacao: { disponivel: true, motivos: ['Defeito de produção'], setor: over.setor ?? null },
    causas: [{ valor: 'producao', rotulo: 'Produção' }],
    troca: {
      dias: 7,
      dias_da_venda: 10,
      vencido: true,
      pode_fora_do_prazo: false,
      motivos_com_prazo: ['desistencia'],
      contact_id: 4321,
      ...over.troca,
    },
  };
}

const botaoConcluir = () => document.querySelector('[data-contract="concluir"]') as HTMLButtonElement;

describe('UC-DVREG-30 · a desistência já diz a causa', () => {
  it('escolher "Desistência" preenche a causa Cliente e mantém a causa que já estava escolhida', () => {
    const p = props({ motivo: 'defeito' });
    p.causas = [...p.causas, { valor: 'cliente', rotulo: 'Cliente' }];
    p.rascunho.itens[0]!.causa = null as never;
    render(<OcorrenciaRegistrar {...(p as never)} />);
    escolher(/^Motivo de Camisa/, 'Desistência');
    expect(screen.getByLabelText(/^Causa de Camisa/).textContent).toContain('Cliente');
    escolher(/^Causa de Camisa/, 'Causa: Produção');
    escolher(/^Motivo de Camisa/, 'Defeito');
    escolher(/^Motivo de Camisa/, 'Desistência');
    expect(screen.getByLabelText(/^Causa de Camisa/).textContent).toContain('Produção');
  });

  it('UC-DVREG-31 · sem causa, o aviso fica junto da causa, e a quantidade certa não fica vermelha', () => {
    const p = props({ motivo: 'defeito' });
    p.rascunho.itens[0]!.causa = null as never;
    render(<OcorrenciaRegistrar {...(p as never)} />);
    const causa = screen.getByLabelText(/^Causa de Camisa/);
    expect(causa.getAttribute('aria-invalid')).toBe('true');
    expect(screen.getAllByText('Escolha a causa.')).toHaveLength(1);
    expect(screen.getByText('Escolha a causa.').closest('td')).toBe(causa.closest('td'));
    expect(screen.getByLabelText(/^(Quantidade|Devolver).*Camisa/).getAttribute('aria-invalid')).toBeNull();
  });

  it('UC-DVREG-32 · resolução já escolhida: o Financeiro pede os pontos marcados, e não a resolução', () => {
    const p = props({ motivo: 'defeito' });
    p.rascunho.itens[0]!.causa = null as never;
    render(<OcorrenciaRegistrar {...(p as never)} />);
    const aviso = () => document.querySelector('[data-contract="falta-para-o-financeiro"]')?.textContent ?? '';
    expect(aviso()).toContain('Complete os pontos marcados nos itens');
    expect(aviso()).not.toContain('Escolha a resolução');
    fireEvent.click(screen.getByRole('button', { name: 'Limpar' }));
    expect(aviso()).toContain('Escolha a resolução dos itens');
  });

  it('UC-DVREG-33 · no celular o item é um quadro: sem cabeçalho de tabela e com o rótulo em cada campo', () => {
    render(<OcorrenciaRegistrar {...(props({ motivo: 'defeito' }) as never)} />);
    const linha = document.querySelector('[data-contract="linha"]') as HTMLElement;
    expect(linha.className).toContain('max-sm:grid');
    expect(linha.closest('table')?.querySelector('thead')?.className).toContain('max-sm:hidden');
    for (const [campo, rotulo] of [[/^Resolução de/, 'Resolução'], [/^Causa de/, 'Motivo,_causa_e_destino'], [/^Quantidade de/, 'Quantidade']] as const) {
      expect(screen.getAllByLabelText(campo)[0]!.closest('td')?.className).toContain(`max-sm:before:content-['${rotulo}']`);
    }
    expect(linha.querySelector('[data-contract="valor-item"]')?.className).toContain("max-sm:before:content-['Valor']");
  });
});

/** Escolhe no Select (Radix) pelo teclado, como o jsdom aceita. */
function escolher(campo: RegExp, opcao: string) {
  fireEvent.keyDown(screen.getByLabelText(campo), { key: 'Enter' });
  fireEvent.keyDown(screen.getByRole('option', { name: opcao }), { key: 'Enter' });
}

describe('Registrar · prazo da troca (UC-DVREG-21)', () => {
  it('UC-DVREG-21 · desistência fora do prazo: avisa e desliga Concluir para quem não é administrador', () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });
    render(<OcorrenciaRegistrar {...props()} />);

    expect(screen.getByText('Troca fora do prazo.')).not.toBeNull();
    expect(screen.getByText(/vale até 7 dias da venda, e esta tem 10/)).not.toBeNull();
    expect(document.querySelector('[data-contract="fora-do-prazo"]')).not.toBeNull();
    expect(botaoConcluir().disabled).toBe(true);
  });

  it('UC-DVREG-21 · o administrador vê o aviso, mas Concluir fica ligado', () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });
    render(<OcorrenciaRegistrar {...props({ troca: { pode_fora_do_prazo: true } })} />);

    expect(screen.getByText(/Você é administrador: pode concluir assim mesmo/)).not.toBeNull();
    expect(document.querySelector('[data-contract="fora-do-prazo"]')).toBeNull();
    expect(botaoConcluir().disabled).toBe(false);
  });

  it('UC-DVREG-21 · defeito não tem o prazo da loja: sem aviso — controle negativo', () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });
    render(<OcorrenciaRegistrar {...props({ motivo: 'defeito' })} />);

    expect(screen.queryByText('Troca fora do prazo.')).toBeNull();
    expect(botaoConcluir().disabled).toBe(false);
  });
});

describe('Registrar · troca no balcão (UC-DVREG-23)', () => {
  it('UC-DVREG-23 · com vale-troca, concluir abre a venda da troca no caixa com o cliente', async () => {
    enviar.mockImplementation(async (url: string) =>
      url.endsWith('/concluir')
        ? {
            ok: true,
            mensagem: 'Ocorrência concluída.',
            dados: {
              mensagem: 'Ocorrência concluída.',
              ocorrencia: { id: 55, numero: 'DV-0055', estado: 'concluida', antes_imposto: 100, imposto: 0, desconto: 0, total: 100 },
            },
          }
        : { ok: false, mensagem: 'sem prévia' },
    );
    render(<OcorrenciaRegistrar {...props({ troca: { vencido: false } })} />);

    const opcao = document.querySelector('[data-contract="abrir-troca"]');
    expect(opcao).not.toBeNull();
    expect(screen.getByLabelText('Abrir a venda da troca ao concluir').getAttribute('data-state')).toBe('checked');

    fireEvent.click(botaoConcluir());
    await waitFor(() => expect(visit).toHaveBeenCalledWith('/pos/create?contact_id=4321&origem=devolucao_troca:55'));
  });

  it('UC-DVREG-23 · sem caixa aberto, a venda da troca abre em /sells/create com o cliente', async () => {
    enviar.mockImplementation(async (url: string) =>
      url.endsWith('/concluir')
        ? { ok: true, mensagem: 'ok', dados: { mensagem: 'ok', ocorrencia: { id: 56, numero: 'DV-0056', estado: 'concluida', antes_imposto: 100, imposto: 0, desconto: 0, total: 100 } } }
        : { ok: false, mensagem: 'sem prévia' },
    );
    render(<OcorrenciaRegistrar {...props({ troca: { vencido: false, venda_url: '/sells/create' } })} />);

    fireEvent.click(botaoConcluir());
    await waitFor(() => expect(visit).toHaveBeenCalledWith('/sells/create?contact_id=4321&origem=devolucao_troca:56'));
  });

  it('UC-DVREG-23 · quem não pode vender não recebe a opção', () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });
    render(<OcorrenciaRegistrar {...props({ troca: { vencido: false, venda_url: null } })} />);

    expect(document.querySelector('[data-contract="abrir-troca"]')).toBeNull();
  });

  it('UC-DVREG-23 · sem cliente identificado, a opção não aparece — controle negativo', () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });
    render(<OcorrenciaRegistrar {...props({ troca: { vencido: false, contact_id: null } })} />);

    expect(document.querySelector('[data-contract="abrir-troca"]')).toBeNull();
  });
});

describe('Refação no setor (UC-DVREG-22 · UC-DVOC-34)', () => {
  it('UC-DVREG-22 · venda de OS da Oficina: a refação avisa que abre a OS de garantia lá e cobra na própria OS', () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });
    const p = props({ setor: 'Oficina', troca: { vencido: false } });
    p.rascunho.itens[0] = { ...p.rascunho.itens[0]!, resolucao: 'refazer' as never, motivo: 'defeito' };
    (p.rascunho as { refacao_tipo: string | null }).refacao_tipo = 'cobravel';
    p.rascunho.refacao_motivo = 'Defeito de produção';
    render(<OcorrenciaRegistrar {...p} />);

    expect(screen.getByText(/A venda veio de uma OS da Oficina: a refação abre uma OS de garantia lá, ligada à original, e é cobrada pela própria OS/)).not.toBeNull();
    expect(screen.getByText('Cobrável · na própria OS')).not.toBeNull();
    expect(screen.queryByText('Cobrável · venda nova')).toBeNull();
  });

  it('UC-DVREG-22 · venda comum: a refação segue pela Produção e a venda nova — controle negativo', () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });
    const p = props({ troca: { vencido: false } });
    p.rascunho.itens[0] = { ...p.rascunho.itens[0]!, resolucao: 'refazer' as never, motivo: 'defeito' };
    render(<OcorrenciaRegistrar {...p} />);

    expect(screen.queryByText(/A venda veio de uma OS da/)).toBeNull();
    expect(screen.getByText('Cobrável · venda nova')).not.toBeNull();
  });

  it('UC-DVOC-34 · a gaveta mostra a OS de garantia na Oficina, com link e etapa, sem venda nova', () => {
    render(
      <RefazerAbaterDaGaveta
        ocorrenciaId={55}
        refacao={{
          tipo: 'cobravel',
          motivo: 'Barulho no freio',
          ordens: [],
          venda: null,
          os_setor: { modulo: 'oficina', rotulo: 'Oficina', id: 812, numero: 'OS-00812', situacao: 'Recepção', url: '/oficina-auto/ordens-servico/812' },
          pendente: false,
        }}
        notaCredito={null}
        produtos={{}}
        podeGerar={false}
        onMudou={() => undefined}
      />,
    );

    const bloco = document.querySelector('[data-contract="refacao-os-setor"]');
    expect(bloco?.textContent).toContain('OS de garantia na Oficina');
    expect(bloco?.textContent).toContain('Recepção');
    expect(screen.getByText('OS-00812').closest('a')?.getAttribute('href')).toBe('/oficina-auto/ordens-servico/812');
    expect(screen.getByText(/Cobrável · na própria OS/)).not.toBeNull();
    // Sem a venda em rascunho paralela (e sem o aviso de que ela falta).
    expect(document.querySelector('[data-contract="refacao-venda"]')).toBeNull();
    expect(screen.queryByText(/venda nova da refação ainda não foi criada/)).toBeNull();
  });
});

describe('Destinos · prazo da troca (UC-DVDES-05)', () => {
  const base = { motivos: [], locais: [], credito_meses: 6, alcada_valor: null, inspecao_obrigatoria: false };

  it('UC-DVDES-05 · vazio = sem prazo; 400 é recusado; 7 salva e manda troca_dias', async () => {
    enviar.mockResolvedValue({ ok: true, mensagem: 'Salvo.', dados: { motivos: [], credito_meses: 6, troca_dias: 7, alcada_valor: null, inspecao_obrigatoria: false } });
    render(<OcorrenciaDestinos {...base} troca_dias={null} />);

    const campo = screen.getByLabelText('Prazo da troca por desistência (dias)') as HTMLInputElement;
    expect(campo.value).toBe('');
    expect(campo.placeholder).toBe('Sem prazo');
    const salvar = document.querySelector('[data-contract="salvar"]') as HTMLButtonElement;
    expect(salvar.disabled).toBe(true); // nada mudou

    fireEvent.change(campo, { target: { value: '400' } });
    expect(screen.getByText(/Informe de 1 a 365 dias/)).not.toBeNull();
    expect(salvar.disabled).toBe(true);

    fireEvent.change(campo, { target: { value: '7' } });
    expect(salvar.disabled).toBe(false);
    fireEvent.click(salvar);
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/configuracao', 'PUT', { regras: [], credito_meses: 6, troca_dias: 7, alcada_valor: null, inspecao_obrigatoria: false }),
    );
  });

  it('UC-DVDES-05 · apagar o prazo salvo manda null (volta a não ter prazo)', async () => {
    enviar.mockResolvedValue({ ok: true, mensagem: 'Salvo.', dados: { motivos: [], credito_meses: 6, troca_dias: null, alcada_valor: null, inspecao_obrigatoria: false } });
    render(<OcorrenciaDestinos {...base} troca_dias={7} />);

    fireEvent.change(screen.getByLabelText('Prazo da troca por desistência (dias)'), { target: { value: '' } });
    fireEvent.click(document.querySelector('[data-contract="salvar"]') as HTMLButtonElement);
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/configuracao', 'PUT', { regras: [], credito_meses: 6, troca_dias: null, alcada_valor: null, inspecao_obrigatoria: false }),
    );
  });
});
