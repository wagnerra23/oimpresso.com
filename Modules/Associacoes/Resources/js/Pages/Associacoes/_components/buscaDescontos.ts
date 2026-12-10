// Busca na lista de descontos com parceiros (UC-AMB-78 e UC-PARAAS-11). A tabela de um parceiro
// grande passa de 300 serviços; sem busca, quem procura uma especialidade rola a lista inteira.
// Ignora acento e maiúsculas, casa pelo começo de cada palavra e exige todas as palavras digitadas.
// Também entende as siglas que as clínicas usam: RM, US, RX e TC.
const SINONIMOS: string[][] = [
  ['rm', 'ressonancia'],
  ['us', 'ultrassom', 'ultrassonografia', 'ecografia'],
  ['rx', 'raio'],
  ['tc', 'tomografia'],
];

export const normalizar = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLocaleLowerCase('pt-BR');

const palavras = (s: string) => normalizar(s).split(/[^a-z0-9]+/).filter(Boolean);

function candidatos(termo: string): string[] {
  const lista = [termo];
  for (const grupo of SINONIMOS) {
    if (grupo.some((g) => g === termo || (termo.length >= 3 && g.startsWith(termo)))) lista.push(...grupo);
  }
  return lista;
}

export function buscarDescontos<T extends { parceiro: string; exame: string; tipo?: string | null }>(lista: T[], busca: string): T[] {
  const termos = palavras(busca);
  if (termos.length === 0) return lista;
  const opcoes = termos.map(candidatos);
  return lista.filter((item) => {
    const texto = palavras(`${item.parceiro} ${item.tipo === 'consulta' ? 'consulta' : 'exame'} ${item.exame}`);
    return opcoes.every((cs) => cs.some((c) => texto.some((p) => p.startsWith(c))));
  });
}
