// Os números do Painel da Jana que a Visão geral não tinha (US-DASH-007).
// Vencido aparece para quem vê os dados do painel; as outras três chegam `null` sem a Jana Pro ou sem acesso à Jana.

import type { ReactNode } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';

export interface Analises {
  /** Média das vendas do período; null = nenhuma venda. A tela mostra no cartão Vendas. */
  ticket: number | null;
  vendas: number;
  vencido: { total: number; vendas: number; faixas: Array<{ faixa: string; valor: number }> };
  clientes: Array<{ id: number; nome: string; total: number; parte: number }> | null;
  formas: Array<{ forma: string; total: number; parte: number }> | null;
  sumidos: Array<{ id: number; nome: string; total: number; dias: number }> | null;
}

interface Linha {
  chave: string | number;
  nome: string;
  valor: string;
  /** Texto apagado antes do valor. */
  apoio?: string;
  /** 0 a 100. Sem ela a linha não tem barra. */
  parte?: number;
}

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function Lista({ linhas, vazio, cor }: { linhas: Linha[]; vazio: string; cor: string }) {
  if (linhas.length === 0) return <span className="text-[12.5px] text-muted-foreground">{vazio}</span>;

  return (
    <Stack gap={2} asChild>
      <ul>
        {linhas.map((l) => (
          <li key={l.chave} className="text-[12.5px]">
            <Inline gap={3} align="baseline" justify="between">
              <span className="min-w-0 truncate text-foreground" title={l.nome}>
                {l.nome}
              </span>
              <span className="shrink-0 tabular-nums">
                {l.apoio && <span className="mr-2 text-muted-foreground">{l.apoio}</span>}
                <strong className="font-semibold text-foreground">{l.valor}</strong>
              </span>
            </Inline>
            {l.parte !== undefined && (
              <div className="mt-1 h-1 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                <div className={`h-full rounded-full ${cor}`} style={{ width: `${l.parte}%` }} />
              </div>
            )}
          </li>
        ))}
      </ul>
    </Stack>
  );
}

function Cartao({ titulo, meta, children }: { titulo: string; meta: string; children: ReactNode }) {
  return (
    <Stack gap={3} asChild>
      <section aria-label={titulo} className="rounded-lg border border-border bg-card p-[14px] shadow-sm">
        <Inline gap={3} align="baseline" justify="between">
          <h2 className="text-[13.5px] font-semibold text-foreground">{titulo}</h2>
          <span className="font-mono text-[10.5px] text-muted-foreground">{meta}</span>
        </Inline>
        {children}
      </section>
    </Stack>
  );
}

export default function AnalisesPainel({ analises }: { analises?: Analises | null }) {
  if (!analises) return null;
  const { vencido, clientes, formas, sumidos } = analises;

  return (
    <Grid fit="sm" className="gap-[10px]" data-contract="analises">
      <Cartao titulo="Vencido" meta="agora">
        {vencido.vendas === 0 ? (
          <span className="text-[12.5px] text-muted-foreground">Nenhuma venda vencida.</span>
        ) : (
          <>
            <Inline gap={2} align="baseline" wrap>
              <span className="font-mono text-[15.5px] font-semibold tabular-nums text-destructive">
                {brl(vencido.total)}
              </span>
              <span className="text-[11.5px] text-muted-foreground">
                {vencido.vendas === 1 ? '1 venda' : `${vencido.vendas} vendas`}
              </span>
            </Inline>
            <Lista
              vazio=""
              cor="bg-destructive"
              linhas={vencido.faixas.map((f) => ({
                chave: f.faixa,
                nome: f.faixa,
                valor: brl(f.valor),
                parte: vencido.total > 0 ? (f.valor / vencido.total) * 100 : 0,
              }))}
            />
          </>
        )}
      </Cartao>

      {clientes && (
        <Cartao titulo="Melhores clientes" meta="mesmo período">
          <Lista
            vazio="Nenhuma venda no período."
            cor="bg-primary"
            linhas={clientes.map((c) => ({ chave: c.id, nome: c.nome, valor: brl(c.total), parte: c.parte }))}
          />
        </Cartao>
      )}

      {formas && (
        <Cartao titulo="Formas de pagamento" meta="mesmo período">
          <Lista
            vazio="Nenhum pagamento lançado nas vendas."
            cor="bg-primary"
            linhas={formas.map((f, i) => ({
              chave: `${f.forma}-${i}`,
              nome: f.forma,
              valor: `${f.parte}%`,
              apoio: brl(f.total),
              parte: f.parte,
            }))}
          />
        </Cartao>
      )}

      {sumidos && (
        <Cartao titulo="Pararam de comprar" meta="há mais de 90 dias">
          <Lista
            vazio="Nenhum cliente sumiu."
            cor="bg-primary"
            linhas={sumidos.map((c) => ({ chave: c.id, nome: c.nome, valor: brl(c.total), apoio: `${c.dias} dias` }))}
          />
        </Cartao>
      )}
    </Grid>
  );
}
