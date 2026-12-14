// Onda 9 do roteiro Devolução V3.2 · "Não é devolução?" (desvios). Protótipo:
// prototipo-ui/cowork/Wagner/devolucao-v3-2.html — `blocoDesvio` (faixa tracejada no pé da seção 1),
// `painelDesvio` (troca o corpo da seção 1) e `asideDesvio` (troca a lateral), tabela `RETORNOS`.
//
// Garantia com troca de peça e as remessas e retornos não desfazem a venda nem a compra: o painel só
// explica isso, com os CFOPs, e leva ao processo certo quando ele já existe. Não grava, não mexe em
// estoque nem em valor. Textos, CFOPs e destinos vêm do servidor (DesviosDaDevolucao), já filtrados pela
// empresa e pela permissão de quem vê. Com a chave DEVOLUCAO_DESVIOS desligada a prop é null e nada
// aparece.
//
// Decisões do Luiz (2026-12-14): processo que ainda não existe = botão cinza com o aviso; garantia só
// informa; modo compra com as mesmas linhas e o texto do lado da empresa; chave própria desligada.
//
// Usado em SellReturn/Create.tsx (venda) e PurchaseReturn/Registrar.tsx (compra). Cada tela põe o corpo
// no próprio contêiner da seção 1 e da lateral.

import { Fragment } from 'react';
import { Info } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Grid, Inline, Stack } from '@/Components/layout';
import { AvisoConferencia } from './secao';

export type DesvioEscolhido = 'garantia' | 'retorno';

export interface LinhaRetorno {
  chave: string;
  operacao: string;
  cfops: string;
  onde: string;
  /** Tela que já existe e que a pessoa pode abrir; null = botão cinza com o aviso. */
  href: string | null;
  aviso: string | null;
}

export interface Desvios {
  modo: 'venda' | 'compra';
  garantia: { titulo: string; texto: string; itens: { rotulo: string; valor: string }[]; aviso: string };
  retornos: LinhaRetorno[];
}

/** Subtítulo da seção 1 com o painel aberto. */
export const subDoDesvio = (d: Desvios) =>
  `Esta operação não é devolução: o bem volta sem desfazer a ${d.modo === 'compra' ? 'compra' : 'venda'}.`;

/** Título da lateral com o painel aberto. */
export const tituloDoAside = (escolhido: DesvioEscolhido) => (escolhido === 'garantia' ? 'Garantia' : 'Remessa e retorno');

/** Faixa tracejada no pé da seção 1 (`.desvio` do protótipo). */
export function BlocoDesvio({ onEscolher }: { onEscolher: (d: DesvioEscolhido) => void }) {
  return (
    <Inline wrap align="center" gap={2} className="border-t border-dashed border-[var(--border)] pt-2.5 text-xs text-[var(--text-dim)]" data-contract="desvio">
      <span>Não é devolução?</span>
      <Button type="button" variant="outline" size="sm" onClick={() => onEscolher('garantia')}>
        Garantia com troca de peça
      </Button>
      <Button type="button" variant="outline" size="sm" onClick={() => onEscolher('retorno')}>
        Conserto, industrialização, demonstração, comodato
      </Button>
    </Inline>
  );
}

function Aviso({ texto }: { texto: string }) {
  return <span className="text-xs text-muted-foreground">{texto}</span>;
}

/** Corpo da seção 1 com o painel aberto (`painelDesvio`). */
export function PainelDesvio({ desvios, escolhido, onVoltar }: { desvios: Desvios; escolhido: DesvioEscolhido; onVoltar: () => void }) {
  const voltar = (
    <Button type="button" variant="outline" onClick={onVoltar} data-contract="voltar-devolucao">
      Voltar à devolução
    </Button>
  );

  if (escolhido === 'garantia') {
    const g = desvios.garantia;
    return (
      <Stack gap={3} data-contract="painel-garantia">
        <AvisoConferencia tom="info" icone={<Info />} titulo={g.titulo}>
          {g.texto}
        </AvisoConferencia>
        <Grid asChild cols={2} gap={1} className="grid-cols-[auto_minmax(0,1fr)] gap-x-4 text-sm">
          <dl>
            {g.itens.map((i) => (
              <Fragment key={i.rotulo}>
                <dt className="text-muted-foreground">{i.rotulo}</dt>
                <dd>{i.valor}</dd>
              </Fragment>
            ))}
          </dl>
        </Grid>
        <Inline wrap align="center" gap={2}>
          {voltar}
          <Button type="button" disabled aria-describedby="aviso-garantia" data-contract="abrir-garantia">
            Abrir garantia
          </Button>
          <span id="aviso-garantia">
            <Aviso texto={g.aviso} />
          </span>
        </Inline>
      </Stack>
    );
  }

  return (
    <Stack gap={3} data-contract="painel-retorno">
      <AvisoConferencia tom="info" icone={<Info />} titulo="Retorno não é devolução.">
        O bem nunca mudou de dono e só está {desvios.modo === 'compra' ? 'indo ou voltando' : 'voltando'}: a nota é normal, em CFOP 5.9xx / 1.9xx, e mexe em bens de terceiros, não no estoque próprio.
      </AvisoConferencia>
      <div className="overflow-x-auto rounded-lg border border-[var(--border)]">
        <table className="w-full text-[12.5px]" aria-label="Operações de remessa e retorno">
          <thead>
            <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-left text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)] [&>th]:font-semibold">
              <th className="px-2.5 py-2">Operação</th>
              <th className="px-2.5 py-2">Remessa → retorno</th>
              <th className="px-2.5 py-2">Onde fica</th>
              <th className="px-2.5 py-2">
                <span className="sr-only">Ações</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {desvios.retornos.map((r) => (
              <tr key={r.chave} className="border-t border-[var(--border-2)] align-top" data-contract="retorno">
                <td className="px-2.5 py-2 font-semibold">{r.operacao}</td>
                <td className="px-2.5 py-2 font-mono">{r.cfops}</td>
                <td className="px-2.5 py-2">{r.onde}</td>
                <td className="px-2.5 py-2 text-right">
                  {r.href ? (
                    // <a> e não o Link do Inertia: a OS de reparo ainda é tela Blade.
                    <Button asChild variant="outline" size="sm">
                      <a href={r.href} aria-label={`Abrir ${r.operacao}`}>
                        Abrir
                      </a>
                    </Button>
                  ) : (
                    <Stack gap={0} className="items-end">
                      <Button type="button" variant="outline" size="sm" disabled aria-label={`Abrir ${r.operacao}: ${r.aviso ?? ''}`}>
                        Abrir
                      </Button>
                      {r.aviso && <Aviso texto={r.aviso} />}
                    </Stack>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <span className="text-xs text-muted-foreground">CFOPs a validar com o contador e o RICMS da UF.</span>
      <Inline>{voltar}</Inline>
    </Stack>
  );
}

/** Corpo da lateral com o painel aberto (`asideDesvio`). */
export function AsideDesvio({ desvios, escolhido }: { desvios: Desvios; escolhido: DesvioEscolhido }) {
  return (
    <Grid asChild cols={2} gap={1} className="text-sm">
      <dl data-contract="aside-desvio">
        <dt className="text-muted-foreground">NF-e de devolução</dt>
        <dd className="text-right">Não emite</dd>
        <dt className="text-muted-foreground">{desvios.modo === 'compra' ? 'Compra original' : 'Venda original'}</dt>
        <dd className="text-right">Continua valendo</dd>
        <dt className="text-muted-foreground">Financeiro</dt>
        <dd className="text-right">{escolhido === 'garantia' ? 'Sem cobrança dentro da garantia' : 'Só a mão de obra, quando houver'}</dd>
      </dl>
    </Grid>
  );
}
