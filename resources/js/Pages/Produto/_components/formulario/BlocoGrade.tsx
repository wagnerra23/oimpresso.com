// Grade do produto variável no Novo produto (UC-PCAD-32), dentro de "Impostos e preços". Forma do
// protótipo do [W] (produto-blade-forms.jsx: formato do sub-SKU, tabela de valores, Enter abre a
// próxima linha); o nome da variação vem do modelo da empresa, como no Blade (decisão do [F] em
// 2026-11-17). A conta e o envio moram em grade.ts e precos.ts.
import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Grid, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { CopyCheck, ImagePlus, Plus, X } from 'lucide-react';
import { aoEscolherModelo, aplicarATodos, linhasDaMesmaCor, previaSubSku, repetirFotoNaCor, valorNovo } from './grade';
import type { FormatoSubSku, Grade, GradeCruzada, ModeloVariacao, ValorDaGrade } from './grade';
import { GeradorDeGrade } from './GeradorDeGrade';
import { avisoDoEan, enterNoEan } from './ean';
import { LIMITE_BYTES } from './envioMidia';
import { CASAS_PRECO, arredondar, mudarCompra, mudarMargem, mudarVenda, somarPercentual } from './precos';

interface Props {
  grade: Grade;
  mudar: (g: Grade) => void;
  modelos: ModeloVariacao[];
  aliquota: number;
  margemPadrao: number;
  sku: string;
  tipoCodigo: string;
  erro?: string;
  /** UC-VLOJ-170: o gerador de cor × tamanho; ausente quando a empresa não usa. */
  cruzada?: GradeCruzada;
}

export function BlocoGrade({ grade, mudar, modelos, aliquota, margemPadrao, sku, tipoCodigo, erro, cruzada }: Props) {
  const modelo = modelos.find((m) => m.id === grade.modeloId);
  const exibir = (n: number) => formatDecimalPtBR(arredondar(n), CASAS_PRECO);
  const trocarValor = (i: number, v: ValorDaGrade) => mudar({ ...grade, valores: grade.valores.map((x, j) => (j === i ? v : x)) });
  // O cursor vai para o Valor da linha pedida depois que ela existir na tela.
  const bloco = useRef<HTMLDivElement>(null);
  const focarLinha = useRef<number | null>(null);
  useEffect(() => {
    if (focarLinha.current === null) return;
    const n = focarLinha.current;
    focarLinha.current = null;
    bloco.current?.querySelector<HTMLInputElement>(`input[aria-label="Valor ${n}"]`)?.focus();
  });
  const acrescentar = () => {
    focarLinha.current = grade.valores.length + 1;
    mudar({ ...grade, valores: [...grade.valores, valorNovo(margemPadrao)] });
  };
  // Enter leva ao Valor da linha seguinte; na última, abre uma nova. A grade inteira sem o mouse.
  const enter = (i: number) => (e: KeyboardEvent<HTMLElement>) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    if (i === grade.valores.length - 1) {
      acrescentar();
    } else {
      bloco.current?.querySelector<HTMLInputElement>(`input[aria-label="Valor ${i + 2}"]`)?.focus();
    }
  };
  let posicao = 0;

  if (modelos.length === 0 && !cruzada) {
    return (
      <div className="col-span-full" role="group" aria-label="Grade da variação">
        <p role="alert" className="text-[12px] text-destructive">
          A empresa ainda não tem modelo de variação (ex.: Cor, Tamanho).{' '}
          <a href="/variation-templates" className="underline">
            Cadastrar em Cadastros → Variações
          </a>
        </p>
      </div>
    );
  }

  return (
    <div ref={bloco} className="col-span-full" role="group" aria-label="Grade da variação">
      {/* Ordem e medidas do protótipo (produto-blade-forms.jsx, medido a 1440px em 2026-11-30):
          formato do SKU em cima (texto de ajuda 11px + opções 12,5px), depois o título com o botão
          pequeno do `.os-btn sm` (26px, 11,5px, ícone 12px, sem sombra) e o campo do modelo em
          meia largura. As classes `pb-*` vêm do cowork-produto-bundle.css que o formulário carrega. */}
      <div>
        <span className="pb-help mb-1.5 block">Formato do SKU da variação</span>
        <RadioGroup
          value={grade.formato}
          onValueChange={(v) => mudar({ ...grade, formato: v as FormatoSubSku })}
          aria-label="Formato do SKU da variação"
        >
          <Inline gap={4} wrap>
            <Inline gap={2}>
              <RadioGroupItem id="sku_type_numero" value="with_out_variation" />
              <Label variant="shadcn" htmlFor="sku_type_numero" className="text-[12.5px] font-normal leading-normal text-[var(--text)]">Número do SKU</Label>
            </Inline>
            <Inline gap={2}>
              <RadioGroupItem id="sku_type_variacao" value="with_variation" />
              <Label variant="shadcn" htmlFor="sku_type_variacao" className="text-[12.5px] font-normal leading-normal text-[var(--text)]">SKU + valor da variação (ex.: CAMAzul)</Label>
            </Inline>
          </Inline>
        </RadioGroup>
      </div>
      {cruzada && <div className="mt-[14px]"><GeradorDeGrade grade={grade} mudar={mudar} opcoes={cruzada} modelos={modelos} margemPadrao={margemPadrao} /></div>}
      <Inline gap={2} className="mt-[14px] mb-2">
        <h4 className="m-0 text-[11px] font-semibold uppercase tracking-[.06em] text-[var(--text-mute)]">Variações</h4>
        <Button type="button" variant="outline" size="sm" className="h-[26px] gap-1.5 px-[10px] text-[11.5px] shadow-none" onClick={acrescentar}>
          <Plus className="size-3" aria-hidden /> Adicionar valor
        </Button>
      </Inline>
      <Grid cols={1} gap={4} className="mb-2.5 md:grid-cols-2">
        <div>
          <Label htmlFor="variacao_modelo">Variação *</Label>
          {/* "" e não undefined: o Select nasce controlado e mostra o placeholder até a escolha. */}
          <Select value={grade.modeloId ? String(grade.modeloId) : ''} onValueChange={(v) => mudar(aoEscolherModelo(grade, modelos.find((m) => m.id === Number(v)), margemPadrao))}>
            <SelectTrigger id="variacao_modelo">
              <SelectValue placeholder={grade.modeloPeloNome ?? 'Escolha o modelo (ex.: Cor)'} />
            </SelectTrigger>
            <SelectContent>
              {modelos.map((m) => (
                <SelectItem key={m.id} value={String(m.id)}>
                  {m.nome}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </Grid>

      <datalist id="variacao_valores">
        {(modelo?.valores ?? []).map((v) => (
          <option key={v.id} value={v.nome} />
        ))}
      </datalist>
      {/* Tabela no estilo `.pb-tbl` do protótipo: cabeçalho em faixa, maiúsculas 10,5px numa linha
          só; colunas de valor (`r`) em fonte mono à direita; campos `cell` de 26px. */}
      <div className="overflow-x-auto">
        <table className="pb-tbl" aria-label="Valores da variação">
          <thead>
            <tr>
              <th>Valor</th>
              <th>Sub-SKU</th>
              <th className="min-w-[126px]">EAN</th>
              <th className="r">Compra sem imposto</th>
              <th aria-label="Aplicar a compra a todas" />
              <th className="r">Compra com imposto</th>
              <th className="r">% de lucro</th>
              <th aria-label="Aplicar o lucro a todas" />
              <th className="r">Venda sem imposto</th>
              <th className="r">Venda com imposto</th>
              <th>Fotos</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {grade.valores.map((v, i) => {
              if (v.nome.trim() !== '') posicao += 1;
              const n = i + 1;
              return (
                <tr key={i}>
                  <td>
                    <Input
                      aria-label={`Valor ${n}`}
                      list="variacao_valores"
                      className="cell"
                      value={v.nome}
                      onChange={(e) => trocarValor(i, { ...v, nome: e.target.value })}
                      onKeyDown={enter(i)}
                      placeholder="Ex.: Azul"
                    />
                  </td>
                  <td>
                    {/* Em branco, o servidor gera pelo formato; a prévia aparece como dica. Digitado,
                        vale o código digitado (ex.: o código do fornecedor), como no Blade. */}
                    <Input
                      aria-label={`Sub-SKU ${n}`}
                      className="cell font-mono"
                      value={v.subSku ?? ''}
                      onChange={(e) => trocarValor(i, { ...v, subSku: e.target.value })}
                      onKeyDown={enter(i)}
                      placeholder={previaSubSku(sku, tipoCodigo, grade.formato, v.nome, posicao) || 'gerado ao salvar'}
                    />
                  </td>
                  <td>
                    <Input
                      aria-label={`EAN ${n}`}
                      inputMode="numeric"
                      className="cell font-mono"
                      value={v.ean ?? ''}
                      onChange={(e) => trocarValor(i, { ...v, ean: e.target.value.trim() })}
                      onKeyDown={enterNoEan(n)}
                      aria-invalid={avisoDoEan(v.ean) ? true : undefined}
                      placeholder="de fábrica"
                    />
                  </td>
                  <td>
                    <NumericInputPtBR
                      aria-label={`Compra sem imposto ${n}`}
                      value={v.preco.compra}
                      onChange={(x) => trocarValor(i, { ...v, preco: mudarCompra(v.preco, x) })}
                      onKeyDown={enter(i)}
                      precision={CASAS_PRECO}
                      className="cell num"
                    />
                  </td>
                  <td>
                    <AplicarATodos rotulo={`Aplicar a compra da linha ${n} a todas`} onClick={() => mudar(aplicarATodos(grade, i, 'compra'))} />
                  </td>
                  <td className="r">{exibir(somarPercentual(v.preco.compra, aliquota))}</td>
                  <td>
                    <NumericInputPtBR
                      aria-label={`% de lucro ${n}`}
                      value={v.preco.margem}
                      onChange={(x) => trocarValor(i, { ...v, preco: mudarMargem(v.preco, x) })}
                      onKeyDown={enter(i)}
                      precision={CASAS_PRECO}
                      className="cell num"
                    />
                  </td>
                  <td>
                    <AplicarATodos rotulo={`Aplicar o lucro da linha ${n} a todas`} onClick={() => mudar(aplicarATodos(grade, i, 'margem'))} />
                  </td>
                  <td>
                    <NumericInputPtBR
                      aria-label={`Venda sem imposto ${n}`}
                      value={v.preco.venda}
                      onChange={(x) => trocarValor(i, { ...v, preco: mudarVenda(v.preco, x) })}
                      onKeyDown={enter(i)}
                      precision={CASAS_PRECO}
                      className="cell num"
                    />
                  </td>
                  <td className="r">{exibir(somarPercentual(v.preco.venda, aliquota))}</td>
                  <td>
                    <FotosDoValor
                      n={n}
                      fotos={v.imagens ?? []}
                      mudar={(imagens) => trocarValor(i, { ...v, imagens })}
                      repetir={
                        (v.imagens?.length ?? 0) > 0 && linhasDaMesmaCor(grade, i).length > 0
                          ? () => {
                              const nova = repetirFotoNaCor(grade, i);
                              if (nova) mudar(nova);
                              return nova !== null;
                            }
                          : undefined
                      }
                    />
                  </td>
                  <td>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      className="h-[26px] w-[26px] p-0"
                      aria-label={`Remover valor ${n}`}
                      disabled={grade.valores.length === 1}
                      onClick={() => mudar({ ...grade, valores: grade.valores.filter((_, j) => j !== i) })}
                    >
                      <X className="h-4 w-4" />
                    </Button>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      {grade.valores.map((v, i) => avisoDoEan(v.ean) && <p key={i} className="mt-1 text-[12px] text-warning-fg">EAN {i + 1}: {avisoDoEan(v.ean)}</p>)}
      <p className="pb-help mt-1.5">
        Escolher o modelo traz os valores dele; tire os que este produto não tem. Enter leva à linha
        seguinte e, na última, abre uma nova. Valor novo entra no modelo ao salvar.
      </p>
      {erro && (
        <p role="alert" className="mt-1 text-[12px] text-destructive">
          {erro}
        </p>
      )}
    </div>
  );
}

// O "aplicar a todos" do Blade (product.js `.apply-all`): o valor desta linha vai para todas.
function AplicarATodos({ rotulo, onClick }: { rotulo: string; onClick: () => void }) {
  return (
    <Button type="button" variant="ghost" size="sm" className="h-[26px] w-[26px] p-0" aria-label={rotulo} title={rotulo} onClick={onClick}>
      <CopyCheck className="h-4 w-4" />
    </Button>
  );
}

// Fotos do valor (`variation_images` do Blade): só imagem, várias por valor, até 5 MB cada.
// UC-VLOJ-171: "Repetir na cor" leva as fotos desta linha para os outros tamanhos da mesma cor.
function FotosDoValor({ n, fotos, mudar, repetir }: { n: number; fotos: File[]; mudar: (f: File[]) => void; repetir?: () => boolean }) {
  const [erro, setErro] = useState<string | null>(null);
  const id = `fotos_valor_${n}`;
  return (
    <div className="min-w-0">
      <label htmlFor={id} className="inline-flex cursor-pointer items-center gap-1 text-[12px] text-muted-foreground hover:text-foreground">
        <ImagePlus className="h-4 w-4" />
        {fotos.length > 0 ? `${fotos.length} foto${fotos.length > 1 ? 's' : ''}` : 'Escolher'}
      </label>
      <input
        id={id}
        type="file"
        accept="image/*"
        multiple
        className="sr-only"
        aria-label={`Fotos do valor ${n}`}
        onChange={(e) => {
          const escolhidas = Array.from(e.target.files ?? []);
          const grandes = escolhidas.filter((f) => f.size > LIMITE_BYTES);
          setErro(grandes.length > 0 ? 'Cada foto pode ter até 5 MB.' : null);
          mudar(escolhidas.filter((f) => f.size <= LIMITE_BYTES && f.type.startsWith('image/')));
          e.target.value = '';
        }}
      />
      {repetir && (
        <button
          type="button"
          className="block text-[11px] underline"
          aria-label={`Repetir as fotos do valor ${n} em todos os tamanhos da cor`}
          onClick={() => setErro(repetir() ? null : 'Repetida em todos os tamanhos, a foto passa de 20 MB. Use uma foto menor.')}
        >
          Repetir na cor
        </button>
      )}
      {erro && (
        <p role="alert" className="text-[11px] text-destructive">
          {erro}
        </p>
      )}
    </div>
  );
}
