// Lê o CSV de pessoas: ponto e vírgula ou vírgula, com aspas. A ordem das colunas não importa.

export interface LinhaDePessoa { nome: string; sobrenome: string; email: string; usuario: string; funcao: string; acao: string }

const NOMES: Record<string, keyof LinhaDePessoa> = { nome: 'nome', sobrenome: 'sobrenome', email: 'email', usuario: 'usuario', login: 'usuario', funcao: 'funcao', cargo: 'funcao', acao: 'acao' };
const limpo = (v: string) => v.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z]/g, '');

function celulas(texto: string, sep: string): string[][] {
  const linhas: string[][] = [[]];
  let atual = '';
  let aspas = false;
  for (let i = 0; i < texto.length; i++) {
    const c = texto[i];
    if (aspas) {
      if (c === '"' && texto[i + 1] === '"') { atual += '"'; i++; } else if (c === '"') aspas = false; else atual += c;
    } else if (c === '"') aspas = true;
    else if (c === sep || c === '\n') {
      linhas[linhas.length - 1]!.push(atual.trim());
      atual = '';
      if (c === '\n') linhas.push([]);
    } else if (c !== '\r') atual += c;
  }
  linhas[linhas.length - 1]!.push(atual.trim());
  return linhas.filter((l) => l.some(Boolean));
}

export function lerPlanilha(bruto: string): { linhas: LinhaDePessoa[]; erro: string | null } {
  const texto = bruto.replace(/^\uFEFF/, '');
  const tabela = celulas(texto, (texto.match(/;/g)?.length ?? 0) >= (texto.match(/,/g)?.length ?? 0) ? ';' : ',');
  // O modelo traz um título acima; o cabeçalho é a primeira linha com duas colunas conhecidas.
  const topo = tabela.findIndex((l) => l.filter((c) => NOMES[limpo(c)]).length >= 2);
  if (topo < 0) return { linhas: [], erro: 'Não achei o cabeçalho. Use o modelo: Nome, Sobrenome, E-mail, Usuário, Função e Ação.' };
  const colunas = tabela[topo]!.map((c) => NOMES[limpo(c)]);
  const linhas = tabela.slice(topo + 1).map((l) => {
    const p: LinhaDePessoa = { nome: '', sobrenome: '', email: '', usuario: '', funcao: '', acao: '' };
    colunas.forEach((c, i) => { if (c) p[c] = l[i] ?? ''; });
    return p;
  });
  return linhas.length ? { linhas, erro: null } : { linhas: [], erro: 'A planilha só tem o cabeçalho.' };
}

/** O Excel em português costuma salvar CSV em Windows-1252; UTF-8 inválido cai nele. */
export async function textoDoArquivo(arquivo: Blob): Promise<string> {
  const bytes = await arquivo.arrayBuffer();
  try { return new TextDecoder('utf-8', { fatal: true }).decode(bytes); } catch { return new TextDecoder('windows-1252').decode(bytes); }
}
