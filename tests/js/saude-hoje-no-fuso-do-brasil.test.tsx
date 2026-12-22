// Telas de saúde — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-EFA-09, UC-LC-04, UC-MEDP-20, UC-NUTP-10, UC-PSIP-09 e UC-TOP-09. Medida, escala, atestado e registro nasciam com a data de amanhã, que o servidor recusa.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/saude-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { HOJE, campo, noiteEmBrasilia, ultimoEnvio } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());

import { BateriaTestes } from '@/Pages/EducacaoFisica/_components/Bateria';
import LinhaCuidadoIndex from '@/Pages/LinhaCuidado/Index';
import DocumentosMedicos from '@/Pages/Medicina/_components/DocumentosMedicos';
import ProntuarioMedico from '@/Pages/Medicina/Prontuario';
import { PlanoAlimentarNutricao } from '@/Pages/Nutricao/_components/PlanoAlimentar';
import { TelenutricaoNutricao } from '@/Pages/Nutricao/_components/Telenutricao';
import ProntuarioNutricao from '@/Pages/Nutricao/Prontuario';
import { DocumentosPaciente } from '@/Pages/Psicologia/_components/Documentos';
import { EscalasPaciente } from '@/Pages/Psicologia/_components/Escalas';
import PsicologiaPaciente from '@/Pages/Psicologia/Paciente';
import ProntuarioTo from '@/Pages/TerapiaOcupacional/ProntuarioTo';

vi.setConfig({ testTimeout: 20_000 });

const clicar = (nome: string | RegExp) => fireEvent.click(screen.getByRole('button', { name: nome }));
const enviarForm = (nome: string) => fireEvent.submit(screen.getByRole('form', { name: nome }));
const plano = { id: 9, titulo: 'Plano', linha: 'Linha', paciente: 'Paciente Fictício', situacao: 'ativo', inicio: '2026-12-01' };
const termo = { versao: '1', texto: 'Texto', aceite: null };

describe('Saúde · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-EFA-09');

  it('UC-EFA-09 a bateria de testes é enviada com a data de hoje', () => {
    render(<BateriaTestes planoId={9} baterias={[]} reavaliacao="sem_bateria" podeAplicar />);
    clicar('Aplicar bateria');
    expect(campo('ef-bat-data').value).toBe(HOJE);
    enviarForm('Registrar bateria de testes');
    expect(ultimoEnvio()?.dados.aplicada_em).toBe(HOJE);
  });

  it('UC-LC-04 o plano de cuidado novo começa hoje', () => {
    render(
      <LinhaCuidadoIndex filtros={{ q: '' }} linha={{ id: 1, nome: 'Linha' }} pode_editar ve_carteira pacientes_disponivel planos={[]} pacientes={[]} />,
    );
    clicar(/Novo plano/);
    expect(campo('lc-inicio').value).toBe(HOJE);
  });

  it('UC-MEDP-20 o atestado é enviado com a data de hoje', () => {
    render(<DocumentosMedicos planoId={9} podeEmitir documentos={[]} opcoes={{ kit_exames: [], profissionais: [] }} />);
    clicar(/Atestado/);
    expect(campo('med-at-inicio').value).toBe(HOJE);
    clicar('Emitir atestado');
    expect(ultimoEnvio()).toMatchObject({ url: '/medicina/planos/9/documentos/atestado', dados: { inicio: HOJE } });
  });

  it('UC-MEDP-20 o questionário sugere a data de hoje', () => {
    render(
      <ProntuarioMedico
        {...({
          plano, permissoes: { escrever: true, ler_psiquiatria: false }, eu: null, registros: [], alergias: [], medicamentos: [], escores: [],
          questionarios: { fiqr: { nome: 'FIQR', periodo: '7 dias', opcoes: ['Não', 'Sim'], itens: ['Dor'], maximo: 1 } }, acr: null,
          cid_favoritos: [], memed: { disponivel: false }, publicar: { pode: false, consentido: false }, documentos: [], tipos_documento: {},
          opcoes_documento: { kit_exames: [], profissionais: [] }, historico: [],
        } as never)}
      />,
    );
    clicar('Aplicar');
    expect(campo('med-aplicado').value).toBe(HOJE);
  });

  it('UC-NUTP-10 plano alimentar e recordatório são enviados com a data de hoje', () => {
    render(<PlanoAlimentarNutricao planoId={9} plano={null} recordatorios={[]} podeEscrever tacoLiberada={false} />);
    enviarForm('Prescrever plano alimentar');
    expect(ultimoEnvio()?.dados.vigente_desde).toBe(HOJE);
    enviarForm('Gravar recordatório 24h');
    expect(ultimoEnvio()?.dados.dia).toBe(HOJE);
  });

  it('UC-NUTP-10 o aceite do termo e a prescrição de suplementos são enviados com a data de hoje', () => {
    render(<TelenutricaoNutricao planoId={9} termo={termo} prescricoes={[]} podeEscrever />);
    enviarForm('Registrar aceite do termo');
    expect(ultimoEnvio()?.dados.aceito_em).toBe(HOJE);
    enviarForm('Prescrever suplementos');
    expect(ultimoEnvio()?.dados.prescrito_em).toBe(HOJE);
  });

  it('UC-NUTP-10 a medida nova sugere a data de hoje', () => {
    render(
      <ProntuarioNutricao
        plano={plano} perfil={{ conselho: 'CRN', registro: '1', uf: 'SC', pode_escrever: true }} tipos={[]} registros={[]} medidas={[]}
        recordatorios={[]} plano_alimentar={null} taco_liberada={false} termo_telenutricao={termo} suplementos={[]}
      />,
    );
    clicar('Medida');
    expect(campo('nut-data').value).toBe(HOJE);
  });

  it('UC-PSIP-09 documento e escala são enviados com a data de hoje', () => {
    render(<DocumentosPaciente planoId={9} tipos={{ declaracao: 'Declaração' }} documentos={[]} escrever />);
    clicar('Emitir documento');
    enviarForm('Emitir documento');
    expect(ultimoEnvio()?.dados.emitido_em).toBe(HOJE);
    render(<EscalasPaciente planoId={9} defs={{ phq9: { nome: 'PHQ-9', itens: 1, max_item: 3 } }} aplicadas={[]} escrever />);
    clicar('Aplicar escala');
    enviarForm('Aplicar escala');
    expect(ultimoEnvio()?.dados.aplicada_em).toBe(HOJE);
  });

  it('UC-PSIP-09 o registro privado é enviado com a data de hoje', () => {
    render(
      <PsicologiaPaciente
        caso={{ plano_id: 9, paciente: 'Paciente Fictício', titulo: 'Plano', situacao: 'ativo', inicio: '2026-12-01' }}
        eu={{ id: 1, nome: 'Profissional Fictício', inscricao: 'CRP 1' }} tipos={{ evolucao: 'Evolução' }} evolucao_max={500} registros={[]}
        evolucoes={[]} autorizacoes={[]} psicologos={[]} escalas_disponiveis={{}} escalas={[]} tipos_documento={{}} documentos={[]}
        permissoes={{ escrever: true }} historico={[]}
      />,
    );
    clicar(/Novo registro/);
    enviarForm('Novo registro privado');
    expect(ultimoEnvio()?.dados.atendido_em).toBe(HOJE);
  });

  it('UC-TOP-09 a aplicação do instrumento sugere a data de hoje', () => {
    render(
      <ProntuarioTo
        plano={plano} perfil={{ conselho: 'CREFITO', registro: '1', uf: 'SC', pode_escrever: true }} tipos={[]} registros={[]}
        instrumentos={[{ codigo: 'barthel', rotulo: 'Barthel', maior_e_pior: false, itens: [] }]} aplicacoes={[]} secao={null} modalidades={[]}
        termo={null} pacing={{ periodos: [], bloco_minutos: 30, cota: null, dias: [], alertas: [] }}
      />,
    );
    clicar('Instrumento');
    expect(campo('to-data').value).toBe(HOJE);
  });
});
