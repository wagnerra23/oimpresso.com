// Rodapé de ações do formulário de produto, na forma do protótipo (produto-blade-forms.jsx): Cancelar,
// os "Salvar e …" e o Salvar. Os botões mandam o mesmo `submit_type` dos botões do Blade
// (create.blade.php / edit.blade.php), que o store() e o update() já tratam: o servidor decide a
// tela seguinte.
//
// "Salvar e adicionar estoque inicial": o destino é o OpeningStockController@add (com o cadastro React ligado ele leva à janela da lista, UC-PIDX-61), e o store() (Novo)
// e o update() (Editar, UC-PEDIT-35) devolvem Inertia::location quando o envio vem da tela React, para o
// navegador abrir a página inteira (exceção ao Non-Goal do charter, 2026-11-06). Como no Blade, só com
// `product.opening_stock`, e desligado quando o produto não controla estoque (serviço não controla). O
// Editar manda o `update_n_edit_opening_stock` do edit.blade.php.

import { Link } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';

interface Props {
  /** O id do <form> que os botões enviam. */
  form: string;
  modo: 'novo' | 'editar';
  /** Para onde o Cancelar volta. */
  cancelarHref: string;
  desabilitado: boolean;
  /** "Salvar e adicionar preços por grupo" só aparece com grupo de preço cadastrado, como no Blade. */
  comGruposDePreco?: boolean;
  /** "Salvar e adicionar estoque inicial": aparece com `product.opening_stock`. */
  podeEstoqueInicial?: boolean;
  /** O produto controla estoque: sem isso, o botão de estoque inicial fica desligado. */
  controlaEstoque?: boolean;
}

export function AcoesDoCadastro({
  form,
  modo,
  cancelarHref,
  desabilitado,
  comGruposDePreco,
  podeEstoqueInicial,
  controlaEstoque,
}: Props) {
  const novo = modo === 'novo';

  return (
    <Inline wrap justify="end" gap={2} className="mt-6" data-testid="acoes-cadastro">
      <Button variant="ghost" size="cowork" asChild>
        <Link href={cancelarHref}>Cancelar</Link>
      </Button>
      {comGruposDePreco && (
        <Button variant="outline" size="cowork" type="submit" form={form} name="submit_type" value="submit_n_add_selling_prices" disabled={desabilitado}>
          Salvar e adicionar preços por grupo
        </Button>
      )}
      {podeEstoqueInicial && (
        <Button
          variant="outline"
          size="cowork"
          type="submit"
          form={form}
          name="submit_type"
          value={novo ? 'submit_n_add_opening_stock' : 'update_n_edit_opening_stock'}
          disabled={desabilitado || !controlaEstoque}
        >
          Salvar e adicionar estoque inicial
        </Button>
      )}
      <Button variant="outline" size="cowork" type="submit" form={form} name="submit_type" value="save_n_add_another" disabled={desabilitado}>
        Salvar e adicionar outro
      </Button>
      <Button size="cowork" type="submit" form={form} disabled={desabilitado}>
        {novo ? 'Salvar' : 'Salvar alterações'}
      </Button>
    </Inline>
  );
}
