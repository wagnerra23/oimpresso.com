// UC-AMB-78 (Public/Membro.casos.md) e UC-PARAAS-11 (ParaOAssociado.casos.md) — busca na lista de
// descontos com parceiros (US-ASSOC-051). A tabela de um parceiro grande passa de 300 serviços:
// a associada procura pela especialidade, com ou sem acento, e pela sigla que a clínica usa.
import { describe, it, expect } from 'vitest';
import { buscarDescontos } from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/buscaDescontos';

const lista = [
  { parceiro: 'Clínica Fixture', tipo: 'consulta', exame: 'REUMATOLOGIA' },
  { parceiro: 'Clínica Fixture', tipo: 'exame', exame: 'RM COLUNA CERVICAL OU DORSAL OU LOMBAR' },
  { parceiro: 'Clínica Fixture', tipo: 'exame', exame: 'ULTRASSOM ABDOME TOTAL' },
  { parceiro: 'Clínica Fixture', tipo: 'exame', exame: 'US GLOBO OCULAR (UM OLHO)' },
  { parceiro: 'Clínica Fixture', tipo: 'exame', exame: 'RAIO-X SIMPLES' },
  { parceiro: 'Clínica Fixture', tipo: 'exame', exame: 'TOMOGRAFIA COMPUTADORIZADA DE ABDOME TOTAL' },
  { parceiro: 'Laboratório Fixture', tipo: 'exame', exame: 'Hemograma' },
  { parceiro: 'Laboratório Fixture', tipo: 'exame', exame: 'Músculo esquelético' },
];
const nomes = (busca: string) => buscarDescontos(lista, busca).map((d) => d.exame);

describe('UC-AMB-78 · UC-PARAAS-11 · busca nos descontos com parceiros', () => {
  it('UC-AMB-78 · busca vazia mostra tudo; sem acento e minúscula acha a especialidade', () => {
    expect(buscarDescontos(lista, '   ')).toHaveLength(lista.length);
    expect(nomes('reumato')).toEqual(['REUMATOLOGIA']);
    expect(nomes('musculo')).toEqual(['Músculo esquelético']);
  });

  it('UC-AMB-78 · entende as siglas da clínica: ressonância acha RM, ultrassom acha US, raio x e tomografia', () => {
    expect(nomes('ressonância coluna')).toEqual(['RM COLUNA CERVICAL OU DORSAL OU LOMBAR']);
    expect(nomes('ultrassom')).toEqual(['ULTRASSOM ABDOME TOTAL', 'US GLOBO OCULAR (UM OLHO)']);
    expect(nomes('raio x')).toEqual(['RAIO-X SIMPLES']);
    expect(nomes('tc abdome')).toEqual(['TOMOGRAFIA COMPUTADORIZADA DE ABDOME TOTAL']);
  });

  it('UC-AMB-78 · casa pelo começo da palavra: "us" não acha "músculo"; todas as palavras têm de bater', () => {
    expect(nomes('us')).toEqual(['ULTRASSOM ABDOME TOTAL', 'US GLOBO OCULAR (UM OLHO)']);
    expect(nomes('abdome total ultrassom')).toEqual(['ULTRASSOM ABDOME TOTAL']);
    expect(nomes('xyz')).toEqual([]);
  });

  it('UC-PARAAS-11 · na gestão, o nome do parceiro e o tipo também filtram', () => {
    expect(nomes('laboratorio')).toEqual(['Hemograma', 'Músculo esquelético']);
    expect(nomes('consulta')).toEqual(['REUMATOLOGIA']);
  });
});
