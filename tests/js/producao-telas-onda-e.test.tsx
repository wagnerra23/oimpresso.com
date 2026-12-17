// Onda E (2026-12-14) · estados das telas da Produção que não dependem do servidor: erro de carga, vazio, botão ocupado,
// câmera negada e custo-hora com erro. Fonte: os casos.md de Quadro, Linha, Roteiros, Postos e Apontamento
// (Modules/Producao/Resources/js/Pages/Producao/<Tela>/Index.casos.md).
//
// O que mede: os pedaços que as telas montam (`ErroAoCarregar` + `useFalhaDoDeferido` com a lista de props de cada
// tela, `QuadroVazio`, `RoteiroVazio`, `CustoPessoa`, `avisoDaCamera`, `useUmPorVez`), com os eventos reais do Inertia.
// CONTROLE: prop já carregada não vira erro; o segundo envio só é recusado enquanto o primeiro não voltou.
// O que NÃO prova: a tela inteira montada (o `<Deferred>` pede o contexto de página do Inertia); o encaixe de cada
// pedaço na tela se confere no smoke pós-deploy. O servidor está nos Pest (ProducaoTelasNoArContratoTest).
import { act, fireEvent, render, renderHook, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { router } from '@inertiajs/react';

type Visita = { onStart?: () => void; onError?: (e: Record<string, string>) => void; onFinish?: () => void };
const puts: Array<{ url: string; dados: Record<string, unknown>; opcoes: Visita }> = [];
const reloads: Array<{ only: string[] }> = [];

import ErroAoCarregar from '../../Modules/Producao/Resources/js/Pages/Producao/_components/ErroAoCarregar';
import { useFalhaDoDeferido } from '../../Modules/Producao/Resources/js/Pages/Producao/_lib/falhaDoDeferido';
import QuadroVazio from '../../Modules/Producao/Resources/js/Pages/Producao/Quadro/_components/QuadroVazio';
import RoteiroVazio from '../../Modules/Producao/Resources/js/Pages/Producao/Roteiros/_components/RoteiroVazio';
import CustoPessoa from '../../Modules/Producao/Resources/js/Pages/Producao/Postos/_components/CustoPessoa';
import { CAMERA_FALHOU, CAMERA_NEGADA, avisoDaCamera } from '../../Modules/Producao/Resources/js/Pages/Producao/Apontamento/_lib/camera';
import { useUmPorVez } from '../../Modules/Producao/Resources/js/Pages/Producao/Apontamento/_lib/umPorVez';

beforeEach(() => {
  puts.length = 0;
  reloads.length = 0;
  // O router real escuta os eventos (`router.on`); só o que iria ao servidor é interceptado.
  vi.spyOn(router, 'reload').mockImplementation(((o: { only: string[] }) => { reloads.push(o); }) as never);
  vi.spyOn(router, 'put').mockImplementation(((url: string, dados: Record<string, unknown>, opcoes: Visita) => { puts.push({ url, dados, opcoes }); }) as never);
});

function Tela({ props, titulo, ausente }: { props: string[]; titulo: string; ausente: boolean }) {
  const { falhou, tentarDeNovo } = useFalhaDoDeferido(props, ausente);
  return falhou ? <ErroAoCarregar titulo={titulo} tentarDeNovo={tentarDeNovo} /> : <p>carregando</p>;
}

const falharCarga = () => {
  const ev = new CustomEvent('inertia:httpException', { cancelable: true, detail: { response: { status: 500 } } });
  act(() => { document.dispatchEvent(ev); });
  return ev;
};

// As listas são as que cada tela passa ao hook (Index.tsx de cada uma).
const TELAS: Array<[string, string, string[]]> = [
  ['UC-PCQUA-01', 'Não foi possível carregar o quadro', ['cartoes', 'midias', 'pessoas']],
  ['UC-PCLIN-02', 'Não foi possível carregar a linha do tempo', ['linha', 'eventos']],
  ['UC-PCROT-13', 'Não foi possível carregar os roteiros', ['roteiros', 'postos']],
  ['UC-PCPOS-03', 'Não foi possível carregar os cadastros', ['postos', 'ferramentas', 'colaboradores', 'usuarios']],
  ['UC-PCAPA-06', 'Não foi possível carregar suas etapas', ['etapas', 'rodando', 'motivos', 'motivos_refugo', 'materiais', 'artes', 'rascunho_jana']],
];

describe('carga que falha vira erro com "Tentar de novo"', () => {
  it.each(TELAS)('%s · %s, e o botão pede de novo só as props da tela', (_uc, titulo, props) => {
    render(<Tela props={props} titulo={titulo} ausente />);
    const ev = falharCarga();
    expect(screen.getByText(titulo)).toBeTruthy();
    expect(screen.getByText(/Nada foi alterado\./)).toBeTruthy();
    expect(ev.defaultPrevented).toBe(true);
    fireEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));
    expect(reloads).toEqual([{ only: props }]);
    expect(screen.getByText('carregando')).toBeTruthy();
  });

  it('CONTROLE: com as props já carregadas, o mesmo 500 não vira erro', () => {
    render(<Tela props={['cartoes', 'midias', 'pessoas']} titulo="Não foi possível carregar o quadro" ausente={false} />);
    const ev = falharCarga();
    expect(screen.getByText('carregando')).toBeTruthy();
    expect(ev.defaultPrevented).toBe(false);
  });
});

describe('UC-PCQUA-02 · quadro vazio diz de onde a OS vem', () => {
  it('explica o Criar OS da venda e leva a Vendas e a Roteiros', () => {
    render(<QuadroVazio />);
    expect(screen.getByText('Nenhuma OS em produção agora')).toBeTruthy();
    expect(screen.getByText(/Criar OS → 1 OS por produto/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Ir para Vendas' }).getAttribute('href')).toBe('/sells');
    expect(screen.getByRole('link', { name: 'Ver roteiros' }).getAttribute('href')).toBe('/producao/roteiros');
  });
});

describe('UC-PCROT-14 · sem roteiro, o vazio leva ao próximo passo', () => {
  it('com posto, o vazio abre o roteiro novo', () => {
    const onNovo = vi.fn();
    render(<RoteiroVazio temPostos onNovo={onNovo} />);
    fireEvent.click(screen.getByRole('button', { name: /Novo roteiro/ }));
    expect(onNovo).toHaveBeenCalledOnce();
    expect(screen.queryByText('Cadastre os postos primeiro')).toBeNull();
  });

  it('sem posto, manda cadastrar os postos primeiro', () => {
    render(<RoteiroVazio temPostos={false} onNovo={vi.fn()} />);
    expect(screen.getByText('Cadastre os postos primeiro')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Ir para Postos e cadastros' }).getAttribute('href')).toBe('/producao/postos');
    expect(screen.queryByRole('button', { name: /Novo roteiro/ })).toBeNull();
  });
});

describe('UC-PCPOS-02 · custo-hora da pessoa', () => {
  const pessoa = { id: 5, nome: 'Operador Teste', custo_hora: null };

  it('envia com ponto decimal, fica "Salvando…" e mostra o erro do servidor na linha', () => {
    render(<ul><CustoPessoa c={pessoa} /></ul>);
    const campo = screen.getByRole('textbox', { name: 'Custo-hora de Operador Teste' });
    fireEvent.change(campo, { target: { value: '12,5' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(puts).toHaveLength(1);
    expect(puts[0].url).toBe('/producao/colaboradores/5/custo-hora');
    expect(puts[0].dados).toEqual({ custo_hora: '12.5' });
    act(() => puts[0].opcoes.onStart?.());
    const ocupado = screen.getByRole('button', { name: 'Salvando…' }) as HTMLButtonElement;
    expect(ocupado.disabled).toBe(true);
    act(() => { puts[0].opcoes.onError?.({ custo_hora: 'O custo-hora deve ficar entre os limites.' }); puts[0].opcoes.onFinish?.(); });
    expect(screen.getByRole('alert').textContent).toBe('O custo-hora deve ficar entre os limites.');
    expect(campo.getAttribute('aria-invalid')).toBe('true');
    expect((screen.getByRole('button', { name: 'Salvar' }) as HTMLButtonElement).disabled).toBe(false);
  });

  it('CONTROLE: sem valor não envia', () => {
    render(<ul><CustoPessoa c={pessoa} /></ul>);
    expect((screen.getByRole('button', { name: 'Salvar' }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.queryByRole('alert')).toBeNull();
  });
});

describe('UC-PCAPA-05 · câmera negada vira aviso', () => {
  it('permissão negada pede para liberar a câmera; outra falha manda digitar o código', () => {
    expect(avisoDaCamera(new DOMException('negado', 'NotAllowedError'))).toBe(CAMERA_NEGADA);
    expect(avisoDaCamera(new DOMException('inseguro', 'SecurityError'))).toBe(CAMERA_NEGADA);
    expect(avisoDaCamera(new DOMException('presa', 'NotReadableError'))).toBe(CAMERA_FALHOU);
    expect(avisoDaCamera(undefined)).toBe(CAMERA_FALHOU);
  });
});

describe('UC-PCAPA-04 · um apontamento por vez', () => {
  it('o toque duplo antes da resposta não manda o segundo envio', async () => {
    const { result } = renderHook(() => useUmPorVez());
    let soltar: (v: boolean) => void = () => undefined;
    const envio = vi.fn(() => new Promise<boolean>((ok) => { soltar = ok; }));
    let primeiro: Promise<boolean> = Promise.resolve(false);
    let segundo: Promise<boolean> = Promise.resolve(true);
    act(() => {
      primeiro = result.current.umPorVez(envio, false);
      segundo = result.current.umPorVez(envio, false);
    });
    expect(envio).toHaveBeenCalledOnce();
    expect(result.current.ocupado).toBe(true);
    await expect(segundo).resolves.toBe(false);
    await act(async () => { soltar(true); await primeiro; });
    await expect(primeiro).resolves.toBe(true);
    expect(result.current.ocupado).toBe(false);
  });

  it('CONTROLE: depois da resposta, o próximo envio passa (e o erro também solta a trava)', async () => {
    const { result } = renderHook(() => useUmPorVez());
    await act(async () => { await expect(result.current.umPorVez(() => Promise.reject(new Error('rede')), false)).rejects.toThrow('rede'); });
    const envio = vi.fn(() => Promise.resolve(true));
    let r = false;
    await act(async () => { r = await result.current.umPorVez(envio, false); });
    expect(r).toBe(true);
    expect(envio).toHaveBeenCalledOnce();
  });
});
