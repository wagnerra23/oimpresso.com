/**
 * Devolução V3.2 · onda 5 · aprovação por valor (alçada) e inspeção no recebimento — o que a TELA faz.
 *
 * @covers-us UC-DVREG-24 UC-DVREG-25 UC-DVOC-35 UC-DVOC-36 UC-DVDES-06
 *
 * O Pest (DevolucaoAlcadaInspecaoOnda5Test) prova o servidor: 422 acima do limite, aprovar só quem
 * pode, avariado em Perdas, laudo obrigatório. Aqui é o que o operador vê e clica: Concluir desligado
 * e "Pedir aprovação" acima do limite, o laudo da inspeção indo no pedido, a aprovação e a inspeção
 * na gaveta e os dois campos novos na configuração.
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
import { AprovacaoDaGaveta, InspecaoDaGaveta } from '@/Pages/SellReturn/Ocorrencias/_components/AlcadaEInspecaoDaGaveta';

afterEach(() => {
  cleanup();
  visit.mockReset();
  enviar.mockReset();
});

/** Venda de 10 placas a 100,00 e um rascunho que devolve 1 por DESISTÊNCIA. */
function props(over: { troca?: Record<string, unknown>; motivo?: string; setor?: string | null; aprovacao?: Record<string, unknown> | null; inspecao?: Record<string, unknown> | null } = {}) {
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
          motivo: over.motivo ?? 'defeito',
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
      vencido: false,
      pode_fora_do_prazo: false,
      motivos_com_prazo: ['desistencia'],
      contact_id: 4321,
      ...over.troca,
    },
    aprovacao:
      over.aprovacao === null
        ? undefined
        : { limite: null, pode_aprovar: false, pedida_em: null, aprovada_em: null, aprovada_total: null, ...over.aprovacao },
    inspecao:
      over.inspecao === null
        ? undefined
        : {
            obrigatoria: false,
            condicoes: [
              { valor: 'conforme', rotulo: 'Conforme' },
              { valor: 'avariado', rotulo: 'Avariado' },
              { valor: 'sem_defeito', rotulo: 'Sem defeito constatado' },
            ],
            ...over.inspecao,
          },
  };
}

const botaoConcluir = () => document.querySelector('[data-contract="concluir"]') as HTMLButtonElement;
const semPrevia = () => enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });

describe('Registrar · aprovação por valor (UC-DVREG-24)', () => {
  it('UC-DVREG-24 · 100,00 acima do limite de 50,00: Concluir desligado, aviso e "Pedir aprovação"', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ aprovacao: { limite: 50 } })} />);

    expect(botaoConcluir().disabled).toBe(true);
    expect(document.querySelector('[data-contract="acima-do-limite"]')?.textContent).toMatch(/passa do limite/);
    expect(document.querySelector('[data-contract="pedir-aprovacao"]')).not.toBeNull();
  });

  it('UC-DVREG-24 · "Pedir aprovação" salva o rascunho com pedir_aprovacao', async () => {
    enviar.mockImplementation(async (url: string) =>
      url.endsWith('/rascunho')
        ? {
            ok: true,
            mensagem: 'Rascunho salvo; aprovação pedida.',
            dados: { ocorrencia: { id: 77, numero: 'DV-0077', estado: 'rascunho', antes_imposto: 100, imposto: 0, desconto: 0, total: 100 } },
          }
        : { ok: false, mensagem: 'sem prévia' },
    );
    render(<OcorrenciaRegistrar {...props({ aprovacao: { limite: 50 } })} />);

    fireEvent.click(document.querySelector('[data-contract="pedir-aprovacao"]') as HTMLButtonElement);
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/venda/501/rascunho', 'POST', expect.objectContaining({ rascunho_id: 77, pedir_aprovacao: true })),
    );
    await waitFor(() => expect(screen.getByText('Pedir aprovação de novo')).not.toBeNull());
  });

  it('UC-DVREG-24 · quem aprova conclui direto; rascunho aprovado até 100,00 também — controles negativos', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ aprovacao: { limite: 50, pode_aprovar: true } })} />);
    expect(botaoConcluir().disabled).toBe(false);
    expect(document.querySelector('[data-contract="pedir-aprovacao"]')).toBeNull();
    cleanup();

    render(<OcorrenciaRegistrar {...props({ aprovacao: { limite: 50, aprovada_em: '2026-12-09 10:00:00', aprovada_total: 100 } })} />);
    expect(botaoConcluir().disabled).toBe(false);
    expect(document.querySelector('[data-contract="acima-do-limite"]')).toBeNull();
  });

  it('UC-DVREG-24 · sem limite na empresa: nada muda — controle negativo', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ aprovacao: null })} />);
    expect(botaoConcluir().disabled).toBe(false);
    expect(document.querySelector('[data-contract="pedir-aprovacao"]')).toBeNull();
  });
});

describe('Registrar · inspeção no recebimento (UC-DVREG-25)', () => {
  it('UC-DVREG-25 · com a mercadoria na mão, o item que volta ganha o laudo; obrigatória sem laudo desliga Concluir', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ inspecao: { obrigatoria: true } })} />);

    expect(document.querySelectorAll('[data-contract="inspecao-item"]').length).toBe(1);
    expect(screen.getByText('Inspeção no recebimento (obrigatória)')).not.toBeNull();
    expect(document.querySelector('[data-contract="falta-laudo"]')).not.toBeNull();
    expect(botaoConcluir().disabled).toBe(true);
  });

  it('UC-DVREG-25 · aguardando o recebimento não pede laudo agora (é dado na gaveta)', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ inspecao: { obrigatoria: true } })} />);

    fireEvent.click(screen.getByLabelText('A mercadoria já está aqui'));
    expect(document.querySelector('[data-contract="inspecao"]')).toBeNull();
    expect(botaoConcluir().disabled).toBe(false);
  });

  it('UC-DVREG-25 · inspeção opcional: concluir sem laudo manda o pedido sem laudo — controle negativo', async () => {
    enviar.mockResolvedValue({ ok: false, mensagem: 'recusado' });
    render(<OcorrenciaRegistrar {...props()} />);

    expect(botaoConcluir().disabled).toBe(false);
    fireEvent.click(botaoConcluir());
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/venda/501/concluir', 'POST', expect.objectContaining({ inspecao: {} })),
    );
  });
});

describe('Registrar · peça com defeito não volta para a arara (UC-VLOJ-808)', () => {
  const escolher = (rotulo: string | RegExp, opcao: string | RegExp) => {
    fireEvent.keyDown(screen.getByLabelText(rotulo), { key: 'Enter' });
    fireEvent.click(screen.getByRole('option', { name: opcao }));
  };
  const conferencia = () => (document.body.textContent ?? '').replace(/\s/g, ' ');

  it('UC-VLOJ-808 · escolher o motivo põe Perdas no depósito, e a pessoa pode trocar', () => {
    semPrevia();
    const p = props({ motivo: 'desistencia' });
    p.motivos[0] = { ...p.motivos[0]!, destino_tipo: 'perda' as never };
    render(<OcorrenciaRegistrar {...p} />);
    expect(conferencia()).toContain('1,00 un de Camisa → Loja');
    escolher(/^Motivo/, 'Defeito');
    expect(conferencia()).toContain('1,00 un de Camisa → Perdas');
    expect(conferencia()).toContain('Item vai para Perdas.');
    escolher(/^Depósito de Camisa/, /Loja/);
    expect(conferencia()).toContain('1,00 un de Camisa → Loja');
  });

  it('UC-VLOJ-808 · laudo "Avariado": a conferência diz Perdas, e não o depósito que não vai ser usado', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ motivo: 'desistencia' })} />);
    escolher('Inspeção de Camisa', 'Avariado');
    expect(conferencia()).toContain('1,00 un de Camisa → Perdas');
    expect(conferencia()).not.toContain('1,00 un de Camisa → Loja');
  });
});

describe('Gaveta · aprovação e inspeção (UC-DVOC-35 · UC-DVOC-36)', () => {
  const aprovacao = { limite: 150, exige: true, pode_aprovar: true, pedida_em: '2026-12-09 09:00:00', aprovada_em: null, aprovada_total: null, aprovada: false };

  it('UC-DVOC-35 · rascunho acima do limite: mostra o pedido e "Aprovar devolução" para quem aprova', () => {
    const onAprovar = vi.fn();
    render(<AprovacaoDaGaveta aprovacao={aprovacao} podeAprovar enviando={false} onAprovar={onAprovar} />);

    expect(screen.getByText(/Passa do limite de/)).not.toBeNull();
    expect(screen.getByText(/Pedida em 09\/12\/2026/)).not.toBeNull();
    fireEvent.click(screen.getByText('Aprovar devolução'));
    expect(onAprovar).toHaveBeenCalledTimes(1);
  });

  it('UC-DVOC-35 · quem não aprova não vê o botão; aprovada mostra até quanto — controles negativos', () => {
    render(<AprovacaoDaGaveta aprovacao={aprovacao} podeAprovar={false} enviando={false} onAprovar={vi.fn()} />);
    expect(screen.queryByText('Aprovar devolução')).toBeNull();
    cleanup();

    render(
      <AprovacaoDaGaveta
        aprovacao={{ ...aprovacao, aprovada: true, aprovada_em: '2026-12-09 10:00:00', aprovada_total: 200 }}
        podeAprovar={false}
        enviando={false}
        onAprovar={vi.fn()}
      />,
    );
    expect(document.querySelector('[data-contract="aprovada"]')?.textContent).toMatch(/Aprovada em 09\/12\/2026/);
  });

  it('UC-DVOC-36 · a inspeção da gaveta lista os itens que voltam e devolve a observação digitada', () => {
    const onChange = vi.fn();
    render(
      <InspecaoDaGaveta
        inspecao={{ obrigatoria: true, condicoes: [{ valor: 'conforme', rotulo: 'Conforme' }] }}
        itens={[{ id: 31, produto: 'Camisa' }]}
        laudos={{ 31: { condicao: 'avariado', obs: '' } }}
        onChange={onChange}
      />,
    );

    expect(screen.getByText('Inspeção no recebimento (obrigatória)')).not.toBeNull();
    expect(document.querySelector('[data-contract="inspecao-avariado"]')).not.toBeNull();
    fireEvent.change(screen.getByLabelText('Observação da inspeção de Camisa'), { target: { value: 'Rasgado' } });
    expect(onChange).toHaveBeenCalledWith(31, { condicao: 'avariado', obs: 'Rasgado' });
  });
});

describe('Destinos · alçada e inspeção (UC-DVDES-06)', () => {
  const base = { motivos: [], locais: [], credito_meses: 6, troca_dias: null };

  it('UC-DVDES-06 · limite 150 e inspeção obrigatória vão no PUT; zero é recusado', async () => {
    enviar.mockResolvedValue({
      ok: true,
      mensagem: 'Salvo.',
      dados: { motivos: [], credito_meses: 6, troca_dias: null, alcada_valor: 150, inspecao_obrigatoria: true },
    });
    render(<OcorrenciaDestinos {...base} alcada_valor={null} inspecao_obrigatoria={false} />);

    const campo = screen.getByLabelText('Pedir aprovação acima de') as HTMLInputElement;
    expect(campo.placeholder).toBe('Sem aprovação');
    const salvar = document.querySelector('[data-contract="salvar"]') as HTMLButtonElement;

    fireEvent.change(campo, { target: { value: '0' } });
    expect(screen.getByText(/Informe um valor maior que zero/)).not.toBeNull();
    expect(salvar.disabled).toBe(true);

    fireEvent.change(campo, { target: { value: '150' } });
    fireEvent.click(screen.getByLabelText('Inspeção obrigatória: nenhum item volta sem laudo'));
    fireEvent.click(salvar);
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/configuracao', 'PUT', {
        regras: [],
        credito_meses: 6,
        troca_dias: null,
        alcada_valor: 150,
        inspecao_obrigatoria: true,
      }),
    );
  });
});
