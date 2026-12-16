// Onda 4 · aba "Rastro" da gaveta (revisão do Wagner no PR #12132): para onde foi cada efeito da
// ocorrência. Uma linha por parte de cada item — efeito, motivo e causa → documento (NF-e de
// devolução, Nota de Crédito, OS de retrabalho com o custo) e destino financeiro → valor —, as baixas
// que esta ocorrência fez nas parcelas da venda (com o título e o link para o Financeiro) e os
// totais por causa. Dado de RazaoDaDevolucao::rastro (servidor); a tela não calcula valor.
//
// REGRA MESTRE: o "confere" vem do servidor (Σ do que abate do cliente = total da ocorrência).

import { Link } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Grid, Inline, Stack } from '@/Components/layout';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { fmtBRL } from './ocorrencia';

export interface DocumentoDoRastro {
  tipo: 'nfe_devolucao' | 'nota_credito' | 'financeiro' | 'os';
  rotulo: string;
  numero: string | null;
  link: string | null;
  status: string | null;
  custo: { valor: number; fechado: boolean } | null;
  venda: { id: number; numero: string; link: string } | null;
}

export interface LinhaDoRastro {
  id: number | null;
  parte: number;
  produto: string;
  efeito: 'devolucao' | 'abatimento' | 'retrabalho_garantia' | 'refacao_cobravel';
  efeito_rotulo: string;
  motivo: string | null;
  causa: string | null;
  quantidade: number;
  percentual: number | null;
  valor: number;
  conta: string;
  abate_cliente: boolean;
  destino_financeiro: string | null;
  documento: DocumentoDoRastro | null;
  custo: { valor: number; fechado: boolean } | null;
  estorno: boolean;
  data: string | null;
}

export interface RastroGaveta {
  do_razao: boolean;
  linhas: LinhaDoRastro[];
  baixas: { titulo: string; parcela: string | null; vencimento: string | null; valor: number; estorno: boolean; data: string; link: string }[];
  por_causa: { causa: string; devolvido: number; abatido: number; retrabalho: number }[];
  totais: { abate_cliente: number; ocorrencia: number; confere: boolean; baixado: number };
}

const titulo = 'mb-1 text-xs font-semibold uppercase text-muted-foreground';

function Documento({ d }: { d: DocumentoDoRastro | null }) {
  if (!d) return <span className="text-muted-foreground">documento ainda não saiu</span>;
  const nome = d.tipo === 'os' ? `OS #${d.numero}` : d.numero ? `${d.rotulo} nº ${d.numero}` : d.rotulo;
  return (
    <span>
      {d.link ? (
        <a href={d.link} className="font-mono underline-offset-2 hover:underline" target={d.tipo === 'os' ? undefined : '_blank'} rel="noreferrer">
          {nome}
        </a>
      ) : (
        <span className="font-mono">{nome}</span>
      )}
      {d.status ? ` · ${d.status}` : ''}
      {d.venda && (
        <>
          {' · venda nova '}
          <Link href={d.venda.link} className="font-mono">
            {d.venda.numero}
          </Link>
        </>
      )}
    </span>
  );
}

export function RastroDaGaveta({ rastro }: { rastro: RastroGaveta }) {
  return (
    <Stack gap={4} data-contract="rastro">
      {!rastro.do_razao && (
        <p className="rounded-md bg-[var(--bg-2)] p-2 text-xs text-muted-foreground" data-contract="rastro-sem-razao">
          Ocorrência anterior ao razão da devolução (ou ainda não efetivada): o rastro é lido dos itens e não tem causa.
        </p>
      )}

      <section aria-labelledby="gav-rastro">
        <h3 id="gav-rastro" className={titulo}>
          Efeito → para onde foi → valor
        </h3>
        <ul className="divide-y divide-[var(--border-2)]">
          {rastro.linhas.map((l, i) => (
            <li key={l.id ?? `i${i}`} className={`py-2 ${l.estorno ? 'text-muted-foreground' : ''}`} data-contract="rastro-linha" data-efeito={l.efeito}>
              <Inline justify="between" gap={2} className="items-start">
                <Stack gap={0} className="min-w-0">
                  <Inline gap={1} className="items-center">
                    <Badge variant="outline">{l.estorno ? `Estorno · ${l.efeito_rotulo}` : l.efeito_rotulo}</Badge>
                    <strong className="min-w-0 break-words">{l.produto}</strong>
                    {l.parte > 1 && <span className="text-xs text-muted-foreground">parte {l.parte}</span>}
                  </Inline>
                  <span className="text-xs text-muted-foreground">
                    {l.efeito === 'abatimento' ? `${fmtQtd(l.percentual ?? 0)}%` : `${fmtQtd(Math.abs(l.quantidade))} un`} · {l.motivo ?? 'sem motivo'} · causa{' '}
                    <b>{l.causa ?? 'não informada'}</b>
                  </span>
                  <span className="text-xs" data-contract="rastro-destino">
                    → <Documento d={l.documento} />
                    {l.destino_financeiro ? ` · ${l.destino_financeiro}` : ''}
                  </span>
                  <span className="text-[11px] text-muted-foreground">
                    {l.conta} [validar com o contador]{l.abate_cliente ? ' · abate do cliente' : ' · não abate do cliente'}
                    {l.data ? ` · ${fmtData(l.data)}` : ''}
                  </span>
                </Stack>
                <Stack gap={0} className="shrink-0 text-right">
                  <span className="font-mono">{l.abate_cliente ? fmtBRL(l.valor) : '—'}</span>
                  {l.custo && (
                    <span className="font-mono text-xs text-muted-foreground" data-contract="rastro-custo">
                      custo {fmtBRL(l.custo.valor)}
                      {l.custo.fechado ? '' : ' (parcial)'}
                    </span>
                  )}
                </Stack>
              </Inline>
            </li>
          ))}
        </ul>
        <Inline justify="between" className="mt-1 text-xs" data-contract="rastro-confere">
          <span className={rastro.totais.confere ? 'text-muted-foreground' : 'text-destructive'}>
            {rastro.totais.confere ? 'Confere com o total da ocorrência' : 'Não confere com o total da ocorrência — fale com o suporte'}
          </span>
          <span className="font-mono">
            {fmtBRL(rastro.totais.abate_cliente)} / {fmtBRL(rastro.totais.ocorrencia)}
          </span>
        </Inline>
      </section>

      <section aria-labelledby="gav-rastro-baixas">
        <h3 id="gav-rastro-baixas" className={titulo}>
          Baixas no Financeiro
        </h3>
        {rastro.baixas.length === 0 ? (
          <p className="text-xs text-muted-foreground">
            Nenhuma baixa nas parcelas da venda veio desta ocorrência. Desde 09/12 a devolução não abate a parcela: o valor vira parcela a pagar, que o Financeiro agrupa (ou crédito, vale, estorno).
          </p>
        ) : (
          <ul className="divide-y divide-[var(--border-2)]">
            {rastro.baixas.map((b, i) => (
              <li key={i} className="py-1.5" data-contract="rastro-baixa">
                <Inline justify="between" gap={2}>
                  <span>
                    {b.estorno ? 'Estorno na ' : 'Baixa na '}
                    <a href={b.link} className="font-mono underline-offset-2 hover:underline">
                      {b.titulo}
                    </a>
                    {b.parcela ? ` · parcela ${b.parcela}` : ''}
                    {b.vencimento ? ` · vence ${fmtData(b.vencimento)}` : ''}
                  </span>
                  <span className="font-mono">{fmtBRL(b.valor)}</span>
                </Inline>
              </li>
            ))}
          </ul>
        )}
      </section>

      {rastro.por_causa.length > 0 && (
        <section aria-labelledby="gav-rastro-causa">
          <h3 id="gav-rastro-causa" className={titulo}>
            Por causa
          </h3>
          <Grid asChild gap={1} className="grid-cols-[1fr_auto_auto_auto] gap-x-3 text-xs">
            <dl data-contract="rastro-por-causa">
              <dt className="font-semibold">Causa</dt>
              <dd className="text-right font-semibold">Devolvido</dd>
              <dd className="text-right font-semibold">Abatido</dd>
              <dd className="text-right font-semibold">Retrabalho</dd>
              {rastro.por_causa.map((c) => (
                <div key={c.causa} className="contents">
                  <dt>{c.causa}</dt>
                  <dd className="text-right font-mono">{fmtBRL(c.devolvido)}</dd>
                  <dd className="text-right font-mono">{fmtBRL(c.abatido)}</dd>
                  <dd className="text-right font-mono">{fmtBRL(c.retrabalho)}</dd>
                </div>
              ))}
            </dl>
          </Grid>
        </section>
      )}
    </Stack>
  );
}
