/**
 * ColunasModal — onda 6 do preview `/sells/create-v3`.
 *
 * Forma da âncora `ColunasModal` de `prototipo-ui/cowork/Wagner/venda-v3.jsx` (igualada em
 * 2026-12-17): à esquerda as colunas que estão no grid, de cima para baixo na ordem em que
 * aparecem, cada uma com Subir · Descer · Tirar; à direita as disponíveis por grupo, com
 * "usar". A escolha vale na hora; o rodapé só fecha. O domínio (catálogo, saneamento, mover,
 * alternar) mora em `colunas-dominio.ts`, provado em `tests/js/colunas-dominio.test.ts`.
 *
 * ⚠️ Sem cálculo de valor: decide só o que aparece e em que ordem.
 *
 * Reordenar é por BOTÃO (Subir/Descer), que funciona com mouse, teclado e leitor de tela.
 * Arrastar existe como atalho de mouse, igual à âncora, e nunca é o único caminho.
 */

import { useRef } from 'react';
import { ChevronDown, ChevronUp, GripVertical, Plus, X } from 'lucide-react';

import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

import { COLUNAS, GRUPOS, alternarColuna, colunasPadraoDoGrid, definicaoDe, moverColuna } from './colunas-dominio';
import { Lbl, Pill } from './primitivos';
import { useCockpit } from './cockpit-portal';

/* Botão quadrado de 24 px da âncora (Subir · Descer · Tirar). */
const BOTAO_ICONE =
  'inline-flex size-6 flex-none cursor-pointer items-center justify-center rounded-md border border-border bg-card text-muted-foreground disabled:cursor-default disabled:opacity-40';

export default function ColunasModal({
  aberto,
  onFechar,
  ativas,
  onAtivasChange,
  semUso = [],
}: {
  aberto: boolean;
  onFechar: () => void;
  ativas: string[];
  onAtivasChange: (c: string[]) => void;
  /** Colunas que esta tela não usa: não aparecem nem para ligar. */
  semUso?: readonly string[];
}) {
  const cockpit = useCockpit();
  const arrastando = useRef<number | null>(null);

  const noGrid = ativas.map((k) => definicaoDe(k)).filter((d): d is NonNullable<typeof d> => !!d);
  const fora = COLUNAS.filter((c) => !ativas.includes(c.k) && !semUso.includes(c.k));

  /* Coluna fixa não sai do lugar nem cede o lugar (`moverColuna` garante o mesmo no domínio). */
  const podeMover = (de: number, para: number) =>
    de !== para &&
    de >= 0 &&
    para >= 0 &&
    de < ativas.length &&
    para < ativas.length &&
    !definicaoDe(ativas[de] ?? '')?.fixa &&
    !definicaoDe(ativas[para] ?? '')?.fixa;
  const reordenar = (de: number, para: number) => {
    if (podeMover(de, para)) onAtivasChange(moverColuna(ativas, de, para));
  };

  return (
    <Dialog open={aberto} onOpenChange={(v) => !v && onFechar()}>
      <DialogContent container={cockpit} showCloseButton={false} className="venda-v3 max-h-[88vh] sm:max-w-[860px]">
        <DialogHeader>
          <DialogTitle>Colunas do grid de itens</DialogTitle>
        </DialogHeader>

        <div className="min-h-0 overflow-auto">
          <Grid cols={2} className="gap-[18px]">
            {/* ─── no grid, na ordem ─────────────────────────────────────── */}
            <div>
              <Lbl>No grid — de cima para baixo é a ordem das colunas</Lbl>
              <Stack gap={1} asChild>
                <ol className="m-0 list-none p-0">
                  {noGrid.map((c, i) => (
                    <Inline key={c.k} gap={2} align="center" asChild>
                      <li
                        draggable={!c.fixa}
                        onDragStart={() => {
                          arrastando.current = i;
                        }}
                        onDragOver={(e) => e.preventDefault()}
                        onDrop={() => {
                          const de = arrastando.current;
                          arrastando.current = null;
                          if (de !== null) reordenar(de, i);
                        }}
                        className={
                          'rounded-lg border border-border bg-muted px-2 py-[5px] ' + (c.fixa ? 'cursor-default' : 'cursor-grab')
                        }
                      >
                        <GripVertical aria-hidden size={13} className="flex-none text-muted-foreground" />
                        <span className="w-[18px] flex-none font-mono text-[11px] leading-none text-muted-foreground">{i + 1}</span>
                        <span className="min-w-0 flex-1 truncate text-[12.5px] leading-[1.4]">{c.label}</span>
                        {c.fixa && <Pill>fixa</Pill>}
                        <button
                          type="button"
                          aria-label={`Subir ${c.label}`}
                          disabled={!podeMover(i, i - 1)}
                          onClick={() => reordenar(i, i - 1)}
                          className={BOTAO_ICONE}
                        >
                          <ChevronUp aria-hidden size={13} />
                        </button>
                        <button
                          type="button"
                          aria-label={`Descer ${c.label}`}
                          disabled={!podeMover(i, i + 1)}
                          onClick={() => reordenar(i, i + 1)}
                          className={BOTAO_ICONE}
                        >
                          <ChevronDown aria-hidden size={13} />
                        </button>
                        {!c.fixa && (
                          <button
                            type="button"
                            aria-label={`Tirar ${c.label} do grid`}
                            onClick={() => onAtivasChange(alternarColuna(ativas, c.k))}
                            className={BOTAO_ICONE}
                          >
                            <X aria-hidden size={13} />
                          </button>
                        )}
                      </li>
                    </Inline>
                  ))}
                </ol>
              </Stack>
            </div>

            {/* ─── disponíveis, por grupo ────────────────────────────────── */}
            <div>
              <Lbl>Disponíveis</Lbl>
              {fora.length === 0 ? (
                <p className="m-0 text-[12.5px] leading-[1.5] text-muted-foreground">Todas as colunas estão no grid.</p>
              ) : (
                GRUPOS.map((g) => {
                  const doGrupo = fora.filter((c) => c.grupo === g.k);
                  if (doGrupo.length === 0) return null;
                  return (
                    <div key={g.k} className="mb-2.5">
                      <span className="mb-1 block text-[10.5px] font-semibold uppercase leading-[1.6] tracking-[.05em] text-muted-foreground">
                        {g.label}
                      </span>
                      <Stack gap={1} asChild>
                        <ul className="m-0 list-none p-0">
                          {doGrupo.map((c) => (
                            <Inline key={c.k} gap={2} align="center" asChild>
                              <li className="rounded-lg border border-dashed border-border bg-card px-2 py-[5px]">
                                <span className="min-w-0 flex-1 truncate text-[12.5px] leading-[1.4] text-muted-foreground">
                                  {c.label}
                                </span>
                                <button
                                  type="button"
                                  aria-label={`Colocar ${c.label} no grid`}
                                  onClick={() => onAtivasChange(alternarColuna(ativas, c.k))}
                                  className="inline-flex h-6 flex-none cursor-pointer items-center gap-1 rounded-md border border-border bg-card px-2 text-[11.5px] font-semibold leading-none text-primary"
                                >
                                  <Plus aria-hidden size={12} />
                                  usar
                                </button>
                              </li>
                            </Inline>
                          ))}
                        </ul>
                      </Stack>
                    </div>
                  );
                })
              )}
            </div>
          </Grid>

          <p className="mt-3.5 mb-0 text-[11.5px] leading-[1.5] text-muted-foreground">
            A coluna de <b>ações</b> (impostos, detalhes, remover) fica sempre grudada na direita do grid — não entra nesta
            lista porque não é informação, é operação. Os campos de <b>valor de imposto</b> da lista antiga (Nf. vICMS, vPIS,
            vBC, vALIQ…) também não entram: são <b>resultado</b> do cálculo, não algo que se digita na linha — ficam na aba{' '}
            <b>Tributação</b> do detalhe do item e na NF-e.
          </p>
        </div>

        <DialogFooter className="sm:justify-between">
          <span className="text-[11.5px] leading-[1.4] text-muted-foreground">
            {ativas.length} de {COLUNAS.length - semUso.length} colunas · ordem e escolha ficam salvas neste navegador
          </span>
          <Inline gap={2} align="center">
            <Button type="button" variant="outline" onClick={() => onAtivasChange(colunasPadraoDoGrid())}>
              Restaurar padrão
            </Button>
            <Button type="button" onClick={onFechar}>
              Fechar
            </Button>
          </Inline>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
