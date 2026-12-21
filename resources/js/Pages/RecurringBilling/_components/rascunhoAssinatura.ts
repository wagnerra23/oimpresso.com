// Rascunho de assinatura que a Jana preencheu pela conversa (`/recurring-billing?rascunho={id}`).
// O controller entrega a prop `rascunhoAssinatura` nos nomes do store (UC-JUNICA-83, AssinaturaNovaDaJana::paraTela);
// aqui ela vira o estado inicial do drawer "Nova assinatura". Quem salva é a pessoa: o drawer só abre preenchido
// e manda `rascunho_id` no Salvar para o store fechar o rascunho. UC-RBSUB-14 (Index.casos.md).

import { NOTA_VAZIA, notaDeGravada, type NotaForm, type NotaGravada } from './notaFiscal';

export interface RascunhoAssinatura {
  id: number;
  contact_id: number | null;
  contact_name: string | null;
  plan_id: number | null;
  valor: number | null;
  ciclo: string | null;
  data_proxima_cobranca: string | null;
  gateway: string | null;
  forma_pagamento: string | null;
  descricao: string | null;
  nota: NotaGravada | null;
}

export interface FormNovaAssinatura {
  contactId: number | null;
  contactLabel: string;
  planId: string;
  valor: string;
  ciclo: string;
  dataProxima: string;
  gateway: string;
  forma: string;
  descricao: string;
  nota: NotaForm;
}

const CICLOS = ['mensal', 'trimestral', 'semestral', 'anual'];
const GATEWAYS = ['inter', 'asaas'];
const FORMAS = ['boleto', 'pix', 'cartao'];

/**
 * Estado inicial do drawer. Sem rascunho = os padrões de sempre. Com rascunho, cada campo vem dele quando
 * é um valor que o formulário aceita; o que não serve cai no padrão (o servidor valida de novo no Salvar).
 * Cliente que saiu do cadastro vem null: o drawer abre sem cliente e a pessoa escolhe outro.
 */
export function formDoRascunho(
  r: RascunhoAssinatura | null | undefined,
  padrao: { semPlano: string; dataProxima: string; hoje: string },
): FormNovaAssinatura {
  const base: FormNovaAssinatura = {
    contactId: null,
    contactLabel: '',
    planId: padrao.semPlano,
    valor: '',
    ciclo: 'mensal',
    dataProxima: padrao.dataProxima,
    gateway: 'inter',
    forma: 'boleto',
    descricao: '',
    nota: NOTA_VAZIA,
  };
  if (!r) return base;

  const temCliente = r.contact_id != null && r.contact_id > 0;
  const data = r.data_proxima_cobranca && r.data_proxima_cobranca >= padrao.hoje ? r.data_proxima_cobranca : base.dataProxima;

  return {
    contactId: temCliente ? r.contact_id : null,
    contactLabel: temCliente ? (r.contact_name ?? 'Cliente encontrado') : '',
    planId: r.plan_id != null && r.plan_id > 0 ? String(r.plan_id) : base.planId,
    // Valor vai como texto do input number: ponto decimal, 2 casas (nunca float locale-ambíguo).
    valor: r.valor != null && r.valor > 0 ? (Math.round(r.valor * 100) / 100).toFixed(2) : '',
    ciclo: r.ciclo && CICLOS.includes(r.ciclo) ? r.ciclo : base.ciclo,
    dataProxima: data,
    gateway: r.gateway && GATEWAYS.includes(r.gateway) ? r.gateway : base.gateway,
    forma: r.forma_pagamento && FORMAS.includes(r.forma_pagamento) ? r.forma_pagamento : base.forma,
    descricao: r.descricao ?? '',
    nota: notaDeGravada(r.nota),
  };
}
