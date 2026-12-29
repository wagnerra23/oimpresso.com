// Aba "Desempenho": a coleção por loja, por tamanho e cor, as mais vendidas e as encalhadas. Não calcula valor nem
// estoque: tudo chega pronto de DesempenhoDaColecao.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import SubNav from '@/Components/shared/SubNav';
import { Inline, Stack, Text } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { peca } from '../../_shared/transferencia';
import { urlDaRemarcacao } from './desempenho-dados';
import type { DadosDesempenho, Leitura, Resumo } from './desempenho-dados';

interface Props {
  dados: DadosDesempenho;
  filtros: { colecao: string; dias: number; giro: number };
  /** Endereço da remarcação, só para quem pode remarcar. */
  remarcarUrl: string | null;
  abrirColecao: (colecao: string) => void;
}

const reais = (n: number) => `R$ ${formatDecimalPtBR(n, 2)}`;
const pct = (n: number | null) => (n === null ? '—' : `${n.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`);
const th = 'px-[10px] py-[7px] font-semibold';
const td = 'px-[10px] py-[5px]';
const num = `${td} text-right font-mono text-xs tabular-nums whitespace-nowrap`;

function CabecalhoDosNumeros({ verCusto }: { verCusto: boolean }) {
  return (
    <>
      <th scope="col" className={`${th} text-right`}>Recebido</th>
      <th scope="col" className={`${th} text-right`}>Vendido</th>
      <th scope="col" className={`${th} text-right`}>Saldo</th>
      <th scope="col" className={`${th} text-right`}>Giro</th>
      <th scope="col" className={`${th} text-right`}>Receita</th>
      {verCusto && <th scope="col" className={`${th} text-right`}>Custo</th>}
      {verCusto && <th scope="col" className={`${th} text-right`}>Margem</th>}
      <th scope="col" className={`${th} text-right`}>Dias</th>
    </>
  );
}

function Numeros({ r, verCusto }: { r: Resumo; verCusto: boolean }) {
  return (
    <>
      <td className={num}>{peca(r.recebido)}</td>
      <td className={num}>{peca(r.vendido)}</td>
      <td className={num}>{peca(r.saldo)}</td>
      <td className={num}>{pct(r.giro)}</td>
      <td className={num}>{reais(r.receita)}</td>
      {verCusto && <td className={num}>{r.custo === null ? '—' : reais(r.custo)}</td>}
      {verCusto && <td className={num}>{pct(r.margem)}</td>}
      <td className={num}>{r.dias ?? '—'}</td>
    </>
  );
}

const cabecalho = 'bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground';
const quadro = 'overflow-x-auto rounded-lg border bg-card';

export function Desempenho({ dados, filtros, remarcarUrl, abrirColecao }: Props) {
  const [leitura, setLeitura] = useState<Leitura>('tamanho_cor');
  const [escolhidos, setEscolhidos] = useState<number[]>([]);
  const verCusto = dados.total.custo !== null;
  const marcados = dados.encalhados.filter((p) => escolhidos.includes(p.produto));

  if (dados.colecoes.length === 0) {
    return (
      <Text size="sm" tone="muted">
        Nenhuma peça com coleção recebeu ou vendeu nestas lojas. Preencha a coleção no cadastro do produto e o relatório aparece aqui.
      </Text>
    );
  }

  return (
    <Stack gap={5}>
      <KpiGrid cols={4}>
        <KpiCard label="Recebido" value={peca(dados.total.recebido)} />
        <KpiCard label="Vendido" value={peca(dados.total.vendido)} />
        <KpiCard label="Giro" value={pct(dados.total.giro)} />
        <KpiCard label={verCusto ? 'Margem' : 'Receita'} value={verCusto ? pct(dados.total.margem) : reais(dados.total.receita)} />
      </KpiGrid>
      <Text size="xs" tone="muted">
        Giro é o vendido dividido pelo recebido. Recebido inclui o que chegou por transferência e desconta o que saiu; vendido já desconta o devolvido.
        Dias contam desde a primeira entrada.
      </Text>

      <section data-contract="por-loja" className={quadro}>
        <table className="w-full text-[12.5px]">
          <caption className="sr-only">Desempenho por coleção e loja</caption>
          <thead className={cabecalho}>
            <tr><th scope="col" className={`${th} text-left`}>Coleção e loja</th><CabecalhoDosNumeros verCusto={verCusto} /></tr>
          </thead>
          {dados.colecoes.map((c) => (
            <tbody key={c.colecao}>
              <tr className="border-t bg-muted/40 font-semibold">
                <th scope="row" className={`${td} text-left`}>
                  {filtros.colecao === c.colecao ? c.colecao : (
                    <button type="button" className="underline" onClick={() => abrirColecao(c.colecao)}>{c.colecao}</button>
                  )}
                </th>
                <Numeros r={c} verCusto={verCusto} />
              </tr>
              {c.lojas.map((l) => (
                <tr key={l.loja} className="border-t">
                  <td className={`${td} pl-6`}>{l.nome}</td>
                  <Numeros r={l} verCusto={verCusto} />
                </tr>
              ))}
            </tbody>
          ))}
          <tfoot className="border-t bg-muted font-semibold">
            <tr><th scope="row" className={`${td} text-left`}>Total</th><Numeros r={dados.total} verCusto={verCusto} /></tr>
          </tfoot>
        </table>
      </section>

      <Stack gap={2}>
        <Text as="h2" size="sm" weight="semibold">Por tamanho e cor{filtros.colecao ? ` · ${filtros.colecao}` : ''}</Text>
        <SubNav
          ariaLabel="Abrir por"
          value={leitura}
          onChange={(v) => setLeitura(v as Leitura)}
          items={[{ value: 'tamanho_cor', label: 'Tamanho e cor' }, { value: 'tamanho', label: 'Só tamanho' }, { value: 'cor', label: 'Só cor' }]}
        />
        <section data-contract="por-grade" className={quadro}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Desempenho por tamanho e cor</caption>
            <thead className={cabecalho}>
              <tr><th scope="col" className={`${th} text-left`}>{leitura === 'cor' ? 'Cor' : leitura === 'tamanho' ? 'Tamanho' : 'Tamanho e cor'}</th><CabecalhoDosNumeros verCusto={verCusto} /></tr>
            </thead>
            <tbody>
              {dados.grade[leitura].map((g) => (
                <tr key={g.rotulo} className="border-t"><td className={td}>{g.rotulo}</td><Numeros r={g} verCusto={verCusto} /></tr>
              ))}
            </tbody>
          </table>
        </section>
      </Stack>

      <Stack gap={2}>
        <Text as="h2" size="sm" weight="semibold">Mais vendidas</Text>
        <section data-contract="mais-vendidas" className={quadro}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Peças mais vendidas</caption>
            <thead className={cabecalho}><tr><th scope="col" className={`${th} text-left`}>Peça</th><CabecalhoDosNumeros verCusto={verCusto} /></tr></thead>
            <tbody>
              {dados.mais_vendidos.length === 0
                ? <tr><td colSpan={9} className="px-3 py-6 text-center text-muted-foreground">Nenhuma peça vendida ainda.</td></tr>
                : dados.mais_vendidos.map((p) => <tr key={p.produto} className="border-t"><td className={td}>{p.nome}</td><Numeros r={p} verCusto={verCusto} /></tr>)}
            </tbody>
          </table>
        </section>
      </Stack>

      <Stack gap={2}>
        <Inline wrap justify="between" gap={3}>
          <Text as="h2" size="sm" weight="semibold">
            Encalhadas ({dados.encalhados_total}): entraram há mais de {filtros.dias} dias, giro abaixo de {pct(filtros.giro)}
          </Text>
          {remarcarUrl && dados.encalhados.length > 0 && (
            <Button asChild size="sm" variant="outline">
              <a href={urlDaRemarcacao(remarcarUrl, marcados.length > 0 ? marcados : dados.encalhados)}>
                {marcados.length > 0 ? `Remarcar as ${marcados.length} marcadas` : 'Remarcar todas as encalhadas'}
              </a>
            </Button>
          )}
        </Inline>
        <section data-contract="encalhadas" className={quadro}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Peças encalhadas</caption>
            <thead className={cabecalho}>
              <tr>
                {remarcarUrl && <th scope="col" className={th}><span className="sr-only">Marcar</span></th>}
                <th scope="col" className={`${th} text-left`}>Peça</th>
                <th scope="col" className={`${th} text-left`}>O que ficou</th>
                <CabecalhoDosNumeros verCusto={verCusto} />
              </tr>
            </thead>
            <tbody>
              {dados.encalhados.length === 0
                ? <tr><td colSpan={11} className="px-3 py-6 text-center text-muted-foreground">Nenhuma peça encalhada com este critério.</td></tr>
                : dados.encalhados.map((p) => (
                  <tr key={p.produto} className="border-t">
                    {remarcarUrl && (
                      <td className={td}>
                        <Checkbox
                          aria-label={`Marcar ${p.nome}`}
                          checked={escolhidos.includes(p.produto)}
                          onCheckedChange={(v) => setEscolhidos(v === true ? [...escolhidos, p.produto] : escolhidos.filter((x) => x !== p.produto))}
                        />
                      </td>
                    )}
                    <td className={td}>{p.nome}</td>
                    <td className={td}>{p.com_saldo}</td>
                    <Numeros r={p} verCusto={verCusto} />
                  </tr>
                ))}
            </tbody>
          </table>
        </section>
      </Stack>
    </Stack>
  );
}
