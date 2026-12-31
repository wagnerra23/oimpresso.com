// As quatro listas do relatório por vendedor, as abas da versão clássica: vendas adicionadas, vendas com comissão,
// despesas e, na empresa que paga comissão pelo recebido, pagamentos com comissão. Não calcula valor: ver leituraDasListas.ts.
import { Fragment, useEffect, useState } from 'react';
import { Download, Undo2 } from 'lucide-react';
import SubNav from '@/Components/shared/SubNav';
import { Button } from '@/Components/ui/button';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Inline, Stack } from '@/Components/layout';
import { LinhaVazia } from '../../../Relatorios/_shared/EstadoDaConsulta';
import { LinkDaVenda } from '../../../Relatorios/_shared/LinkDaVenda';
import { Paginacao } from '../../../Relatorios/_shared/Paginacao';
import { RelatoriosBusca } from '../../../Relatorios/_shared/RelatoriosBusca';
import { DicaDeRolagem } from '../../../Relatorios/_shared/DicaDeRolagem';
import { classeCarregando } from '../../../Relatorios/_shared/useCarregando';
import { LISTAS, csvDaLista, lerResposta, rodapeDaLista, urlDaLista, type QualLista, type RespostaDaLista } from './leituraDasListas';

type Props = { vendedor: string; local: string; inicio: string; fim: string; comPagamentos: boolean; dinheiro: (v: number) => string };
const POR_PAGINA = 25;

async function pedir(qual: QualLista, url: string): Promise<RespostaDaLista> {
  const r = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
  if (!r.ok) throw new Error(String(r.status));
  return lerResposta(qual, await r.json());
}

export function ListasDoVendedor({ vendedor, local, inicio, fim, comPagamentos, dinheiro }: Props) {
  const [qual, setQual] = useState<QualLista>('vendas');
  const [pagina, setPagina] = useState(1);
  const [busca, setBusca] = useState('');
  const [resposta, setResposta] = useState<RespostaDaLista | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [carregando, setCarregando] = useState(true);
  const [tentativa, setTentativa] = useState(0);
  const lista = LISTAS[qual];
  // As duas listas de comissão são de um vendedor: sem ele a clássica repetia todas as vendas, ou vinha vazia.
  const faltaVendedor = lista.filtroDoVendedor === 'commission_agent' && !vendedor;
  const pedido = { vendedor, local, inicio, fim, busca };

  useEffect(() => setPagina(1), [vendedor, local, inicio, fim, busca, qual]);
  useEffect(() => {
    if (faltaVendedor) { setResposta(null); setErro(null); setCarregando(false); return; }
    let vivo = true;
    setCarregando(true); setErro(null);
    pedir(qual, urlDaLista(qual, { ...pedido, inicioEm: (pagina - 1) * POR_PAGINA, quantas: POR_PAGINA }))
      .then(r => { if (vivo) setResposta(r); })
      .catch((e: Error) => { if (vivo) { setResposta(null); setErro(e.message); } })
      .finally(() => { if (vivo) setCarregando(false); });
    return () => { vivo = false; };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [qual, pagina, busca, vendedor, local, inicio, fim, tentativa]);

  // A aba já aberta não refaz o pedido: limpar a lista aqui a deixaria em "Nenhuma venda".
  const trocar = (v: string) => { if (v === qual) return; setResposta(null); setBusca(''); setQual(v as QualLista); };

  const exportar = async () => {
    try {
      const tudo = await pedir(qual, urlDaLista(qual, { ...pedido, inicioEm: 0, quantas: -1 }));
      const link = document.createElement('a');
      link.href = URL.createObjectURL(new Blob([csvDaLista(qual, tudo.linhas, dinheiro)], { type: 'text/csv;charset=utf-8' }));
      link.download = `${lista.arquivo}.csv`;
      link.click();
      URL.revokeObjectURL(link.href);
    } catch (e) {
      setErro((e as Error).message);
    }
  };

  const linhas = resposta?.linhas ?? [];
  const rodape = rodapeDaLista(qual, linhas);
  const abas = (Object.keys(LISTAS) as QualLista[]).filter(k => k !== 'pagamentos' || comPagamentos);
  const direita = (i: number) => lista.colunas[i]?.tipo === 'dinheiro';
  const primeiraConta = lista.colunas.findIndex(c => c.tipo === 'dinheiro' || c.tipo === 'situacao');

  // No celular o primeiro valor vem logo depois do documento, na linha e no total; no computador, no lugar de sempre.
  const oValor = lista.colunas.findIndex(c => c.tipo === 'dinheiro');
  const adianta = oValor > 2;
  const num = 'px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap';
  const soNoComputador = (i: number) => (adianta && i === oValor ? ' max-sm:hidden' : '');

  return (
    <Stack data-contract="listas-do-vendedor" gap={3}>
      <div className="print:hidden">
        <SubNav
          ariaLabel="Listas do vendedor" value={qual} onChange={trocar}
          items={abas.map(k => ({ value: k, label: LISTAS[k].rotulo, testId: `lista-${k}` }))}
        />
      </div>
      {/* Na folha sai só a lista aberta, com o nome dela no lugar das abas. */}
      <h2 aria-hidden="true" className="hidden text-sm font-semibold print:block">{lista.rotulo}</h2>
      {faltaVendedor ? (
        <p className="rounded-lg border border-dashed bg-card px-4 py-6 text-center text-sm text-muted-foreground">Escolha um vendedor no filtro acima para ver esta lista.</p>
      ) : erro === '403' ? (
        <p className="rounded-lg border border-dashed bg-card px-4 py-6 text-center text-sm text-muted-foreground">Seu acesso não inclui esta lista. Quem administra os acessos da empresa pode liberar.</p>
      ) : (
        <>
          <Inline wrap gap={3} justify="between" align="end">
            <RelatoriosBusca rotulo="Buscar na lista" dica={lista.dica} valor={busca} buscar={setBusca} />
            <Button type="button" size="sm" variant="outline" className="print:hidden" data-contract="exportar-csv" disabled={!linhas.length} onClick={exportar}>
              <Download className="size-3.5" aria-hidden />
              Exportar CSV
            </Button>
          </Inline>
          {erro ? (
            <Alert variant="destructive" data-contract="erro-lista">
              <AlertTitle>Não deu para carregar a lista</AlertTitle>
              <AlertDescription>
                <p>Confira a conexão e tente de novo; os filtros escolhidos continuam valendo.</p>
                <Button type="button" size="sm" variant="outline" className="mt-2" onClick={() => setTentativa(t => t + 1)}>Tentar de novo</Button>
              </AlertDescription>
            </Alert>
          ) : null}
          <p role="status" aria-live="polite" className="sr-only">{carregando ? 'Atualizando a lista…' : ''}</p>
          <DicaDeRolagem />
          <div data-contract="tabela" aria-busy={carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(carregando)}`}>
            <table className="w-full text-[12.5px]">
              <caption className="sr-only">{lista.rotulo}, página {pagina}</caption>
              <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
                <tr>
                  {lista.colunas.map((c, i) => (
                    <Fragment key={c.dado}>
                      <th scope="col" className={`px-[10px] py-[7px] font-semibold whitespace-nowrap ${direita(i) ? 'text-right' : 'text-left'}${soNoComputador(i)}`}>{c.rotulo}</th>
                      {adianta && i === 1 ? <th scope="col" className="px-[10px] py-[7px] text-right font-semibold whitespace-nowrap sm:hidden">{lista.colunas[oValor]!.rotulo}</th> : null}
                    </Fragment>
                  ))}
                </tr>
              </thead>
              <tbody>
                {linhas.length === 0 ? (
                  <LinhaVazia colSpan={lista.colunas.length + 1} texto={carregando ? 'Carregando a lista…' : lista.vazio} dica={carregando ? '' : undefined} />
                ) : linhas.map((l, n) => (
                  <tr key={n} className="border-t">
                    {l.celulas.flatMap((c, i) => {
                      const adiantado = adianta && i === 1 ? <td key="valor-no-celular" className={`${num} sm:hidden`}>{dinheiro(l.celulas[oValor]?.valor ?? 0)}</td> : null;
                      const { dado = String(i), tipo } = lista.colunas[i] ?? {};
                      if (tipo === 'dinheiro') return <td key={dado} className={`${num}${soNoComputador(i)}`}>{dinheiro(c.valor ?? 0)}</td>;
                      if (tipo === 'venda') {
                        return [
                          <td key={dado} className="px-[10px] py-[5px] font-mono text-xs whitespace-nowrap">
                            <LinkDaVenda id={c.venda} numero={c.texto} />
                            {l.devolvida ? (
                              <span role="img" title="Venda com devolução" aria-label="Venda com devolução" className="ml-1.5 inline-flex align-middle text-destructive"><Undo2 size={13} aria-hidden /></span>
                            ) : null}
                            {l.documento ? <a href={l.documento} download className="ml-2 font-sans text-primary underline-offset-2 hover:underline print:hidden">Baixar documento</a> : null}
                          </td>, adiantado,
                        ];
                      }
                      const largo = ['conatct_name', 'customer', 'additional_notes'].includes(dado);
                      return [<td key={dado} className={`px-[10px] py-[5px] ${largo ? 'min-w-48' : 'whitespace-nowrap'}`}>{c.texto}</td>, adiantado];
                    })}
                  </tr>
                ))}
              </tbody>
              {linhas.length ? (
                <tfoot className="border-t bg-muted font-semibold">
                  <tr>
                    <th scope="row" colSpan={adianta ? 2 : primeiraConta} className="px-[10px] py-[7px] text-left">Total desta página</th>
                    {adianta ? <><td className={`${num} sm:hidden`}>{dinheiro(Number(rodape[oValor] ?? 0))}</td><td colSpan={primeiraConta - 2} /></> : null}
                    {rodape.slice(primeiraConta).map((v, i) => (
                      typeof v === 'number'
                        ? <td key={i} data-testid={`lista-rodape-${lista.colunas[primeiraConta + i]?.dado}`} className={`${num}${soNoComputador(primeiraConta + i)}`}>{dinheiro(v)}</td>
                        : <td key={i} className="px-[10px] py-[5px] text-xs font-normal whitespace-nowrap">{v}</td>
                    ))}
                  </tr>
                </tfoot>
              ) : null}
            </table>
          </div>
          {resposta ? (
            <Paginacao info={{ atual: pagina, ultima: Math.max(1, Math.ceil(resposta.total / POR_PAGINA)), total: resposta.total, por_pagina: POR_PAGINA }} irPara={setPagina} />
          ) : null}
        </>
      )}
    </Stack>
  );
}
