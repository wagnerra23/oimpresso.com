// Preço do produto simples, dentro do card "Impostos e preços" das telas Novo e Editar.
// Os campos do protótipo (FormProduto, produto-blade-forms.jsx): compra sem e com imposto, % de
// lucro, venda sem e com imposto. Os dois "com imposto" são só leitura, derivados da alíquota.
// A conta mora em precos.ts.

import { Grid } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { CASAS_PRECO, abaixoDaMargemMinima, arredondar, mudarCompra, mudarMargem, mudarVenda, somarPercentual } from './precos';
import type { PrecoSimples } from './precos';

interface Props {
  valor: PrecoSimples;
  mudar: (p: PrecoSimples) => void;
  /** Alíquota (%) do imposto escolhido no mesmo card. */
  aliquota: number;
  /** Margem mínima da empresa em % (UC-FLX-35, Fluxos). Null = regra desligada, sem aviso. */
  margemMinima?: number | null;
  /** UC-PCAD-38: o erro do servidor no preço de compra. */
  erroCompra?: string;
  /** UC-PCAD-39: o erro do servidor no preço de venda. */
  erroVenda?: string;
}

export function CamposPreco({ valor, mudar, aliquota, margemMinima, erroCompra, erroVenda }: Props) {
  const exibir = (n: number) => formatDecimalPtBR(arredondar(n), CASAS_PRECO);
  // UC-PCAD-38: custo negativo é recusado pelo servidor; a tela avisa antes de salvar.
  const erroDaCompra = erroCompra ?? (valor.compra < 0 ? 'O preço de compra não pode ser negativo.' : undefined);
  // UC-PCAD-39: o mesmo para a venda (inclusive a que um % de lucro abaixo de −100 produz).
  const erroDaVenda = erroVenda ?? (valor.venda < 0 ? 'O preço de venda não pode ser negativo.' : undefined);

  return (
    <Grid cols={5} gap={4} className="col-span-full" role="group" aria-label="Preço do produto">
      <div>
        <Label htmlFor="single_dpp">Compra sem imposto</Label>
        <NumericInputPtBR
          id="single_dpp"
          value={valor.compra}
          onChange={(n) => mudar(mudarCompra(valor, n))}
          precision={CASAS_PRECO}
          className="text-right"
          aria-invalid={erroDaCompra ? true : undefined}
          aria-describedby={erroDaCompra ? 'single_dpp-erro' : undefined}
        />
        {erroDaCompra && (
          <p id="single_dpp-erro" data-testid="erro-compra" className="text-[12px] text-destructive mt-1">
            {erroDaCompra}
          </p>
        )}
      </div>
      <div>
        <Label htmlFor="single_dpp_inc_tax">Compra com imposto</Label>
        <Input
          id="single_dpp_inc_tax"
          readOnly
          tabIndex={-1}
          value={exibir(somarPercentual(valor.compra, aliquota))}
          className="text-right"
        />
      </div>
      <div>
        <Label htmlFor="profit_percent">% de lucro</Label>
        <NumericInputPtBR
          id="profit_percent"
          value={valor.margem}
          onChange={(n) => mudar(mudarMargem(valor, n))}
          precision={CASAS_PRECO}
          className="text-right"
        />
        {abaixoDaMargemMinima(valor, margemMinima) && (
          <p data-testid="aviso-margem-minima" className="text-[12px] text-warning-fg mt-1">
            Abaixo da margem mínima da empresa ({formatDecimalPtBR(margemMinima as number, 2)}%, em Fluxos): orçamento com
            este produto só vira venda com aprovação.
          </p>
        )}
      </div>
      <div>
        <Label htmlFor="single_dsp">Venda sem imposto</Label>
        <NumericInputPtBR
          id="single_dsp"
          value={valor.venda}
          onChange={(n) => mudar(mudarVenda(valor, n))}
          precision={CASAS_PRECO}
          className="text-right"
          aria-invalid={erroDaVenda ? true : undefined}
          aria-describedby={erroDaVenda ? 'single_dsp-erro' : undefined}
        />
        {erroDaVenda && (
          <p id="single_dsp-erro" data-testid="erro-venda" className="text-[12px] text-destructive mt-1">
            {erroDaVenda}
          </p>
        )}
      </div>
      <div>
        <Label htmlFor="single_dsp_inc_tax">Venda com imposto</Label>
        <Input
          id="single_dsp_inc_tax"
          readOnly
          tabIndex={-1}
          value={exibir(somarPercentual(valor.venda, aliquota))}
          className="text-right"
        />
      </div>
    </Grid>
  );
}
