// Nome dos bancos pelo código Febraban — só apresentação (lista, select do boleto). O código continua
// sendo o que se grava; a lista de bancos aceitos vem do servidor (`bancos_suportados`).

export const BANCO_NOMES: Record<string, string> = {
  '001': 'Banco do Brasil',
  '004': 'Banco do Nordeste',
  '033': 'Santander',
  '041': 'Banrisul',
  '077': 'Banco Inter',
  '085': 'Ailos',
  '104': 'Caixa Econômica',
  '133': 'Cresol',
  '136': 'Unicred',
  '208': 'BTG Pactual',
  '224': 'Banco Fibra',
  '237': 'Bradesco',
  '274': 'Asaas (virtual PJ)',
  '336': 'C6 Bank',
  '341': 'Itaú',
  '362': 'HSBC',
  '405': 'Delbank',
  '633': 'Banco Rendimento',
  '643': 'Banco Pine',
  '712': 'Ourinvest',
  '748': 'Sicredi',
  '756': 'Sicoob (Bancoob)',
};

/** "001 · Banco do Brasil"; código sem nome conhecido sai só o código. */
export function nomeBanco(codigo: string): string {
  const nome = BANCO_NOMES[codigo];
  return nome ? `${codigo} · ${nome}` : codigo;
}

/**
 * Devolve o foco a um elemento pelo id ao fechar painel/diálogo. Sem isso o Radix devolve ao item do
 * menu (que já saiu do DOM) ou ao que estava focado ao montar — medido: o foco caía no <body>.
 * Se o id for de um contêiner (ex.: a zona do botão "Nova conta"), foca o primeiro botão dentro dele.
 */
export function focoAoFechar(id: string | null | undefined, reserva?: string) {
  return (e: Event) => {
    const achar = (i?: string | null) => {
      const el = i ? document.getElementById(i) : null;
      if (!el) return null;
      return el.matches('button, a, input, [tabindex]') ? el : el.querySelector<HTMLElement>('button, a');
    };
    const alvo = achar(id) ?? achar(reserva);
    if (alvo) {
      e.preventDefault();
      alvo.focus();
    }
  };
}
