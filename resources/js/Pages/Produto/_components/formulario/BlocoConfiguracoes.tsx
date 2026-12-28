// Seção "Configurações" do formulário de produto (Novo e Editar), na forma do protótipo
// (produto-blade-forms.jsx): validade, "não está à venda", peso, medidas da embalagem e campos
// personalizados. Até 2026-11-04 era a seção recolhível "Mais opções"; no protótipo ela fica aberta.
//
// As linhas seguem as do protótipo: a 1ª tem a validade, "não está à venda" e o peso bruto; a 2ª, o
// peso líquido e as três medidas da embalagem. Numa grade só, sem a validade (empresa que não a usa),
// tudo subia uma casa e a altura caía sozinha na linha de baixo.

import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { SecaoCadastro } from './SecaoCadastro';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import type { ReactNode } from 'react';
import type { CampoDaEmpresa, CamposProduto, DefinirCampo, ErrosProduto, ModoFormulario, OpcoesProduto } from './tipos';
import { opcoesDe } from './tipos';
import { SelecaoOpcional } from './SelecaoOpcional';

/** O Select do Radix não aceita item com valor vazio: "não aplicável" é `''` no envio. */
const NAO_APLICAVEL = 'nao-aplicavel';

interface Props {
  modo: ModoFormulario;
  data: CamposProduto;
  definir: DefinirCampo;
  /** Os erros de validação do peso líquido e das dimensões. */
  errors?: ErrosProduto;
  /**
   * Quando a empresa usa validade e a calcula pela fabricação. Com a validade lançada na compra
   * (`add_expiry`), o Blade esconde o campo: o Novo manda 12 meses e o Editar devolve o gravado.
   */
  mostrarValidade?: boolean;
  /** "Locais de armazenagem" (CU-PROD-20), entre as medidas e os campos personalizados, como no protótipo. */
  armazenagem?: ReactNode;
  /**
   * UC-PCAD-24 · UC-PEDIT-24: os campos personalizados com o nome que a empresa deu. Sem nenhum
   * nomeado, a linha não aparece. O valor dos outros segue no envio, sem aparecer.
   */
  campos?: CampoDaEmpresa[];
  /** Os campos que dependem de módulo: loja virtual e modelo do aparelho. */
  opcoes?: Pick<OpcoesProduto, 'lojaVirtual' | 'modelosDeAparelho'>;
}

export function BlocoConfiguracoes({ data, definir, errors = {}, mostrarValidade, armazenagem, campos = [], opcoes = {} }: Props) {
  return (
    <SecaoCadastro titulo="Configurações" nota="validade, série, prateleira, campos personalizados">
        <Stack gap={4}>
        <Grid cols={4} gap={4}>
        {mostrarValidade && (
          <div>
            <Label htmlFor="expiry_period">Expira em</Label>
            {/* UC-PCAD-12: sem o período, o ProductController@store descarta o número. */}
            <Inline gap={2}>
              <Input
                id="expiry_period"
                type="number"
                value={data.expiry_period}
                onChange={(e) => definir('expiry_period', e.target.value)}
                placeholder="12"
                className="tabular-nums"
              />
              <Select
                value={data.expiry_period_type || NAO_APLICAVEL}
                onValueChange={(v) => definir('expiry_period_type', v === NAO_APLICAVEL ? '' : v)}
              >
                <SelectTrigger id="expiry_period_type" aria-label="Período da validade">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="months">meses</SelectItem>
                  <SelectItem value="days">dias</SelectItem>
                  <SelectItem value={NAO_APLICAVEL}>não aplicável</SelectItem>
                </SelectContent>
              </Select>
            </Inline>
          </div>
        )}
        {/* UC-PCAD-27 · UC-PEDIT-27: IMEI / nº de série, no Novo e no Editar, como no protótipo. */}
        <div>
          <Label aria-hidden className="invisible">
            Série
          </Label>
          <Inline gap={2} className="h-[30px]">
            <Checkbox
              id="enable_sr_no"
              checked={data.enable_sr_no === 1}
              onCheckedChange={(v) => definir('enable_sr_no', v === true ? 1 : 0)}
            />
            <Label htmlFor="enable_sr_no" className="text-[13px] font-normal">Habilitar IMEI / nº de série</Label>
          </Inline>
          <p className="text-[12px] text-muted-foreground mt-1">Cada peça é rastreada individualmente na venda.</p>
        </div>
        {data.not_for_selling !== undefined && (
          <div>
            {/* Rótulo invisível da mesma altura do dos campos vizinhos: a caixa fica na linha do
                campo (30px, a altura do .cw-input), e não embaixo, junto do texto de ajuda. */}
            <Label aria-hidden className="invisible">
              Venda
            </Label>
            <Inline gap={2} className="min-h-[30px]">
              <Checkbox
                id="not_for_selling"
                checked={data.not_for_selling === 1}
                onCheckedChange={(v) => definir('not_for_selling', v === true ? 1 : 0)}
              />
              <div>
                <Label htmlFor="not_for_selling" className="text-[13px] font-normal">Não para venda</Label>
                <p className="text-[11px] text-muted-foreground">Insumo: entra em compra e produção, não no balcão.</p>
              </div>
            </Inline>
          </div>
        )}
        {/* UC-PCAD-16 e UC-PEDIT-13: o "Peso" de sempre é o peso bruto, que o WooCommerce usa no frete. */}
        <div>
          <Label htmlFor="weight">Peso bruto (kg)</Label>
          <Input
            id="weight"
            type="number"
            step="any"
            min="0"
            value={String(data.weight ?? '')}
            onChange={(e) => definir('weight', e.target.value)}
            className="tabular-nums"
          />
          <p className="text-[12px] text-muted-foreground mt-1">Com embalagem. É o peso usado no frete.</p>
        </div>
        </Grid>
        <Grid cols={4} gap={4}>
        <CampoMedida
          id="peso_liquido"
          rotulo="Peso líquido (kg)"
          passo="0.001"
          valor={data.peso_liquido}
          mudar={(v) => definir('peso_liquido', v)}
          erro={errors.peso_liquido}
        />
        <CampoMedida
          id="largura_cm"
          rotulo="Largura (cm)"
          passo="0.01"
          valor={data.largura_cm}
          mudar={(v) => definir('largura_cm', v)}
          erro={errors.largura_cm}
        />
        <CampoMedida
          id="altura_cm"
          rotulo="Altura (cm)"
          passo="0.01"
          valor={data.altura_cm}
          mudar={(v) => definir('altura_cm', v)}
          erro={errors.altura_cm}
        />
        <CampoMedida
          id="comprimento_cm"
          rotulo="Comprimento (cm)"
          passo="0.01"
          valor={data.comprimento_cm}
          mudar={(v) => definir('comprimento_cm', v)}
          erro={errors.comprimento_cm}
        />
        </Grid>
        {(data.preparation_time_in_minutes !== undefined || opcoes.modelosDeAparelho || opcoes.lojaVirtual) && (
          <Grid cols={4} gap={4}>
            {data.preparation_time_in_minutes !== undefined && (
              <div>
                <Label htmlFor="preparation_time_in_minutes">Tempo de preparo (minutos)</Label>
                <Input
                  id="preparation_time_in_minutes"
                  type="number"
                  min="0"
                  step="1"
                  value={String(data.preparation_time_in_minutes ?? '')}
                  onChange={(e) => definir('preparation_time_in_minutes', e.target.value)}
                  className="tabular-nums"
                />
              </div>
            )}
            {opcoes.modelosDeAparelho && (
              <SelecaoOpcional
                id="repair_model_id"
                rotulo="Modelo do aparelho"
                vazio="Nenhum"
                valor={data.repair_model_id}
                opcoes={opcoesDe(opcoes.modelosDeAparelho)}
                mudar={(v) => definir('repair_model_id', v)}
              />
            )}
            {opcoes.lojaVirtual && (
              <div>
                <Label aria-hidden className="invisible">
                  Loja
                </Label>
                <Inline gap={2} className="min-h-[30px]">
                  <Checkbox
                    id="woocommerce_disable_sync"
                    checked={data.woocommerce_disable_sync === 1}
                    onCheckedChange={(v) => definir('woocommerce_disable_sync', v === true ? 1 : 0)}
                  />
                  <Label htmlFor="woocommerce_disable_sync" className="text-[13px] font-normal">
                    Não enviar para a loja virtual
                  </Label>
                </Inline>
              </div>
            )}
          </Grid>
        )}
        {armazenagem}
        {campos.length > 0 && (
          <Grid cols={4} gap={4}>
            {campos.map((c) => (
              <CampoPersonalizadoDaEmpresa key={c.numero} campo={c} data={data} definir={definir} />
            ))}
          </Grid>
        )}
        </Stack>
    </SecaoCadastro>
  );
}

/** Um número opcional do produto (peso em kg ou medida da embalagem em cm), com o erro do servidor. */
function CampoMedida({
  id,
  rotulo,
  passo,
  valor,
  mudar,
  erro,
}: {
  id: string;
  rotulo: string;
  passo: string;
  valor: number | string | undefined;
  mudar: (v: string) => void;
  erro?: string;
}) {
  return (
    <div>
      <Label htmlFor={id}>{rotulo}</Label>
      <Input
        id={id}
        type="number"
        step={passo}
        min="0"
        value={String(valor ?? '')}
        onChange={(e) => mudar(e.target.value)}
        aria-invalid={erro ? true : undefined}
        className="tabular-nums"
      />
      {erro && <p className="text-[12px] text-destructive mt-1">{erro}</p>}
    </div>
  );
}

/**
 * Um campo personalizado com o nome e o tipo que a empresa deu: texto, data ou lista. Na lista, um
 * valor gravado fora das opções (opção apagada depois, ou o número que o Blade gravava) continua
 * aparecendo e vai como estava, até alguém escolher outro.
 */
function CampoPersonalizadoDaEmpresa({
  campo,
  data,
  definir,
}: {
  campo: CampoDaEmpresa;
  data: CamposProduto;
  definir: DefinirCampo;
}) {
  const nome = `product_custom_field${campo.numero}` as const;
  const valor = data[nome] ?? '';
  if (campo.tipo === 'dropdown') {
    const opcoes = valor !== '' && !campo.opcoes.includes(valor) ? [valor, ...campo.opcoes] : campo.opcoes;
    return (
      <div>
        <Label htmlFor={nome}>{campo.rotulo}</Label>
        <Select value={valor === '' ? undefined : valor} onValueChange={(v) => definir(nome, v)}>
          <SelectTrigger id={nome}>
            <SelectValue placeholder="Selecione…" />
          </SelectTrigger>
          <SelectContent>
            {opcoes.map((o) => (
              <SelectItem key={o} value={o}>
                {o}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
    );
  }
  return (
    <div>
      <Label htmlFor={nome}>{campo.rotulo}</Label>
      <Input
        id={nome}
        type={campo.tipo === 'date' ? 'date' : 'text'}
        value={valor}
        onChange={(e) => definir(nome, e.target.value)}
      />
    </div>
  );
}
