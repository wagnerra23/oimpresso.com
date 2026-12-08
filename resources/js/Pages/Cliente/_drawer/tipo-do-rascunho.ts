// UC-CIDX-42 — o botão "Novo fornecedor" da aba Fornecedores cria o rascunho como fornecedor.
//
// A aba ativa chega do servidor como `supplier` (ContactController::index, prop `activeType`).
// O código antigo comparava com `'fornecedor'`, que nunca chega: todo rascunho nascia `customer`
// e o fornecedor cadastrado não aparecia na aba Fornecedores nem na busca da compra (ROTA LIVRE,
// 2026-12-08). `POST /cliente/draft` aceita só `customer`, `supplier` ou `both`; as demais abas
// (funcionário, representante, outros) seguem criando `customer`, como antes.
export type TipoRascunho = 'customer' | 'supplier';

export function tipoDoRascunho(abaAtiva: string): TipoRascunho {
  return abaAtiva === 'supplier' ? 'supplier' : 'customer';
}
