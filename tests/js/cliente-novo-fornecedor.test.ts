// UC-CIDX-42 · Cliente — "Novo fornecedor" na aba Fornecedores cria o rascunho como fornecedor.
//
// ROTA LIVRE, 2026-12-08: o fornecedor cadastrado pela aba Fornecedores não aparecia na aba nem na
// compra. A tela comparava a aba ativa com 'fornecedor', mas o servidor manda 'supplier'
// (ContactController::index, prop `activeType`), então o rascunho sempre ia como `customer`.
// O lado servidor (rascunho supplier entra na busca da compra) está em
// tests/Feature/Cliente/ClienteFornecedorNaCompraTest.php.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { describe, it, expect } from 'vitest';
import { tipoDoRascunho } from '@/Pages/Cliente/_drawer/tipo-do-rascunho';

describe('UC-CIDX-42 · tipo do rascunho pela aba ativa', () => {
  it('UC-CIDX-42 aba Fornecedores (activeType "supplier") cria rascunho supplier', () => {
    expect(tipoDoRascunho('supplier')).toBe('supplier');
  });

  it('UC-CIDX-42 aba Clientes e as demais abas seguem criando customer', () => {
    for (const aba of ['customer', 'employee', 'representative', 'other', 'all']) {
      expect(tipoDoRascunho(aba)).toBe('customer');
    }
  });
});
