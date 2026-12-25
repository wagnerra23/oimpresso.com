// US-COM-003 e US-COM-012: a nota do fornecedor (XML) preenche a Nova compra. Este bloco lê a nota e liga cada item a
// um produto; as linhas prontas vão para a tela e quem grava é o Salvar de sempre. Item sem produto não trava a nota:
// fica para conferir depois, por esta mesma lista (decisão D-20 do Create.casos.md).

import { useEffect, useRef, useState } from 'react';
import { FileUp, Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline, Stack } from '@/Components/layout';
import { pedir } from '@/Lib/pedir';
import { dataCurta, numero, dinheiroDaNota, type ItemALigar, type NotaDaCompra, type NotaPendente } from './contasDaNota';

interface Escolha {
  variation_id: number;
  nome: string;
  unidade?: string;
}

function ItemSemProduto({ item, ocupado, podeCriarProduto, ligar, cadastrar }: {
  item: ItemALigar;
  ocupado: boolean;
  podeCriarProduto: boolean;
  ligar: (variationId: number, fator: number) => void;
  cadastrar: () => void;
}) {
  const [termo, setTermo] = useState('');
  const [achados, setAchados] = useState<Escolha[] | null>(null);
  const [escolha, setEscolha] = useState<Escolha | null>(null);
  const [fator, setFator] = useState(1);

  useEffect(() => {
    if (termo.trim().length < 2) {
      setAchados(null);
      return;
    }
    let vivo = true;
    const espera = setTimeout(() => {
      pedir<{ id: number; text: string; variation_id: number }[]>(`/purchases/get_products?${new URLSearchParams({ term: termo.trim() })}`)
        .then((rows) => {
          if (vivo) setAchados(rows.filter((r) => r.variation_id > 0).slice(0, 8).map((r) => ({ variation_id: r.variation_id, nome: r.text })));
        })
        .catch(() => {
          if (vivo) setAchados([]);
        });
    }, 250);
    return () => {
      vivo = false;
      clearTimeout(espera);
    };
  }, [termo]);

  const total = item.quantidade * fator;
  const opcoes = achados ?? item.sugestoes;

  return (
    <li className="rounded-md border border-border p-3">
      <Inline className="justify-between">
        <span className="text-[13px] font-medium text-foreground">{item.descricao}</span>
        <span className="text-[12px] text-muted-foreground tabular-nums">
          {numero(item.quantidade)} {item.unidade} · {dinheiroDaNota(item.valor)}
        </span>
      </Inline>

      {!escolha ? (
        <Stack className="mt-2">
          <Input
            value={termo}
            onChange={(e) => setTermo(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter') e.preventDefault();
            }}
            placeholder="Buscar o produto do seu cadastro…"
            aria-label={`Produto para ${item.descricao}`}
            className="h-8 text-[12.5px]"
          />
          <Inline className="flex-wrap">
            {opcoes.map((o) => (
              <Button key={o.variation_id} type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => setEscolha(o)}>
                {o.nome}
                {'motivo' in o && <span className="ml-1 text-muted-foreground">({String(o.motivo)})</span>}
              </Button>
            ))}
            {achados?.length === 0 && <span className="text-[12px] text-muted-foreground">Nenhum produto com esse nome.</span>}
            {podeCriarProduto && (
              <Button type="button" size="sm" variant="ghost" disabled={ocupado} onClick={cadastrar}>
                Cadastrar produto novo
              </Button>
            )}
          </Inline>
        </Stack>
      ) : (
        <Stack className="mt-2">
          <Inline className="flex-wrap text-[13px]">
            <span>
              1 {item.unidade} da nota =
            </span>
            <div className="w-28 shrink-0"><NumericInputPtBR
              value={fator}
              onChange={setFator}
              precision={4}
              aria-label={`Quantas unidades de estoque cabem em 1 ${item.unidade}`}
              className="text-right tabular-nums"
            /></div>
            <span>
              {escolha.unidade ?? 'unidades'} de <strong>{escolha.nome}</strong>
            </span>
          </Inline>
          {fator > 0 && (
            <p className="text-[12px] text-muted-foreground tabular-nums">
              {numero(item.quantidade)} × {numero(fator)} = {numero(total)} no estoque, a {dinheiroDaNota(item.valor / total, 4)} cada.
            </p>
          )}
          <Inline>
            <Button type="button" size="sm" disabled={ocupado || fator <= 0} onClick={() => ligar(escolha.variation_id, fator)}>
              Ligar
            </Button>
            <Button type="button" size="sm" variant="ghost" onClick={() => setEscolha(null)}>
              Escolher outro
            </Button>
          </Inline>
        </Stack>
      )}
    </li>
  );
}

interface Props {
  nota: NotaDaCompra | null;
  podeCriarFornecedor: boolean;
  podeCriarProduto: boolean;
  onNota: (nota: NotaDaCompra) => void;
}

export default function NotaDoFornecedor({ nota, podeCriarFornecedor, podeCriarProduto, onNota }: Props) {
  const arquivo = useRef<HTMLInputElement>(null);
  const [pendentes, setPendentes] = useState<NotaPendente[]>([]);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  useEffect(() => {
    let vivo = true;
    pedir<{ notas: NotaPendente[] }>('/compras/notas')
      .then((j) => {
        if (vivo) setPendentes(j.notas ?? []);
      })
      .catch(() => undefined); // sem a lista, o envio do arquivo continua valendo
    return () => {
      vivo = false;
    };
  }, []);

  const fazer = async (url: string, corpo?: FormData | Record<string, unknown>) => {
    setOcupado(true);
    setErro(null);
    try {
      onNota((await pedir<{ nota: NotaDaCompra }>(url, corpo)).nota);
    } catch (e) {
      setErro((e as Error).message);
    } finally {
      setOcupado(false);
    }
  };

  const enviar = (f: File | undefined) => {
    if (!f) return;
    const corpo = new FormData();
    corpo.append('xml', f);
    void fazer('/compras/notas', corpo);
  };

  const aConferir = nota?.itens_a_ligar.length ?? 0;
  const somaDasParcelas = nota?.vencimentos.reduce((s, v) => s + v.valor, 0) ?? 0;

  return (
    <Card className="mt-4" data-contract="purchase-nota-fornecedor">
      <CardHeader className="pb-2 pt-3 px-4">
        <h3 className="text-[11px] uppercase tracking-[0.08em] leading-[1.2] text-[var(--text-mute)] font-medium">Pela nota do fornecedor</h3>
      </CardHeader>
      <CardContent className="px-4 pb-4">
        <FieldError className="mb-2">{erro}</FieldError>

        {!nota && (
          <Stack>
            <Inline className="flex-wrap">
              <input ref={arquivo} type="file" accept=".xml,text/xml,application/xml" hidden aria-label="Arquivo XML da nota" onChange={(e) => {
                enviar(e.target.files?.[0]);
                e.target.value = '';
              }} />
              <Button type="button" size="sm" disabled={ocupado} onClick={() => arquivo.current?.click()}>
                {ocupado ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <FileUp className="h-4 w-4 mr-1" />} Enviar o XML da nota
              </Button>
              <span className="text-[12px] text-muted-foreground">Fornecedor, itens, custo, lote e vencimento entram preenchidos.</span>
            </Inline>
            {pendentes.length > 0 && (
              <ul className="divide-y divide-border rounded-md border border-border">
                {pendentes.map((n) => (
                  <Inline asChild key={n.id} gap={3} justify="between">
                    <li className="px-3 py-2 text-[13px]">
                      <span className="min-w-0 truncate">
                        {n.fornecedor} · nota {n.numero} · {dataCurta(n.data)}
                      </span>
                      <Inline>
                        <span className="tabular-nums">{dinheiroDaNota(n.valor)}</span>
                        <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void fazer(`/compras/notas/${n.id}`)}>
                          {n.compra_id ? 'Conferir itens' : 'Dar entrada'}
                        </Button>
                      </Inline>
                    </li>
                  </Inline>
                ))}
              </ul>
            )}
          </Stack>
        )}

        {nota && (
          <Stack>
            <p role="status" className="text-[13px] text-foreground">
              Nota {nota.numero} de <strong>{nota.fornecedor?.nome ?? nota.fornecedor_na_nota}</strong>, {dinheiroDaNota(nota.valor_a_pagar)} a pagar
              {nota.bonificado > 0 && <> (fora {dinheiroDaNota(nota.bonificado)} de bonificação)</>}
              {nota.vencimentos.length > 0 && <>, {nota.vencimentos.map((v) => `${dataCurta(v.data)} ${dinheiroDaNota(v.valor)}`).join(' · ')}</>}.
              {nota.compra_id && (aConferir > 0 ? ' A compra já está gravada; falta ligar o que está abaixo.' : ' Tudo conferido: os itens entraram na compra já gravada.')}
            </p>
            {somaDasParcelas > 0 && Math.abs(somaDasParcelas - nota.valor_a_pagar) > 0.05 && (
              <p role="alert" className="text-[13px] text-destructive">
                As parcelas da nota somam {dinheiroDaNota(somaDasParcelas)}, diferente do valor a pagar. Confira com o fornecedor antes de salvar.
              </p>
            )}
            {!nota.fornecedor && (
              <Inline className="flex-wrap text-[13px]">
                <span>Este fornecedor ainda não está no cadastro.</span>
                {podeCriarFornecedor && (
                  <Button type="button" size="sm" disabled={ocupado} onClick={() => void fazer(`/compras/notas/${nota.id}/fornecedor`, {})}>
                    Cadastrar com os dados da nota
                  </Button>
                )}
              </Inline>
            )}
            {aConferir > 0 && (
              <>
                <p className="text-[13px] text-muted-foreground">
                  {aConferir === 1 ? '1 item ainda sem produto.' : `${aConferir} itens ainda sem produto.`} Ligue uma vez e a próxima nota já vem pronta.
                  {!nota.compra_id && ' Se preferir, salve assim mesmo e confira depois: o estoque deles só entra quando você ligar.'}
                </p>
                <ul className="space-y-2">
                  {nota.itens_a_ligar.map((i) => (
                    <ItemSemProduto
                      key={i.item}
                      item={i}
                      ocupado={ocupado}
                      podeCriarProduto={podeCriarProduto}
                      ligar={(variation_id, fator) => void fazer(`/compras/notas/${nota.id}/ligar`, { item: i.item, variation_id, fator })}
                      cadastrar={() => void fazer(`/compras/notas/${nota.id}/produto`, { item: i.item })}
                    />
                  ))}
                </ul>
              </>
            )}
          </Stack>
        )}
      </CardContent>
    </Card>
  );
}
