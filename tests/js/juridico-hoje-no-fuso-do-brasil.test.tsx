// Jurídico e Direitos — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-DRD-11 (Dossiê), UC-JURC-14 e UC-ESCAS-11 (caso do associado e do escritório). Protocolo, decisão e início do prazo nasciam com a data de amanhã.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/juridico-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { HOJE, campo, noiteEmBrasilia, ultimoEnvio } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());

import Dossie from '@/Pages/Direitos/Dossie';
import { NovoPrazo } from '@/Pages/Juridico/_components/AcoesDoCaso';

const pedido = (situacao: string, rotulo: string) => ({
  id: 3, tipo: 'bpc', tipo_rotulo: 'BPC', orgao: 'INSS', protocolo: null, situacao: 'preparando', situacao_rotulo: 'Preparando',
  resultado: null, protocolado_em: null, pericia_em: null, pericia_local: null, decidido_em: null, prazo_recurso_ate: null,
  avisar_whatsapp: false, eventos: [], seguintes: [{ situacao, rotulo }],
});

function abrirMudanca(situacao: string, rotulo: string) {
  render(
    <Dossie
      {...({
        plano: { id: 9, titulo: 'Plano', linha: 'Linha', paciente: 'Paciente Fictício', situacao: 'ativo' }, laudos: [], documentos: [],
        modelos: [], tipos: [], aviso: '', exportacao: { autorizado: false }, pedidos: [pedido(situacao, rotulo)],
      } as never)}
    />,
  );
  fireEvent.click(screen.getByRole('button', { name: 'Mudar situação' }));
}

describe('Jurídico e Direitos · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-DRD-11');

  it('UC-DRD-11 o protocolo é enviado com a data de hoje e não aceita amanhã', () => {
    abrirMudanca('protocolado', 'Protocolado');
    expect(campo('dr-prot-em').value).toBe(HOJE);
    expect(campo('dr-prot-em').max).toBe(HOJE);
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(ultimoEnvio()).toMatchObject({ url: '/meus-direitos/pedidos/3/situacao', dados: { protocolado_em: HOJE } });
  });

  it('UC-DRD-11 a decisão sugere a data de hoje e não aceita amanhã', () => {
    abrirMudanca('decidido', 'Decidido');
    expect(campo('dr-dec-em').value).toBe(HOJE);
    expect(campo('dr-dec-em').max).toBe(HOJE);
  });

  it('UC-JURC-14 UC-ESCAS-11 o prazo novo conta a partir de hoje', () => {
    render(<NovoPrazo casoId={5} tipos={[{ valor: 'recurso', rotulo: 'Recurso', contagem: 'corridos' }] as never} />);
    expect(campo('jr-prazo-inicio').value).toBe(HOJE);
    fireEvent.change(campo('jr-prazo-desc'), { target: { value: 'Recurso' } });
    fireEvent.click(screen.getByRole('button', { name: /Incluir prazo/ }));
    expect(ultimoEnvio()).toMatchObject({ url: '/juridico/casos/5/prazos', dados: { inicio: HOJE } });
  });
});
