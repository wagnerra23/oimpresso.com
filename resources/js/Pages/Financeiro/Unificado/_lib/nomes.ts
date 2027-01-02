// Como a lista chama as coisas: "Venda 1001" no lugar de "#V-5" (o 5 é número interno), e plural certo.
// O servidor manda o mapa em `referencias`; aqui só se troca o texto.

/** O cadastro padrão nasce em inglês; aqui se lê em português, como nas vendas (UC-V478). O gravado não muda. */
const emPortugues = (texto: string) => texto.replace(/^Walk-In Customer(?= · |$)/i, 'Consumidor final');

/** A contraparte sem a marca da origem: "Padaria · #V-5" vira "Padaria". A marca já aparece na descrição. */
export function semMarcaDaOrigem(contraparte: string, referencias: Record<string, string> | null | undefined): string {
  let texto = contraparte;
  for (const [marca, nome] of Object.entries(referencias ?? {})) {
    if (texto === marca) return nome;
    if (texto.endsWith(` · ${marca}`)) texto = texto.slice(0, -(marca.length + 3));
  }
  return emPortugues(texto);
}

/** Quem paga ou recebe, para mostrar. `contraparte` é o texto gravado, que a gaveta edita: nunca trocar um pelo outro ao salvar. */
export function quemE(l: { contraparte: string; pessoa?: string | null; referencias?: Record<string, string> | null }): string {
  return l.pessoa || semMarcaDaOrigem(l.contraparte, l.referencias);
}

/** O texto com o nome no lugar da marca, para papel e gaveta, onde não há link: "Padaria · #V-5" vira "Padaria · Venda 1001". */
export function comNomeDaOrigem(texto: string, referencias: Record<string, string> | null | undefined): string {
  return Object.entries(referencias ?? {}).reduce((t, [marca, nome]) => t.replace(new RegExp(`${marca}(?!\\d)`, 'g'), () => nome), texto);
}

interface ComOrigem { contraparte: string; descricao?: string; numero: string | null; parcela: string | null; referencias?: Record<string, string> | null }

/**
 * A linha como a pessoa lê, em toda a tela: a contraparte é só o nome e o número é o da venda (com a parcela), não o do
 * título. O que está gravado segue em `contraparte_gravada` e `numero_do_titulo`: a edição grava a partir dele.
 */
export function comoAPessoaLe<L extends ComOrigem>(l: L): L & { contraparte_gravada: string; numero_do_titulo: string | null } {
  const origem = Object.values(l.referencias ?? {})[0];
  const parcela = l.parcela?.includes('/') && l.parcela !== '1/1' ? ` · ${l.parcela}` : '';
  return {
    ...l,
    ...(l.descricao === undefined ? {} : { descricao: emPortugues(l.descricao) }),
    contraparte: semMarcaDaOrigem(l.contraparte, l.referencias),
    contraparte_gravada: l.contraparte,
    numero: origem ? origem + parcela : l.numero,
    numero_do_titulo: l.numero,
  };
}

/** O nome editado volta com a marca que o título já tinha: sem ela, a conta perde o link para a venda. */
export function comAMarcaGravada(editado: string, gravada: string, referencias: Record<string, string> | null | undefined): string {
  if (editado === semMarcaDaOrigem(gravada, referencias)) return gravada; // ninguém mexeu no nome: volta o gravado, letra por letra
  const marca = Object.keys(referencias ?? {}).find((m) => gravada.endsWith(m));
  if (!marca || !editado.trim() || editado.includes(marca)) return editado;
  return gravada === marca && editado === referencias?.[marca] ? marca : `${editado} · ${marca}`;
}

export function titulos(n: number): string {
  return `${n} ${n === 1 ? 'título' : 'títulos'}`;
}

/** Quanto falta de uma conta recebida ou paga em parte; null quando nada entrou ou quando já está quitada. */
export function faltaDaParcial(l: { valor: number; valor_aberto: number; status: string; tem_baixa_ativa?: boolean }): number | null {
  const quitada = l.status === 'recebido' || l.status === 'pago';
  return !quitada && l.tem_baixa_ativa && l.valor_aberto > 0.004 && l.valor_aberto < l.valor - 0.004 ? l.valor_aberto : null;
}
